<?php
declare(strict_types=1);

namespace SkriptDigital\MailSkript\Api\Data;

/**
 * One MailSkript consent event. Exactly these 7 fields.
 */
interface NewsletterSyncItemInterface
{
    /**
     * @return string
     */
    public function getEventId();

    /**
     * @param string $eventId
     * @return $this
     */
    public function setEventId($eventId);

    /**
     * @return string
     */
    public function getEmail();

    /**
     * @param string $email
     * @return $this
     */
    public function setEmail($email);

    /**
     * @return int
     */
    public function getWebsiteId();

    /**
     * @param int $websiteId
     * @return $this
     */
    public function setWebsiteId($websiteId);

    /**
     * @return string
     */
    public function getAction();

    /**
     * @param string $action
     * @return $this
     */
    public function setAction($action);

    /**
     * @return string
     */
    public function getReason();

    /**
     * @param string $reason
     * @return $this
     */
    public function setReason($reason);

    /**
     * @return string
     */
    public function getOccurredAt();

    /**
     * @param string $occurredAt
     * @return $this
     */
    public function setOccurredAt($occurredAt);

    /**
     * @return string
     */
    public function getChannel();

    /**
     * @param string $channel
     * @return $this
     */
    public function setChannel($channel);
}
