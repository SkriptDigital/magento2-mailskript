<?php
declare(strict_types=1);

namespace SkriptDigital\MailSkript\Model\Sync;

/**
 * Only here so tests can fix "now".
 */
class Clock
{
    public function now(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
    }
}
