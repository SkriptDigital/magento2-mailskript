<?php
declare(strict_types=1);

namespace SkriptDigital\MailSkript\Test\Unit\Model\Sync;

use SkriptDigital\MailSkript\Model\Sync\SubscriberLookup;
use SkriptDigital\MailSkript\Test\Unit\Fake\FakeSubscriber;
use SkriptDigital\MailSkript\Test\Unit\Fake\FakeSubscriberCollection;
use SkriptDigital\MailSkript\Test\Unit\Fake\SyncWorld;
use PHPUnit\Framework\TestCase;

class SubscriberLookupTest extends TestCase
{
    private function lookup(SyncWorld $w): SubscriberLookup
    {
        return new SubscriberLookup($w->collectionFactory());
    }

    public function testOneQueryWithOrOverEmailAndCustomerAndInOverTheWebsiteStores(): void
    {
        $w = new SyncWorld($this);
        $w->seed(1, 1, ['store_id' => 1]);
        self::assertSame([1], $this->lookup($w)->findIds('ada@example.com', 7, [1, 2]));
        self::assertSame(1, FakeSubscriberCollection::$queries);
        $filters = FakeSubscriberCollection::$history[0];
        self::assertSame([
            [['subscriber_email', 'customer_id'], [['eq' => 'ada@example.com'], ['eq' => 7]]],
            ['store_id', ['in' => [1, 2]]],
        ], $filters);
    }

    public function testGuestHasNoCustomerBranch(): void
    {
        $w = new SyncWorld($this);
        $w->seed(1, 1, ['customer_id' => 7, 'subscriber_email' => 'other@example.com']);
        self::assertSame([], $this->lookup($w)->findIds('ada@example.com', null, [1, 2]));
        self::assertSame([['subscriber_email', ['eq' => 'ada@example.com']], ['store_id', ['in' => [1, 2]]]], FakeSubscriberCollection::$history[0]);
    }

    public function testRowFoundByEmailOrByCustomerIdAndNotDuplicated(): void
    {
        $w = new SyncWorld($this);
        $w->seed(1, 1, ['subscriber_email' => 'old-address@example.com', 'customer_id' => 7]);
        $w->seed(2, 1, ['subscriber_email' => 'ada@example.com']);
        $w->seed(3, 1, ['subscriber_email' => 'ada@example.com', 'customer_id' => 7]);
        $w->seed(4, 1, ['subscriber_email' => 'somebody@example.com']);
        self::assertSame([1, 2, 3], $this->lookup($w)->findIds('ada@example.com', 7, [1, 2]));
    }

    public function testOtherWebsitesAndRowsWithoutAStoreAreNeverReturned(): void
    {
        $w = new SyncWorld($this);
        $w->seed(1, 1, ['store_id' => 3]);        // website 2
        $w->seed(2, 1, ['store_id' => null]);
        $w->seed(3, 1, ['store_id' => 0]);
        $w->seed(4, 1, ['store_id' => 2]);        // website 1
        self::assertSame([4], $this->lookup($w)->findIds('ada@example.com', null, [1, 2]));
    }

    public function testNoStoresNoQuery(): void
    {
        $w = new SyncWorld($this);
        self::assertSame([], $this->lookup($w)->findIds('ada@example.com', 7, [0]));
        self::assertSame(0, FakeSubscriberCollection::$queries);
    }
}
