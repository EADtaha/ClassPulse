<?php

declare(strict_types=1);

namespace App\Service;

use Psr\Cache\CacheItemPoolInterface;

/**
 * Login throttling (CDC §5 F-03): max 5 failed attempts per 15 minutes per email+IP.
 */
class LoginThrottleService
{
    public const MAX_ATTEMPTS = 5;
    public const WINDOW_SECONDS = 900; // 15 minutes

    public function __construct(private readonly CacheItemPoolInterface $cache)
    {
    }

    public function isBlocked(string $email, string $ip): bool
    {
        return $this->getAttempts($email, $ip) >= self::MAX_ATTEMPTS;
    }

    public function recordFailure(string $email, string $ip): int
    {
        $key = $this->key($email, $ip);
        $item = $this->cache->getItem($key);
        $count = $item->isHit() ? (int) $item->get() + 1 : 1;
        $item->set($count);
        $item->expiresAfter(self::WINDOW_SECONDS);
        $this->cache->save($item);

        return $count;
    }

    public function reset(string $email, string $ip): void
    {
        $this->cache->deleteItem($this->key($email, $ip));
    }

    public function getAttempts(string $email, string $ip): int
    {
        $item = $this->cache->getItem($this->key($email, $ip));

        return $item->isHit() ? (int) $item->get() : 0;
    }

    private function key(string $email, string $ip): string
    {
        return 'login_throttle_' . hash('sha256', mb_strtolower(trim($email)) . '|' . $ip);
    }
}
