<?php
declare(strict_types=1);

namespace SkriptDigital\MailSkript\Model\Queue;

use Magento\Framework\Translate\Inline\StateInterface;
use Magento\Newsletter\Model\Subscriber;
use Magento\Newsletter\Model\SubscriberFactory;
use SkriptDigital\MailSkript\Api\Data\UnsubscribeMailMessageInterface;
use Psr\Log\LoggerInterface;

/**
 * Consumer `skriptdigital_mailskript_unsubscribe_mail`. Re-reads the row and sends the store's unsubscribe e-mail
 * (core Subscriber::sendUnsubscriptionEmail()) only when it is still UNSUBSCRIBED (it may have been re-subscribed since).
 * Errors are logged (exception class and code only: a SQL / mail message may contain the address) and swallowed, so the
 * message is acknowledged and a mail is never sent twice by a retry. inlineTranslation->resume() runs in a finally block.
 */
class UnsubscribeMailConsumer
{
    private const STATUS_UNSUBSCRIBED = 3;

    public function __construct(
        private readonly SubscriberFactory $subscriberFactory,
        private readonly StateInterface $inlineTranslation,
        private readonly LoggerInterface $logger
    ) {
    }

    public function process(UnsubscribeMailMessageInterface $message): void
    {
        $id = (int) $message->getSubscriberId();
        try {
            if ($id <= 0) {
                return;
            }
            /** @var Subscriber $subscriber */
            $subscriber = $this->subscriberFactory->create()->load($id);
            if (!$subscriber->getId() || (int) $subscriber->getData('subscriber_status') !== self::STATUS_UNSUBSCRIBED) {
                return;
            }
            try {
                $subscriber->sendUnsubscriptionEmail();
            } finally {
                $this->inlineTranslation->resume();
            }
        } catch (\Throwable $e) {
            $this->logger->critical(
                'Newsletter unsubscribe mail failed (subscriber ' . $id . '): ' . get_class($e) . ' code ' . (int) $e->getCode()
            );
        }
    }
}
