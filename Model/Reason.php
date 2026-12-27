<?php
declare(strict_types=1);

namespace SkriptDigital\MailSkript\Model;

/**
 * Why a subscriber is written back as unsubscribed. Closed list (request field `reason`).
 */
final class Reason
{
    public const UNSUBSCRIBE = 'unsubscribe';
    public const BOUNCE = 'bounce';
    public const COMPLAINT = 'complaint';
    public const ALL = [self::UNSUBSCRIBE, self::BOUNCE, self::COMPLAINT];
}
