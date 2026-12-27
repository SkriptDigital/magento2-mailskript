<?php
declare(strict_types=1);

namespace SkriptDigital\MailSkript\Model\Sync;

use Magento\Framework\Api\AbstractSimpleObject;
use SkriptDigital\MailSkript\Api\Data\NewsletterSyncResultInterface;

class SyncResult extends AbstractSimpleObject implements NewsletterSyncResultInterface
{
    public const APPLIED = 'applied';
    public const NOOP = 'noop';
    public const CONFLICT_NEWER = 'conflict_newer';
    public const INVALID = 'invalid';

    public static function of(string $eventId, string $result): self
    {
        return new self(['event_id' => $eventId, 'result' => $result]);
    }

    public function getEventId()
    {
        return $this->_get('event_id');
    }

    public function getResult()
    {
        return $this->_get('result');
    }
}
