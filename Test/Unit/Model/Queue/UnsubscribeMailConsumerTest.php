<?php
declare(strict_types=1);

namespace SkriptDigital\MailSkript\Test\Unit\Model\Queue;

use Magento\Framework\Translate\Inline\StateInterface;
use Magento\Newsletter\Model\SubscriberFactory;
use SkriptDigital\MailSkript\Model\Queue\UnsubscribeMailMessage;
use SkriptDigital\MailSkript\Model\Queue\UnsubscribeMailConsumer;
use SkriptDigital\MailSkript\Test\Unit\Fake\FakeSubscriber;
use SkriptDigital\MailSkript\Test\Unit\Fake\SyncWorld;
use PHPUnit\Framework\TestCase;

class UnsubscribeMailConsumerTest extends TestCase
{
    private int $resumes = 0;

    private function consumer(SyncWorld $w): UnsubscribeMailConsumer
    {
        $factory = $this->createMock(SubscriberFactory::class);
        $factory->method('create')->willReturnCallback(static fn () => new FakeSubscriber());
        $state = $this->createMock(StateInterface::class);
        $state->method('resume')->willReturnCallback(function () {
            $this->resumes++;
        });

        return new UnsubscribeMailConsumer($factory, $state, $w->logger());
    }

    private function message(int $id): UnsubscribeMailMessage
    {
        return (new UnsubscribeMailMessage())->setSubscriberId($id)->setStoreId(1);
    }

    public function testSendsOnlyWhenTheRowIsStillUnsubscribed(): void
    {
        $this->resumes = 0;
        $w = new SyncWorld($this);
        $w->seed(1, 3);
        $this->consumer($w)->process($this->message(1));
        self::assertSame(1, FakeSubscriber::$mailsSent);
        self::assertSame(1, $this->resumes);
    }

    public function testDoesNotSendWhenTheStatusIsNotThree(): void
    {
        foreach ([1, 2, 4] as $status) { // re-subscribed / confirmed again since the message was queued
            $w = new SyncWorld($this);
            $w->seed(1, $status);
            $this->consumer($w)->process($this->message(1));
            self::assertSame(0, FakeSubscriber::$mailsSent, 'status ' . $status);
        }
    }

    public function testMissingRowAndBadIdSendNothing(): void
    {
        $w = new SyncWorld($this);
        $this->consumer($w)->process($this->message(99));
        $this->consumer($w)->process($this->message(0));
        self::assertSame(0, FakeSubscriber::$mailsSent);
        self::assertSame([], $w->critical);
    }

    public function testMailErrorIsSwallowedLoggedWithoutMessageAndTranslationResumed(): void
    {
        $this->resumes = 0;
        $w = new SyncWorld($this);
        $w->seed(1, 3);
        FakeSubscriber::$mailFails = new \RuntimeException('cannot mail ada@example.com', 55);
        $this->consumer($w)->process($this->message(1));
        self::assertSame(1, $this->resumes);
        self::assertCount(1, $w->critical);
        self::assertStringContainsString('RuntimeException code 55', $w->critical[0]);
        self::assertStringNotContainsString('ada@example.com', $w->critical[0]);
    }
}
