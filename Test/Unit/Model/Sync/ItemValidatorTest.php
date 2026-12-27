<?php
declare(strict_types=1);

namespace SkriptDigital\MailSkript\Test\Unit\Model\Sync;

use Magento\Framework\Validator\EmailAddress;
use SkriptDigital\MailSkript\Model\Sync\ItemValidator;
use SkriptDigital\MailSkript\Model\Sync\SyncItem;
use SkriptDigital\MailSkript\Model\Sync\ValidatedItem;
use PHPUnit\Framework\TestCase;

class ItemValidatorTest extends TestCase
{
    private const NOW = '2026-12-27T10:00:00Z';

    private function validate(array $override): ValidatedItem|string
    {
        $d = $override + [
            'event_id' => '2f1c0c8e-4b7a-4d55-9a0e-6f3c2d1b9a10', 'email' => 'ayse@example.com', 'website_id' => 1,
            'action' => 'unsubscribe', 'reason' => 'unsubscribe', 'occurred_at' => '2026-12-27T09:14:03Z', 'channel' => 'email',
        ];

        return (new ItemValidator(new EmailAddress()))->validate(new SyncItem($d), new \DateTimeImmutable(self::NOW));
    }

    public function testValidItemIsNormalised(): void
    {
        $v = $this->validate(['email' => '  AYSE@Example.COM ', 'occurred_at' => '2026-12-27T12:14:03+03:00']);
        self::assertTrue($v instanceof ValidatedItem);
        self::assertSame('ayse@example.com', $v->email);
        self::assertSame(1, $v->websiteId);
        self::assertSame('2026-12-27T09:14:03+00:00', $v->occurredAt->format('c'));
    }

    public function testEveryReasonIsAccepted(): void
    {
        foreach (['unsubscribe', 'bounce', 'complaint'] as $reason) {
            self::assertTrue($this->validate(['reason' => $reason]) instanceof ValidatedItem, $reason);
        }
    }

    public function testFailureNamesTheFieldNeverTheValue(): void
    {
        $table = [
            ['event_id', ['event_id' => '2F1C0C8E-4B7A-4D55-9A0E-6F3C2D1B9A10']], // upper case
            ['event_id', ['event_id' => 'not-a-uuid']],
            ['event_id', ['event_id' => null]],
            ['email', ['email' => 'no-at-sign']],
            ['email', ['email' => '']],
            ['email', ['email' => str_repeat('a', 250) . '@example.com']],
            ['email', ['email' => 42]],
            ['website_id', ['website_id' => 0]],
            ['website_id', ['website_id' => -1]],
            ['website_id', ['website_id' => 'one']],
            ['website_id', ['website_id' => null]],
            ['action', ['action' => 'subscribe']],
            ['action', ['action' => 'confirm']],
            ['reason', ['reason' => 'manual']],
            ['reason', ['reason' => null]],
            ['channel', ['channel' => 'sms']],
            ['occurred_at', ['occurred_at' => '2026-12-27T09:14:03']],      // no offset
            ['occurred_at', ['occurred_at' => '2026-12-27 09:14:03Z']],
            ['occurred_at', ['occurred_at' => '2026-02-31T09:14:03Z']],      // calendar overflow
            ['occurred_at', ['occurred_at' => '2026-12-27T25:00:00Z']],
            ['occurred_at', ['occurred_at' => 'yesterday']],
            ['occurred_at', ['occurred_at' => '2026-12-27T10:05:01Z']],      // > 5 min in the future
        ];
        foreach ($table as [$field, $override]) {
            self::assertSame($field, $this->validate($override), json_encode($override));
        }
    }

    public function testFutureToleranceIsFiveMinutes(): void
    {
        self::assertTrue($this->validate(['occurred_at' => '2026-12-27T10:05:00Z']) instanceof ValidatedItem);
        self::assertSame('occurred_at', $this->validate(['occurred_at' => '2026-12-27T10:05:01Z']));
    }

    public function testFractionAndNumericStringWebsite(): void
    {
        $v = $this->validate(['occurred_at' => '2026-12-27T09:14:03.250Z', 'website_id' => '2']);
        self::assertTrue($v instanceof ValidatedItem);
        self::assertSame(2, $v->websiteId);
    }

    public function testEmailLengthLimitIs254(): void
    {
        self::assertSame('email', $this->validate(['email' => str_repeat('a', 250) . '@b.co']));
        self::assertSame('email', $this->validate(['email' => str_repeat('a', 255)]));
    }
}
