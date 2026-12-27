<?php
declare(strict_types=1);

namespace SkriptDigital\MailSkript\Model\Queue;

use Magento\Framework\MessageQueue\PublisherInterface;
use SkriptDigital\MailSkript\Api\Data\UnsubscribeMailMessageInterfaceFactory;

/**
 * Puts "send the store's unsubscribe mail of this subscriber row" on the queue (db connection), used by the MailSkript
 * sync endpoint: the REST request never talks to SMTP. The message carries the subscriber id and store id only.
 */
class UnsubscribeMailPublisher
{
    public const TOPIC = 'skriptdigital.mailskript.unsubscribe.mail';

    public function __construct(
        private readonly PublisherInterface $publisher,
        private readonly UnsubscribeMailMessageInterfaceFactory $messageFactory
    ) {
    }

    /**
     * @throws \Throwable when the message cannot be queued
     */
    public function publish(int $subscriberId, int $storeId): void
    {
        $message = $this->messageFactory->create();
        $message->setSubscriberId($subscriberId);
        $message->setStoreId($storeId);
        $this->publisher->publish(self::TOPIC, $message);
    }
}
