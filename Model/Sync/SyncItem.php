<?php
declare(strict_types=1);

namespace SkriptDigital\MailSkript\Model\Sync;

use Magento\Framework\Api\AbstractSimpleObject;
use SkriptDigital\MailSkript\Api\Data\NewsletterSyncItemInterface;

class SyncItem extends AbstractSimpleObject implements NewsletterSyncItemInterface
{
    public function getEventId()
    {
        return $this->_get('event_id');
    }

    public function setEventId($eventId)
    {
        return $this->setData('event_id', $eventId);
    }

    public function getEmail()
    {
        return $this->_get('email');
    }

    public function setEmail($email)
    {
        return $this->setData('email', $email);
    }

    public function getWebsiteId()
    {
        return $this->_get('website_id');
    }

    public function setWebsiteId($websiteId)
    {
        return $this->setData('website_id', $websiteId);
    }

    public function getAction()
    {
        return $this->_get('action');
    }

    public function setAction($action)
    {
        return $this->setData('action', $action);
    }

    public function getReason()
    {
        return $this->_get('reason');
    }

    public function setReason($reason)
    {
        return $this->setData('reason', $reason);
    }

    public function getOccurredAt()
    {
        return $this->_get('occurred_at');
    }

    public function setOccurredAt($occurredAt)
    {
        return $this->setData('occurred_at', $occurredAt);
    }

    public function getChannel()
    {
        return $this->_get('channel');
    }

    public function setChannel($channel)
    {
        return $this->setData('channel', $channel);
    }
}
