<?php
declare(strict_types=1);

namespace SkriptDigital\MailSkript\Test\Unit\Fake;

use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Validator\EmailAddress;
use Magento\Newsletter\Model\ResourceModel\Subscriber\CollectionFactory;
use Magento\Newsletter\Model\SubscriberFactory;
use SkriptDigital\MailSkript\Model\Newsletter\UnsubscribeWriter;
use SkriptDigital\MailSkript\Model\Queue\UnsubscribeMailPublisher;
use SkriptDigital\MailSkript\Model\Sync\Clock;
use SkriptDigital\MailSkript\Model\Sync\ItemValidator;
use SkriptDigital\MailSkript\Model\Sync\NewsletterSyncService;
use SkriptDigital\MailSkript\Model\Sync\StaleGuard;
use SkriptDigital\MailSkript\Model\Sync\SubscriberLookup;
use SkriptDigital\MailSkript\Model\Sync\SyncItem;
use SkriptDigital\MailSkript\Model\Sync\WebsiteStores;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The real sync service, validator, stale guard, lookup and writer around a fake subscriber table, a fake collection,
 * a fake customer list, a fake publisher and a fake lock manager.
 * Websites: 1 = stores 1, 2; 2 = store 3. Fixed "now": 2026-12-27 10:00:00 UTC.
 */
class SyncWorld
{
    public const EVENT = '2f1c0c8e-4b7a-4d55-9a0e-6f3c2d1b9a10';

    /** @var array<int, array{0: int, 1: string, 2: int}> every write(): [subscriber id, reason, status at that moment] */
    public array $writes = [];
    public array $config;
    /** @var array<string, array{id: int, website: int}> */
    public array $customers = [];
    /** @var array<int, int[]> website id => store ids */
    public array $websites = [1 => [1, 2], 2 => [3]];
    public array $info = [];
    public array $warnings = [];
    public array $critical = [];
    /** @var array<int, array> [flag path, scope, scope code] of every isSetFlag() call */
    public array $flagCalls = [];
    public int $customerLookups = 0;
    public int $websiteLookups = 0;
    /** @var array<int, array{0: int, 1: int}> queued unsubscribe mails: [subscriber id, store id] */
    public array $published = [];
    public ?\Throwable $publishFails = null;
    public FakeLockManager $locks;
    public string $now = '2026-12-27T10:00:00Z';

    public function __construct(private readonly TestCase $test, array $config = [])
    {
        $this->config = $config + [
            'skriptdigital_mailskript/newsletter/sync_enabled' => '1',
        ];
        $this->locks = new FakeLockManager();
        FakeSubscriber::$table = [];
        FakeSubscriber::$mailsSent = 0;
        FakeSubscriber::$mailFails = null;
        FakeSubscriber::$onMail = null;
        FakeSubscriber::$gmtNow = null;
        FakeSubscriber::$saveFailsFor = [];
        FakeSubscriber::$saved = [];
        FakeSubscriber::$storeWebsite = [1 => 1, 2 => 1, 3 => 2];
        FakeSubscriberCollection::$queries = 0;
        FakeSubscriberCollection::$history = [];
        FakeSubscriber::$onSave = null;
    }

    public function seed(int $id, int $status, array $extra = []): void
    {
        FakeSubscriber::seed($extra + [
            'subscriber_id' => $id, 'store_id' => 1, 'customer_id' => 0, 'subscriber_email' => 'ada@example.com',
            'subscriber_status' => $status, 'subscriber_confirm_code' => str_repeat('a', 32), 'change_status_at' => null,
        ]);
    }

    public function row(int $id): array
    {
        return FakeSubscriber::$table[$id];
    }

    public function status(int $id): int
    {
        return (int) FakeSubscriber::$table[$id]['subscriber_status'];
    }

    public function item(array $override = []): SyncItem
    {
        $d = $override + [
            'event_id' => self::EVENT, 'email' => 'ada@example.com', 'website_id' => 1, 'action' => 'unsubscribe',
            'reason' => 'unsubscribe', 'occurred_at' => '2026-12-27T09:14:03Z', 'channel' => 'email',
        ];

        return new SyncItem($d);
    }

