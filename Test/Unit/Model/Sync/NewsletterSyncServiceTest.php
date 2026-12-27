<?php
declare(strict_types=1);

namespace SkriptDigital\MailSkript\Test\Unit\Model\Sync;

use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Webapi\Exception as WebapiException;
use SkriptDigital\MailSkript\Model\Sync\NewsletterSyncService;
use SkriptDigital\MailSkript\Test\Unit\Fake\FakeSubscriber;
use SkriptDigital\MailSkript\Test\Unit\Fake\FakeSubscriberCollection;
use SkriptDigital\MailSkript\Test\Unit\Fake\SyncWorld;
use PHPUnit\Framework\TestCase;

class NewsletterSyncServiceTest extends TestCase
{
    // flag, limit, probe

    public function testFlagOffIs404BeforeAnyLookupAndIsReadAtDefaultScope(): void
    {
        $w = new SyncWorld($this, ['skriptdigital_mailskript/newsletter/sync_enabled' => '0']);
        $w->seed(1, 1);
        try {
            $w->run([$w->item()]);
            self::fail('expected 404');
        } catch (NoSuchEntityException $e) {
            self::assertTrue(true);
        }
        self::assertSame(0, $w->websiteLookups);
        self::assertSame(0, $w->customerLookups);
        self::assertSame(0, FakeSubscriberCollection::$queries);
        self::assertSame([['skriptdigital_mailskript/newsletter/sync_enabled', 'default', null]], $w->flagCalls);
        self::assertSame(1, $w->status(1));
    }

    public function testFlagOffWinsOverTheItemLimit(): void
    {
        $w = new SyncWorld($this, ['skriptdigital_mailskript/newsletter/sync_enabled' => '0']);
        $this->expectException(NoSuchEntityException::class);
        $w->run(array_fill(0, 21, $w->item()));
    }

    public function testMoreThanTwentyItemsIs400BeforeAnyWork(): void
    {
        $w = new SyncWorld($this);
        $w->seed(1, 1);
        try {
            $w->run(array_fill(0, 21, $w->item()));
            self::fail('expected 400');
        } catch (WebapiException $e) {
            self::assertSame(400, $e->getHttpCode());
        }
        self::assertSame(0, $w->websiteLookups);
        self::assertSame(1, $w->status(1));
    }

    public function testTwentyItemsAreAcceptedAndEmptyProbeWritesNothing(): void
    {
        $w = new SyncWorld($this);
        self::assertSame([], $w->run([]));
        self::assertSame(20, count($w->run(array_fill(0, 20, $w->item()))));
        self::assertSame(0, FakeSubscriber::$mailsSent);
    }

    // status matrix

    public function testEveryActiveStatusIsUnsubscribedThroughTheWriterWithTheReason(): void
    {
        foreach ([1, 2, 4] as $status) {
            foreach (['unsubscribe', 'bounce', 'complaint'] as $reason) {
                $w = new SyncWorld($this);
                $w->seed(1, $status);
                self::assertSame(['applied'], $w->run([$w->item(['reason' => $reason])]), $status . $reason);
                self::assertSame(3, $w->status(1));
                // the status is already 3 when the writer is called; the writer is the only place that saves
                self::assertSame([[1, $reason, 3]], $w->writes);
                self::assertSame([1], FakeSubscriber::$saved);
            }
        }
    }

    public function testTheRowIsLoadedBeforeTheWriteSoOrigDataHoldsTheOldStatus(): void
    {
        // other modules' save observers read getOrigData('subscriber_status'): only a load() fills it
        $w = new SyncWorld($this);
        $w->seed(1, 1);
        $seen = null;
        FakeSubscriber::$onSave = static function (FakeSubscriber $s) use (&$seen) {
            $seen = [$s->getOrigData('subscriber_status'), (int) $s->getData('subscriber_status')];
        };
        $w->run([$w->item()]);
        FakeSubscriber::$onSave = null;
        self::assertSame([1, 3], $seen);
    }

