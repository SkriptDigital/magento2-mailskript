<?php
declare(strict_types=1);

namespace SkriptDigital\MailSkript\Model\Sync;

use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Lock\LockManagerInterface;
use Magento\Framework\Webapi\Exception as WebapiException;
use Magento\Newsletter\Model\Subscriber;
use Magento\Newsletter\Model\SubscriberFactory;
use SkriptDigital\MailSkript\Api\NewsletterSyncInterface;
use SkriptDigital\MailSkript\Model\Config;
use SkriptDigital\MailSkript\Model\Newsletter\UnsubscribeWriter;
use SkriptDigital\MailSkript\Model\Queue\UnsubscribeMailPublisher;
use SkriptDigital\MailSkript\Model\Reason;
use Psr\Log\LoggerInterface;

/**
 * POST /V1/mailskript/newsletter/sync. Unsubscribe only: no subscribe, confirm or re-subscribe path exists here.
 *
 * Order, per item: validate -> website (0 / unknown = invalid) -> lock per (website, address) -> ONE query for the rows of
 * the website (e-mail or the customer's id, store views of that website only) -> a fresh model per id -> no row, or only
 * UNSUBSCRIBED rows = noop -> stale guard over ALL rows with status 1, 2 or 4 (change_status_at > occurred_at:
 * conflict_newer, nothing touched) -> per row: status 3 + UnsubscribeWriter::write() (one plain save).
 *
 * NO outer DB transaction: observers of other modules run on save_commit_after and must run inside write(). Therefore a
 * failure in row N leaves the rows before it unsubscribed; the whole request answers 500 and the caller resends (done
 * rows answer noop).
 *
 * Results: applied | noop | conflict_newer | invalid. "No row at all" and "already unsubscribed" are both noop on the wire
 * (so the endpoint does not tell existing from missing addresses); the system log keeps the difference.
 * Nothing logged contains the e-mail address, and no exception message is logged (class and code only).
 * The store's unsubscribe mail is QUEUED, at most one per item, only for a row of the requested address that was SUBSCRIBED.
 */
class NewsletterSyncService implements NewsletterSyncInterface
{
    public const MAX_ITEMS = 20;
    public const LOCK_WAIT_SECONDS = 3;
    private const LOCK_PREFIX = 'sd_ms_sync_';
    private const STATUS_SUBSCRIBED = 1;
    private const STATUS_NOT_ACTIVE = 2;
    private const STATUS_UNSUBSCRIBED = 3;
    private const STATUS_UNCONFIRMED = 4;
    private const ACTIVE_STATUSES = [self::STATUS_SUBSCRIBED, self::STATUS_NOT_ACTIVE, self::STATUS_UNCONFIRMED];

    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly WebsiteStores $websites,
        private readonly CustomerRepositoryInterface $customerRepository,
        private readonly SubscriberFactory $subscriberFactory,
        private readonly SubscriberLookup $lookup,
        private readonly ItemValidator $validator,
        private readonly StaleGuard $staleGuard,
        private readonly UnsubscribeWriter $writer,
        private readonly Clock $clock,
        private readonly UnsubscribeMailPublisher $mailPublisher,
        private readonly LockManagerInterface $lockManager,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * @inheritDoc
     */
    public function sync(array $items)
    {
        // default scope on purpose: ONE switch for the whole endpoint, checked before anything else
        if (!$this->scopeConfig->isSetFlag(Config::SYNC_ENABLED)) {
            throw new NoSuchEntityException(__('The requested service is not available.'));
        }
        if (count($items) > self::MAX_ITEMS) {
            throw new WebapiException(
                __('At most %1 items are accepted.', self::MAX_ITEMS),
                0,
                WebapiException::HTTP_BAD_REQUEST
            );
        }
        $now = $this->clock->now();
        $results = [];
        foreach ($items as $item) {
            $results[] = $this->processItem($item, $now);
        }

        return $results;
    }

    private function processItem($item, \DateTimeImmutable $now): SyncResult
    {
        $eventId = is_object($item) && is_string($item->getEventId()) ? mb_substr($item->getEventId(), 0, 64) : '';
        try {
            $valid = $this->validator->validate($item, $now);
            if (is_string($valid)) {
                $this->logger->info('Newsletter sync: event ' . $eventId . ' invalid, field ' . $valid);

                return SyncResult::of($eventId, SyncResult::INVALID);
            }
            [$result, $detail, $ids] = $this->applyLocked($valid);
        } catch (\Throwable $e) {
            $this->logger->critical('Newsletter sync: event ' . $eventId . ' failed: ' . get_class($e) . ' code ' . (int) $e->getCode());

            throw $e; // 500 for the whole request; rows done before stay done
        }
        $this->logger->info(
            'Newsletter sync: event ' . $valid->eventId . ' reason ' . $valid->reason
            . ' occurred_at ' . $valid->occurredAt->format('Y-m-d\TH:i:s\Z') . ' website ' . $valid->websiteId
            . ' subscribers [' . implode(',', $ids) . '] result ' . $result . ' (' . $detail . ')'
        );

        return SyncResult::of($valid->eventId, $result);
    }

