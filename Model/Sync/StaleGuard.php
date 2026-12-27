<?php
declare(strict_types=1);

namespace SkriptDigital\MailSkript\Model\Sync;

/**
 * "The store changed this row after the event happened": newsletter_subscriber.change_status_at (UTC timestamp, written
 * by Subscriber::beforeSave in gmtDate(), read back in the '+00:00' DB session) strictly after occurred_at.
 * Equal or NULL / unreadable = not newer (an opt-out is honoured when in doubt). No clock margin.
 */
class StaleGuard
{
    public function isNewer(?string $changeStatusAt, \DateTimeImmutable $occurredAt): bool
    {
        $changeStatusAt = trim((string) $changeStatusAt);
        if ($changeStatusAt === '') {
            return false;
        }
        try {
            $changed = new \DateTimeImmutable($changeStatusAt, new \DateTimeZone('UTC'));
        } catch (\Exception $e) {
            return false;
        }

        return $changed->getTimestamp() > $occurredAt->getTimestamp();
    }
}