    public function testAlreadyUnsubscribedAndNoRowAreBothNoopOnTheWire(): void
    {
        $w = new SyncWorld($this);
        $w->seed(1, 3, ['subscriber_email' => 'gone@example.com']);
        self::assertSame(['noop'], $w->run([$w->item(['email' => 'gone@example.com'])]));
        self::assertSame(['noop'], $w->run([$w->item(['email' => 'nobody@example.com'])]));
        self::assertSame([], $w->writes);
        self::assertSame([], FakeSubscriber::$saved);
        // the log keeps the difference
        self::assertStringContainsString('already unsubscribed', $w->info[0]);
        self::assertStringContainsString('not_found', $w->info[1]);
    }

    public function testOnlyStatusThreeRowIsNoopEvenWithANewerChange(): void
    {
        $w = new SyncWorld($this);
        $w->seed(1, 3, ['change_status_at' => '2026-12-27 09:59:00']);
        self::assertSame(['noop'], $w->run([$w->item()]));
    }

    public function testCustomerRowAndGuestRowOfTheSameWebsiteAreBothUnsubscribed(): void
    {
        $w = new SyncWorld($this);
        $w->customers['ada@example.com'] = ['id' => 7, 'website' => 1];
        $w->seed(1, 1, ['customer_id' => 7, 'subscriber_email' => 'old@example.com']); // customer's row, old address
        $w->seed(2, 1, ['subscriber_email' => 'ada@example.com']);                      // guest row of the address
        $w->seed(3, 1, ['subscriber_email' => 'ada@example.com', 'store_id' => 2]);     // second store view, same website
        self::assertSame(['applied'], $w->run([$w->item()]));
        self::assertSame([3, 3, 3], [$w->status(1), $w->status(2), $w->status(3)]);
        self::assertSame([1, 2, 3], array_column($w->writes, 0));
        self::assertSame(1, FakeSubscriberCollection::$queries);
    }

    public function testOtherWebsiteAndRowsWithoutStoreAreUntouched(): void
    {
        $w = new SyncWorld($this);
        $w->seed(1, 1, ['store_id' => 3]);      // website 2
        $w->seed(2, 1, ['store_id' => null]);
        $w->seed(3, 1, ['store_id' => 0]);
        $w->seed(4, 1, ['store_id' => 1]);
        self::assertSame(['applied'], $w->run([$w->item()]));
        self::assertSame([1, 1, 1, 3], [$w->status(1), $w->status(2), $w->status(3), $w->status(4)]);
        self::assertSame([4], FakeSubscriber::$saved);
        self::assertSame(['noop'], $w->run([$w->item(['website_id' => 2, 'email' => 'x@example.com'])]));
    }

    public function testWebsiteTwoIsServedFromItsOwnStores(): void
    {
        $w = new SyncWorld($this);
        $w->seed(1, 1, ['store_id' => 3]);
        $w->seed(2, 1, ['store_id' => 1]);
        self::assertSame(['applied'], $w->run([$w->item(['website_id' => 2])]));
        self::assertSame([3, 1], [$w->status(1), $w->status(2)]);
    }

    public function testDuplicateEmailInOneBatchSecondIsNoop(): void
    {
        $w = new SyncWorld($this);
        $w->seed(1, 1);
        self::assertSame(['applied', 'noop'], $w->run([
            $w->item(['event_id' => '11111111-1111-4111-8111-111111111111']),
            $w->item(['event_id' => '22222222-2222-4222-8222-222222222222']),
        ]));
        self::assertSame([1], array_column($w->writes, 0));
        self::assertCount(1, $w->published);
    }

    public function testResultsKeepTheOrderAndEventIdsAndNothingElse(): void
    {
        $w = new SyncWorld($this);
        $w->seed(1, 1);
        $res = $w->service()->sync([
            $w->item(['event_id' => '11111111-1111-4111-8111-111111111111', 'email' => 'nobody@example.com']),
            $w->item(['event_id' => '22222222-2222-4222-8222-222222222222']),
            $w->item(['event_id' => '33333333-3333-4333-8333-333333333333', 'channel' => 'sms']),
        ]);
        self::assertSame(
            [['event_id' => '11111111-1111-4111-8111-111111111111', 'result' => 'noop'],
             ['event_id' => '22222222-2222-4222-8222-222222222222', 'result' => 'applied'],
             ['event_id' => '33333333-3333-4333-8333-333333333333', 'result' => 'invalid']],
            array_map(static fn ($r) => $r->__toArray(), $res)
        );
        self::assertFalse(str_contains(json_encode(array_map(static fn ($r) => $r->__toArray(), $res)), '@'));
    }

    // invalid

