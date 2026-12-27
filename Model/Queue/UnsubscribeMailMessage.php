<?php
declare(strict_types=1);

namespace SkriptDigital\MailSkript\Model\Queue;

use SkriptDigital\MailSkript\Api\Data\UnsubscribeMailMessageInterface;

class UnsubscribeMailMessage implements UnsubscribeMailMessageInterface
{
    private int $subscriberId = 0;
    private int $storeId = 0;

    public function getSubscriberId()
    {
        return $this->subscriberId;
    }

    public function setSubscriberId($subscriberId)
    {
        $this->subscriberId = (int) $subscriberId;

        return $this;
    }

    public function getStoreId()
    {
        return $this->storeId;
    }

    public function setStoreId($storeId)
    {
        $this->storeId = (int) $storeId;

        return $this;
    }
}
