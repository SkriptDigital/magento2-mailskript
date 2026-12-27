<?php
declare(strict_types=1);

namespace SkriptDigital\MailSkript\Test\Unit\Fake;

use Magento\Framework\Lock\LockManagerInterface;

class FakeLockManager implements LockManagerInterface
{
    /** @var array<string, true> */
    public array $held = [];
    /** @var string[] every name ever asked for */
    public array $asked = [];
    public bool $refuseAll = false;

    public function isLocked(string $name): bool
    {
        return isset($this->held[$name]);
    }

    public function lock(string $name, int $timeout = -1): bool
    {
        $this->asked[] = $name;
        if ($this->refuseAll || isset($this->held[$name])) {
            return false;
        }
        $this->held[$name] = true;

        return true;
    }

    public function unlock(string $name): bool
    {
        unset($this->held[$name]);

        return true;
    }
}