    public function testInvalidItemsTouchNothingAndLogOnlyTheFieldName(): void
    {
        $w = new SyncWorld($this);
        $w->seed(1, 1);
        $bad = [
            ['website_id' => 0], ['website_id' => 99], ['action' => 'subscribe'], ['reason' => 'x'], ['channel' => 'sms'],
            ['email' => 'not an address'], ['occurred_at' => '2026-12-27T09:14:03'], ['event_id' => 'nope'],
        ];
        $results = $w->run(array_map(fn ($o) => $w->item($o), $bad));
        self::assertSame(array_fill(0, count($bad), 'invalid'), $results);
        self::assertSame(1, $w->status(1));
        self::assertSame([], FakeSubscriber::$saved);
        self::assertStringContainsString('field website_id', $w->info[0]);
        self::assertStringContainsString('field website_id', $w->info[1]); // unknown website: the field, not the value
        self::assertStringNotContainsString('not an address', $w->allLogs());
        self::assertStringNotContainsString('subscribe,', $w->allLogs());
    }

    // stale guard

    public function testNewerRowByOneSecondIsConflictAndNothingIsTouched(): void
    {
        $w = new SyncWorld($this);
        $w->seed(1, 1, ['change_status_at' => '2026-12-27 09:14:04']);
        $before = FakeSubscriber::$table;
        self::assertSame(['conflict_newer'], $w->run([$w->item()]));
        self::assertSame($before, FakeSubscriber::$table);
        self::assertSame([], $w->writes);
        self::assertSame(0, FakeSubscriber::$mailsSent);
    }

    public function testEqualAndNullChangeStatusAtApply(): void
    {
        foreach (['2026-12-27 09:14:03', null] as $at) {
            $w = new SyncWorld($this);
            $w->seed(1, 1, ['change_status_at' => $at]);
            self::assertSame(['applied'], $w->run([$w->item()]), (string) $at);
        }
    }

    public function testOffsetOccurredAtIsComparedAsAnInstantAgainstTheUtcColumn(): void
    {
        $w = new SyncWorld($this);
        $w->seed(1, 1, ['change_status_at' => '2026-12-27 09:14:03']);
        self::assertSame(['applied'], $w->run([$w->item(['occurred_at' => '2026-12-27T12:14:03+03:00'])]));
        $w = new SyncWorld($this);
        $w->seed(1, 1, ['change_status_at' => '2026-12-27 09:14:04']);
        self::assertSame(['conflict_newer'], $w->run([$w->item(['occurred_at' => '2026-12-27T12:14:03+03:00'])]));
    }

    public function testOneNewerRowAmongSeveralStopsEverything(): void
    {
        foreach ([1, 2, 4] as $status) { // the guard covers status 1, 2 and 4
            $w = new SyncWorld($this);
            $w->seed(1, 1, ['change_status_at' => '2026-12-01 00:00:00']);
            $w->seed(2, $status, ['store_id' => 2, 'change_status_at' => '2026-12-27 09:14:04']);
            self::assertSame(['conflict_newer'], $w->run([$w->item()]), (string) $status);
            self::assertSame([1, $status], [$w->status(1), $w->status(2)]);
            self::assertSame([], FakeSubscriber::$saved);
        }
    }

    public function testNewerChangeOnAnUnsubscribedRowDoesNotBlock(): void
    {
        $w = new SyncWorld($this);
        $w->seed(1, 1, ['change_status_at' => '2026-12-01 00:00:00']);
        $w->seed(2, 3, ['store_id' => 2, 'change_status_at' => '2026-12-27 09:59:00']);
        self::assertSame(['applied'], $w->run([$w->item()]));
        self::assertSame([3, 3], [$w->status(1), $w->status(2)]);
        self::assertSame([1], FakeSubscriber::$saved);
    }

    public function testResendAfterOurOwnWriteIsNoopNotConflict(): void
    {
        $w = new SyncWorld($this);
        FakeSubscriber::$gmtNow = '2026-12-27 10:00:00'; // core stamps change_status_at on the status change
        $w->seed(1, 1);
        self::assertSame(['applied'], $w->run([$w->item()]));
        self::assertSame('2026-12-27 10:00:00', $w->row(1)['change_status_at']);
        self::assertSame(['noop'], $w->run([$w->item()]));
    }

    // consent source

