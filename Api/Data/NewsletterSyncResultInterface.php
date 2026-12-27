<?php
declare(strict_types=1);

namespace SkriptDigital\MailSkript\Api\Data;

/**
 * Answer for one item: the event id and applied | noop | conflict_newer | invalid. Nothing else (no e-mail, no ids).
 */
interface NewsletterSyncResultInterface
{
    /**
     * @return string
     */
    public function getEventId();

    /**
     * @return string
     */
    public function getResult();
}
