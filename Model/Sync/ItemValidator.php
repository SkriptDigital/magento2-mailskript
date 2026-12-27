<?php
declare(strict_types=1);

namespace SkriptDigital\MailSkript\Model\Sync;

use Magento\Framework\Validator\EmailAddress;
use SkriptDigital\MailSkript\Api\Data\NewsletterSyncItemInterface;
use SkriptDigital\MailSkript\Model\Reason;

/**
 * Pure validation of one item (no I/O). Returns the normalised item, or the NAME of the first failing field (never its
 * value: values may be an address). The website id is only checked for "positive integer" here; whether the website
 * exists is the service's job.
 */
class ItemValidator
{
    public const MAX_EMAIL_LENGTH = 254;
    public const MAX_FUTURE_SECONDS = 300;
    public const ACTION = 'unsubscribe';
    public const CHANNEL = 'email';

    public function __construct(private readonly EmailAddress $emailValidator)
    {
    }

    public function validate(NewsletterSyncItemInterface $item, \DateTimeImmutable $now): ValidatedItem|string
    {
        $eventId = $item->getEventId();
        if (!is_string($eventId)
            || preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/D', $eventId) !== 1) {
            return 'event_id';
        }
        $email = $item->getEmail();
        if (!is_string($email)) {
            return 'email';
        }
        $email = mb_strtolower(trim($email));
        if ($email === '' || strlen($email) > self::MAX_EMAIL_LENGTH || !$this->emailValidator->isValid($email)) {
            return 'email';
        }
        $websiteId = $item->getWebsiteId();
        if (is_string($websiteId) && preg_match('/^[0-9]{1,9}$/D', $websiteId) === 1) {
            $websiteId = (int) $websiteId;
        }
        if (!is_int($websiteId) || $websiteId <= 0) {
            return 'website_id';
        }
        if ($item->getAction() !== self::ACTION) {
            return 'action';
        }
        $reason = $item->getReason();
        if (!is_string($reason) || !in_array($reason, Reason::ALL, true)) {
            return 'reason';
        }
        if ($item->getChannel() !== self::CHANNEL) {
            return 'channel';
        }
        $occurredAt = $this->parseOccurredAt($item->getOccurredAt());
        if ($occurredAt === null || $occurredAt->getTimestamp() > $now->getTimestamp() + self::MAX_FUTURE_SECONDS) {
            return 'occurred_at';
        }

        return new ValidatedItem($eventId, $email, $websiteId, $reason, $occurredAt);
    }

    /**
     * ISO-8601 with a mandatory offset or Z, optional fraction. Calendar overflow (Feb 31) is rejected.
     */
    private function parseOccurredAt(mixed $value): ?\DateTimeImmutable
    {
        if (!is_string($value)
            || preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(\.\d{1,6})?(Z|[+-]\d{2}:\d{2})$/D', $value) !== 1) {
            return null;
        }
        $format = str_contains($value, '.') ? 'Y-m-d\TH:i:s.up' : 'Y-m-d\TH:i:sp';
        $date = \DateTimeImmutable::createFromFormat($format, $value);
        $errors = \DateTimeImmutable::getLastErrors();
        if ($date === false || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))) {
            return null;
        }

        return $date->setTimezone(new \DateTimeZone('UTC'));
    }
}
