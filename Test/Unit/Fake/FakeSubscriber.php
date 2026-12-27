<?php
declare(strict_types=1);

namespace SkriptDigital\MailSkript\Test\Unit\Fake;

use Magento\Newsletter\Model\Subscriber;

/**
 * newsletter_subscriber row in memory. Behaves like the core model where it matters: load() fills data and original
 * data, save() writes the table (and stamps change_status_at when $gmtNow is set), unsubscribe() / confirm() mirror core.
 */
class FakeSubscriber extends Subscriber
{
    /** @var array<int, array> fake table */
    public static array $table = [];
    /** @var ?\Closure called with the subscriber inside save() (observers of the core events would run here) */
    public static ?\Closure $onSave = null;
    public static int $mailsSent = 0;
    public static ?\Throwable $mailFails = null;
    /** @var ?\Closure called with the subscriber when a mail is sent (before a failure is thrown) */
    public static ?\Closure $onMail = null;
    /** @var array<int, int> store id => website id (loadBy* work per website like core) */
    public static array $storeWebsite = [1 => 1, 2 => 1, 3 => 2];

    /** @var ?string when set, save() stamps change_status_at with it on a status change (core: Subscriber::beforeSave, gmtDate) */
    public static ?string $gmtNow = null;
    /** @var int[] subscriber ids whose save() throws (DB error) */
    public static array $saveFailsFor = [];
    /** @var string[] order of ids that were saved */
    public static array $saved = [];

    private array $fakeOrig = [];

    public function __construct(array $data = [], ?array $orig = null)
    {
        $this->setData($data);
        $this->fakeOrig = $orig ?? [];
    }

    public static function seed(array $row): void
    {
        static::$table[(int) $row['subscriber_id']] = $row;
    }

    public function loadBySubscriberEmail(string $email, int $websiteId): Subscriber
    {
        foreach (static::$table as $row) {
            if (mb_strtolower((string) ($row['subscriber_email'] ?? '')) === $email
                && (static::$storeWebsite[(int) ($row['store_id'] ?? 0)] ?? 0) === $websiteId) {
                $this->setData($row);
                $this->fakeOrig = $row;

                return $this;
            }
        }

        return $this;
    }

    public function loadByCustomer(int $customerId, int $websiteId): Subscriber
    {
        foreach (static::$table as $row) {
            if ((int) ($row['customer_id'] ?? 0) === $customerId
                && (static::$storeWebsite[(int) ($row['store_id'] ?? 0)] ?? 0) === $websiteId) {
                $this->setData($row);
                $this->fakeOrig = $row;

                return $this;
            }
        }

        return $this;
    }

    public function randomSequence($length = 32)
    {
        return substr(bin2hex(random_bytes((int) ceil($length / 2))), 0, $length);
    }

    public function sendUnsubscriptionEmail()
    {
        $this->mail();

        return $this;
    }

    public function sendConfirmationRequestEmail()
    {
        $this->mail();

        return $this;
    }

    public function getOrigData($key = null)
    {
        return $key === null ? $this->fakeOrig : ($this->fakeOrig[$key] ?? null);
    }

    public function load($modelId, $field = null)
    {
        if (isset(static::$table[(int) $modelId])) {
            $this->setData(static::$table[(int) $modelId]);
            $this->fakeOrig = static::$table[(int) $modelId];
        }

        return $this;
    }

    public function save()
    {
        if (in_array((int) $this->getData('subscriber_id'), static::$saveFailsFor, true)) {
            throw new \RuntimeException('SQLSTATE: deadlock for ' . $this->getData('subscriber_email'), 1213);
        }
        if (static::$gmtNow !== null && (int) $this->getData('subscriber_status') !== (int) ($this->fakeOrig['subscriber_status'] ?? -1)) {
            $this->setData('change_status_at', static::$gmtNow);
        }
        static::$saved[] = (int) $this->getData('subscriber_id');
        if (static::$onSave !== null) {
            (static::$onSave)($this);
        }
        if (!$this->getData('subscriber_id')) {
            $this->setData('subscriber_id', ($static = static::$table) === [] ? 1 : max(array_keys($static)) + 1);
        }
        static::$table[(int) $this->getData('subscriber_id')] = $this->getData();

        return $this;
    }

    public function delete()
    {
        unset(static::$table[(int) $this->getData('subscriber_id')]);

        return $this;
    }

    public function unsubscribe()
    {
        if ((int) $this->getData('subscriber_status') !== self::STATUS_UNSUBSCRIBED) {
            $this->setData('subscriber_status', self::STATUS_UNSUBSCRIBED);
            $this->save();
            $this->mail();
        }

        return $this;
    }

    public function confirm($code)
    {
        if ($this->getData('subscriber_confirm_code') == $code) {
            $this->setData('subscriber_status', self::STATUS_SUBSCRIBED);
            $this->save();
            $this->mail();

            return true;
        }

        return false;
    }

    private function mail(): void
    {
        static::$mailsSent++;
        if (static::$onMail !== null) {
            (static::$onMail)($this);
        }
        if (static::$mailFails !== null) {
            throw static::$mailFails;
        }
    }
}