    /**
     * Everything from the lookup to the publish runs under one lock per (website, address): two parallel requests for the
     * same address cannot both pass the stale guard, nor both queue a mail. No lock = exception = 500, the client retries.
     *
     * @return array{0: string, 1: string, 2: int[]}
     */
    private function applyLocked(ValidatedItem $item): array
    {
        $lock = self::LOCK_PREFIX . substr(hash('sha256', $item->websiteId . '|' . $item->email), 0, 32);
        if (!$this->lockManager->lock($lock, self::LOCK_WAIT_SECONDS)) {
            throw new \RuntimeException('Newsletter sync: could not acquire the lock');
        }
        try {
            return $this->apply($item);
        } finally {
            $this->lockManager->unlock($lock);
        }
    }

    /**
     * @return array{0: string, 1: string, 2: int[]} wire result, detail for the log, subscriber ids
     */
    private function apply(ValidatedItem $item): array
    {
        $storeIds = $this->websites->getStoreIds($item->websiteId);
        if ($storeIds === null) {
            return [SyncResult::INVALID, 'field website_id, unknown website', []];
        }

        $customerId = $this->findCustomerId($item->email, $item->websiteId);
        $rows = [];
        foreach ($this->lookup->findIds($item->email, $customerId, $storeIds) as $id) {
            $row = $this->subscriberFactory->create()->load($id); // fresh model: getOrigData is filled by the load
            if ((int) $row->getId() > 0 && in_array((int) $row->getData('store_id'), $storeIds, true)) {
                $rows[] = $row;
            }
        }
        if ($rows === []) {
            return [SyncResult::NOOP, 'not_found', []];
        }
        $active = array_values(array_filter(
            $rows,
            static fn (Subscriber $r) => in_array((int) $r->getData('subscriber_status'), self::ACTIVE_STATUSES, true)
        ));
        $ids = array_map(static fn (Subscriber $r) => (int) $r->getId(), $rows);
        if ($active === []) {
            return [SyncResult::NOOP, 'already unsubscribed', $ids];
        }
        foreach ($active as $row) {
            if ($this->staleGuard->isNewer((string) $row->getData('change_status_at'), $item->occurredAt)) {
                return [SyncResult::CONFLICT_NEWER, 'row ' . (int) $row->getId() . ' changed after the event', $ids];
            }
        }

        $mailQueued = false; // at most ONE mail per item
        foreach ($active as $row) {
            $wasSubscribed = $this->unsubscribeRow($row, $item->reason);
            if (!$mailQueued && $wasSubscribed && $this->sendsStoreUnsubscribeMail($item->reason)
                && mb_strtolower(trim((string) $row->getData('subscriber_email'))) === $item->email) {
                // only the row of the requested address: a customer's row with an OLD address is never mailed
                $mailQueued = $this->queueMail($row);
            }
        }

        return [SyncResult::APPLIED, count($active) . ' row(s)', $ids];
    }

    /**
     * @return bool true when the row was SUBSCRIBED before
     */
    private function unsubscribeRow(Subscriber $row, string $reason): bool
    {
        $previous = (int) $row->getData('subscriber_status');
        $row->setData('subscriber_status', self::STATUS_UNSUBSCRIBED);
        // the save itself lives in UnsubscribeWriter (one plain save, no transaction): other modules may plug in there
        $this->writer->write($row, $reason);

        return $previous === self::STATUS_SUBSCRIBED;
    }

    /**
     * The mail goes through the queue (consumer skriptdigital_mailskript_unsubscribe_mail): the request never talks to SMTP.
     * A queue error is logged (class and code only) and does not change the result.
     */
    private function queueMail(Subscriber $row): bool
    {
        try {
            $this->mailPublisher->publish((int) $row->getId(), (int) $row->getData('store_id'));

            return true;
        } catch (\Throwable $e) {
            $this->logger->critical(
                'Newsletter sync: unsubscribe mail not queued (subscriber ' . (int) $row->getId() . '): ' . get_class($e) . ' code ' . (int) $e->getCode()
            );

            return false;
        }
    }

    /**
     * Does the store send its own unsubscribe e-mail (queued) for this reason? Yes for `unsubscribe`; bounce
     * (the address bounces) and complaint (the person reported spam) are NOT confirmed yet, so false. One line to change.
     */
    private function sendsStoreUnsubscribeMail(string $reason): bool
    {
        return $reason === Reason::UNSUBSCRIBE;
    }

    private function findCustomerId(string $email, int $websiteId): ?int
    {
        try {
            $id = (int) $this->customerRepository->get($email, $websiteId)->getId();

            return $id > 0 ? $id : null;
        } catch (LocalizedException $e) {
            return null; // NoSuchEntityException: guest address
        }
    }
}