    public function testDbErrorMidBatchIsAnExceptionAndEarlierItemsStayDone(): void
    {
        $w = new SyncWorld($this);
        $w->seed(1, 1, ['subscriber_email' => 'a@example.com']);
        $w->seed(2, 1, ['subscriber_email' => 'b@example.com']);
        $w->seed(3, 1, ['subscriber_email' => 'c@example.com']);
        FakeSubscriber::$saveFailsFor = [2];
        try {
            $w->run([
                $w->item(['email' => 'a@example.com']),
                $w->item(['email' => 'b@example.com']),
                $w->item(['email' => 'c@example.com']),
            ]);
            self::fail('expected the DB error');
        } catch (\RuntimeException $e) {
            self::assertTrue(true);
        }
        self::assertSame([3, 1, 1], [$w->status(1), $w->status(2), $w->status(3)]);
        self::assertCount(1, $w->critical);
        self::assertStringNotContainsString('b@example.com', $w->allLogs());
        self::assertStringContainsString('RuntimeException code 1213', $w->critical[0]);
        // MailSkript resends the batch: done items answer noop, the rest is applied
        FakeSubscriber::$saveFailsFor = [];
        self::assertSame(['noop', 'applied', 'applied'], $w->run([
            $w->item(['email' => 'a@example.com']),
            $w->item(['email' => 'b@example.com']),
            $w->item(['email' => 'c@example.com']),
        ]));
    }

    public function testNoOuterTransactionAndNoSubscribeOrConfirmCallInTheServiceCode(): void
    {
        $dir = dirname(__DIR__, 4) . '/Model/Sync';
        foreach (glob($dir . '/*.php') as $file) {
            $code = (string) file_get_contents($file);
            $code = preg_replace('#/\*.*?\*/#s', '', $code);       // comments may name what is forbidden
            $code = preg_replace('#^\s*//.*$#m', '', $code);
            foreach (['beginTransaction', 'commit()', 'rollBack', 'SubscriptionManager', '->unsubscribe(', '->subscribe(', '->confirm(',
                'subscribeCustomer', 'setStatus(', 'ResourceConnection', 'AdapterInterface', 'STATUS_SUBSCRIBED_SET'] as $forbidden) {
                self::assertStringNotContainsString($forbidden, $code, basename($file) . ' contains ' . $forbidden);
            }
        }
        $ctor = (new \ReflectionClass(NewsletterSyncService::class))->getConstructor();
        foreach ($ctor->getParameters() as $p) {
            self::assertFalse(str_contains((string) $p->getType(), 'ResourceConnection'));
        }
    }

    public function testNoDomainIsHardcoded(): void
    {
        foreach (glob(dirname(__DIR__, 4) . '/Model/{Sync,Newsletter}/*.php', GLOB_BRACE) as $file) {
            self::assertSame(0, preg_match('/https?:\/\/|mailskript\.(com|io)/i', (string) file_get_contents($file)), basename($file));
        }
    }

    // store e-mail (queued, at most one per item)

    public function testUnsubscribeReasonQueuesOneMailAndSendsNothingInTheRequest(): void
    {
        $w = new SyncWorld($this);
        $w->seed(1, 1, ['store_id' => 2]);
        $w->run([$w->item()]);
        self::assertSame([[1, 2]], $w->published);
        self::assertSame(0, FakeSubscriber::$mailsSent);
    }

    public function testMailOnlyForARowThatWasSubscribed(): void
    {
        foreach ([2, 3, 4] as $status) {
            $w = new SyncWorld($this);
            $w->seed(1, $status);
            $w->run([$w->item()]);
            self::assertSame([], $w->published, 'status ' . $status);
        }
    }

    public function testNoMailForBounceAndComplaintForNow(): void
    {
        foreach (['bounce', 'complaint'] as $reason) {
            $w = new SyncWorld($this);
            $w->seed(1, 1);
            self::assertSame(['applied'], $w->run([$w->item(['reason' => $reason])]));
            self::assertSame([], $w->published, $reason);
        }
    }

