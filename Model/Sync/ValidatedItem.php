<?php
declare(strict_types=1);

namespace SkriptDigital\MailSkript\Model\Sync;

/**
 * An item that passed ItemValidator, with normalised values (e-mail trimmed + lower case, occurred_at in UTC).
 */
final class ValidatedItem
{
    public function __construct(
        public readonly string $eventId,
        public readonly string $email,
        public readonly int $websiteId,
        public readonly string $reason,
        public readonly \DateTimeImmutable $occurredAt
    ) {
    }
}