    /** @return string[] result strings, same order */
    public function run(array $items): array
    {
        return array_map(static fn ($r) => $r->getResult(), $this->service()->sync($items));
    }

    public function allLogs(): string
    {
        return implode("\n", array_merge($this->info, $this->warnings, $this->critical));
    }

    public function scopeConfig(): ScopeConfigInterface
    {
        $c = $this->mock(ScopeConfigInterface::class);
        $c->method('getValue')->willReturn('0');
        $c->method('isSetFlag')->willReturnCallback(function ($path, $scope = 'default', $code = null) {
            $this->flagCalls[] = [$path, $scope, $code];

            return (int) ($this->config[$path] ?? 0) === 1;
        });

        return $c;
    }

    public function logger(): LoggerInterface
    {
        $l = $this->mock(LoggerInterface::class);
        $l->method('info')->willReturnCallback(function ($m, $c = []) {
            $this->info[] = (string) $m;
        });
        $l->method('warning')->willReturnCallback(function ($m, $c = []) {
            $this->warnings[] = (string) $m;
        });
        $l->method('critical')->willReturnCallback(function ($m, $c = []) {
            $this->critical[] = (string) $m;
        });

        return $l;
    }

    public function collectionFactory(): CollectionFactory
    {
        return new class extends CollectionFactory {
            public function __construct()
            {
            }

            public function create(array $data = [])
            {
                return new FakeSubscriberCollection();
            }
        };
    }

    public function websiteStores(): WebsiteStores
    {
        return new class ($this) extends WebsiteStores {
            public function __construct(private readonly SyncWorld $world)
            {
            }

            public function getStoreIds(int $websiteId): ?array
            {
                $this->world->websiteLookups++;

                return $this->world->websites[$websiteId] ?? null;
            }
        };
    }

    public function publisher(): UnsubscribeMailPublisher
    {
        return new class ($this) extends UnsubscribeMailPublisher {
            public function __construct(private readonly SyncWorld $world)
            {
            }

            public function publish(int $subscriberId, int $storeId): void
            {
                if ($this->world->publishFails !== null) {
                    throw $this->world->publishFails;
                }
                $this->world->published[] = [$subscriberId, $storeId];
            }
        };
    }

    public function writer(): UnsubscribeWriter
    {
        return new class ($this) extends UnsubscribeWriter {
            public function __construct(private readonly SyncWorld $world)
            {
            }

            public function write(\Magento\Newsletter\Model\Subscriber $subscriber, string $reason): void
            {
                $this->world->writes[] = [(int) $subscriber->getId(), $reason, (int) $subscriber->getData('subscriber_status')];
                parent::write($subscriber, $reason);
            }
        };
    }

    public function clock(): Clock
    {
        return new class ($this) extends Clock {
            public function __construct(private readonly SyncWorld $world)
            {
            }

            public function now(): \DateTimeImmutable
            {
                return new \DateTimeImmutable($this->world->now, new \DateTimeZone('UTC'));
            }
        };
    }

    public function service(): NewsletterSyncService
    {
        $factory = $this->mock(SubscriberFactory::class);
        $factory->method('create')->willReturnCallback(static fn () => new FakeSubscriber());
        $customers = $this->mock(CustomerRepositoryInterface::class);
        $customers->method('get')->willReturnCallback(function ($email, $websiteId = null) {
            $this->customerLookups++;
            $c = $this->customers[mb_strtolower((string) $email)] ?? null;
            if ($c === null || $c['website'] !== $websiteId) {
                throw new NoSuchEntityException(__('no customer'));
            }
            $customer = $this->mock(\Magento\Customer\Api\Data\CustomerInterface::class);
            $customer->method('getId')->willReturn($c['id']);

            return $customer;
        });

        return new NewsletterSyncService(
            $this->scopeConfig(),
            $this->websiteStores(),
            $customers,
            $factory,
            new SubscriberLookup($this->collectionFactory()),
            new ItemValidator(new EmailAddress()),
            new StaleGuard(),
            $this->writer(),
            $this->clock(),
            $this->publisher(),
            $this->locks,
            $this->logger()
        );
    }

    private function mock(string $class)
    {
        $m = new \ReflectionMethod($this->test, 'createMock');

        return $m->invoke($this->test, $class);
    }
}