    public function testCustomerAndGuestRowsQueueOneMailAndNeverToAnOldAddress(): void
    {
        $w = new SyncWorld($this);
        $w->customers['ada@example.com'] = ['id' => 7, 'website' => 1];
        $w->seed(1, 1, ['customer_id' => 7, 'subscriber_email' => 'old@example.com']); // customer's row, OLD address
        $w->seed(2, 1, ['subscriber_email' => 'Ada@Example.com']);                    // row of the requested address
        $w->seed(3, 1, ['subscriber_email' => 'ada@example.com', 'store_id' => 2]);     // a second row of the same address
        self::assertSame(['applied'], $w->run([$w->item()]));
        self::assertSame([3, 3, 3], [$w->status(1), $w->status(2), $w->status(3)]);
        self::assertSame([[2, 1]], $w->published);
    }

    public function testOldAddressRowAloneQueuesNoMail(): void
    {
        $w = new SyncWorld($this);
        $w->customers['ada@example.com'] = ['id' => 7, 'website' => 1];
        $w->seed(1, 1, ['customer_id' => 7, 'subscriber_email' => 'old@example.com']);
        self::assertSame(['applied'], $w->run([$w->item()]));
        self::assertSame(3, $w->status(1));
        self::assertSame([], $w->published);
    }

    public function testQueueErrorKeepsTheResultAppliedAndLogsClassAndCodeOnly(): void
    {
        $w = new SyncWorld($this);
        $w->seed(1, 1);
        $w->publishFails = new \RuntimeException('INSERT ... ada@example.com', 77);
        self::assertSame(['applied'], $w->run([$w->item()]));
        self::assertSame(3, $w->status(1));
        self::assertSame([1], array_column($w->writes, 0));
        self::assertCount(1, $w->critical);
        self::assertStringContainsString('RuntimeException code 77', $w->critical[0]);
        self::assertStringNotContainsString('ada@example.com', $w->critical[0]);
    }

    public function testMailIsQueuedAfterTheSaveNotBefore(): void
    {
        $w = new SyncWorld($this);
        $w->seed(1, 1);
        $w->run([$w->item()]);
        self::assertSame(3, $w->status(1));
        self::assertSame([1], FakeSubscriber::$saved);
        self::assertSame([[1, 1]], $w->published);
    }

    // lock

    public function testLockPerWebsiteAndAddressWrapsTheWorkAndIsReleased(): void
    {
        $w = new SyncWorld($this);
        $w->seed(1, 1);
        $w->run([$w->item(), $w->item(['website_id' => 2, 'email' => 'x@example.com'])]);
        self::assertCount(2, $w->locks->asked);
        self::assertSame('sd_ms_sync_' . substr(hash('sha256', '1|ada@example.com'), 0, 32), $w->locks->asked[0]);
        self::assertNotSame($w->locks->asked[0], $w->locks->asked[1]);
        self::assertSame([], $w->locks->held);
    }

    public function testLockFailureThrowsAndTouchesNothing(): void
    {
        $w = new SyncWorld($this);
        $w->seed(1, 1);
        $w->locks->refuseAll = true;
        try {
            $w->run([$w->item()]);
            self::fail('expected an exception (500)');
        } catch (\RuntimeException $e) {
            self::assertTrue(true);
        }
        self::assertSame(1, $w->status(1));
        self::assertSame([], FakeSubscriber::$saved);
        self::assertSame([], $w->published);
    }

    public function testLockIsReleasedWhenTheSaveThrows(): void
    {
        $w = new SyncWorld($this);
        $w->seed(1, 1);
        FakeSubscriber::$saveFailsFor = [1];
        try {
            $w->run([$w->item()]);
        } catch (\RuntimeException $e) {
            // expected
        }
        self::assertSame([], $w->locks->held);
    }

    public function testInvalidItemTakesNoLock(): void
    {
        $w = new SyncWorld($this);
        $w->run([$w->item(['channel' => 'sms'])]);
        self::assertSame([], $w->locks->asked);
    }

    // privacy

    public function testNoAddressInAnyLog(): void
    {
        $w = new SyncWorld($this);
        $w->seed(1, 1);
        $w->publishFails = new \RuntimeException('failed for ada@example.com');
        $w->run([$w->item(), $w->item(['email' => 'nobody@example.com']), $w->item(['website_id' => 0])]);
        self::assertStringNotContainsString('ada@example.com', $w->allLogs());
        self::assertStringNotContainsString('nobody@example.com', $w->allLogs());
        self::assertStringContainsString(SyncWorld::EVENT, $w->allLogs());
    }
}
