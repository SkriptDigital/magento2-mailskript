<?php
declare(strict_types=1);

namespace SkriptDigital\MailSkript\Test\Unit\Model\Sync;

use SkriptDigital\MailSkript\Model\Sync\StaleGuard;
use PHPUnit\Framework\TestCase;

class StaleGuardTest extends TestCase
{
    private function occurred(string $iso): \DateTimeImmutable
    {
        return new \DateTimeImmutable($iso);
    }

    public function testNewerByOneSecondIsStale(): void
    {
        self::assertTrue((new StaleGuard())->isNewer('2026-12-27 09:14:04', $this->occurred('2026-12-27T09:14:03Z')));
    }

    public function testEqualIsNotStale(): void
    {
        self::assertFalse((new StaleGuard())->isNewer('2026-12-27 09:14:03', $this->occurred('2026-12-27T09:14:03Z')));
    }

    public function testOlderIsNotStale(): void
    {
        self::assertFalse((new StaleGuard())->isNewer('2026-12-27 09:14:02', $this->occurred('2026-12-27T09:14:03Z')));
    }

    public function testNullAndEmptyAndGarbageAreNotStale(): void
    {
        $g = new StaleGuard();
        self::assertFalse($g->isNewer(null, $this->occurred('2026-12-27T09:14:03Z')));
        self::assertFalse($g->isNewer('', $this->occurred('2026-12-27T09:14:03Z')));
        self::assertFalse($g->isNewer('not a date', $this->occurred('2026-12-27T09:14:03Z')));
    }

    public function testOffsetAndZuluCompareAsInstants(): void
    {
        $g = new StaleGuard();
        // the column is UTC: 09:14:03 UTC == 12:14:03+03:00
        self::assertFalse($g->isNewer('2026-12-27 09:14:03', $this->occurred('2026-12-27T12:14:03+03:00')));
        self::assertTrue($g->isNewer('2026-12-27 09:14:04', $this->occurred('2026-12-27T12:14:03+03:00')));
        // read as local +03:00 it would be 06:14:04 UTC and look older: it must NOT be read that way
        self::assertTrue($g->isNewer('2026-12-27 12:00:00', $this->occurred('2026-12-27T09:14:03Z')));
    }

    public function testFractionOfASecondIsIgnored(): void
    {
        self::assertFalse((new StaleGuard())->isNewer('2026-12-27 09:14:03', $this->occurred('2026-12-27T09:14:03.900Z')));
    }

    public function testDoesNotDependOnTheDefaultTimezone(): void
    {
        $old = date_default_timezone_get();
        date_default_timezone_set('Europe/Istanbul');
        try {
            self::assertFalse((new StaleGuard())->isNewer('2026-12-27 09:14:03', $this->occurred('2026-12-27T09:14:03Z')));
            self::assertTrue((new StaleGuard())->isNewer('2026-12-27 09:14:04', $this->occurred('2026-12-27T09:14:03Z')));
        } finally {
            date_default_timezone_set($old);
        }
    }
}
