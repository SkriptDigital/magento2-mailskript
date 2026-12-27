<?php
declare(strict_types=1);

namespace SkriptDigital\MailSkript\Test\Unit\Fake;

/**
 * Subscriber collection over FakeSubscriber::$table. Evaluates addFieldToFilter() the way the core collection builds SQL:
 * filters are ANDed, an array of fields is an OR group. Every getAllIds() is one "query".
 */
class FakeSubscriberCollection
{
    /** @var array<int, array{0: string|string[], 1: array}> */
    public array $filters = [];
    public static int $queries = 0;
    /** @var array[] filters of every query */
    public static array $history = [];

    public function addFieldToFilter($field, $condition = null)
    {
        $this->filters[] = [$field, $condition];

        return $this;
    }

    public function getAllIds(): array
    {
        static::$queries++;
        static::$history[] = $this->filters;
        $ids = [];
        foreach (FakeSubscriber::$table as $id => $row) {
            foreach ($this->filters as [$field, $condition]) {
                $or = is_array($field)
                    ? array_map(fn ($f, $c) => $this->match($row[$f] ?? null, $c), $field, $condition)
                    : [$this->match($row[$field] ?? null, $condition)];
                if (!in_array(true, $or, true)) {
                    continue 2;
                }
            }
            $ids[] = $id;
        }

        return $ids;
    }

    private function match($value, array $condition): bool
    {
        if (isset($condition['eq'])) {
            return $value !== null && mb_strtolower((string) $value) === mb_strtolower((string) $condition['eq']);
        }
        if (isset($condition['in'])) {
            return $value !== null && in_array((int) $value, array_map('intval', $condition['in']), true);
        }

        return false;
    }
}
