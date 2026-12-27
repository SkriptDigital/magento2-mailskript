<?php
declare(strict_types=1);

namespace SkriptDigital\MailSkript\Model;

/**
 * Config paths of this module (Stores > Configuration > Skript Digital > MailSkript).
 */
final class Config
{
    /** ONE global (default scope) switch for POST /V1/mailskript/newsletter/sync; off = 404. */
    public const SYNC_ENABLED = 'skriptdigital_mailskript/newsletter/sync_enabled';
}
