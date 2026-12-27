<?php
declare(strict_types=1);

namespace SkriptDigital\MailSkript\Api\Data;

/**
 * Queue message of topic skriptdigital.mailskript.unsubscribe.mail: only ids, never the address
 * (the consumer re-reads the row).
 */
interface UnsubscribeMailMessageInterface
{
    /**
     * @return int
     */
    public function getSubscriberId();

    /**
     * @param int $subscriberId
     * @return $this
     */
    public function setSubscriberId($subscriberId);

    /**
     * @return int
     */
    public function getStoreId();

    /**
     * @param int $storeId
     * @return $this
     */
    public function setStoreId($storeId);
}
