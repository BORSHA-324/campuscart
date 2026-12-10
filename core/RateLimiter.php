<?php

declare(strict_types=1);

/**
 * Limits how often an action can happen, e.g. 5 failed logins per 15 minutes.
 *
 * Attempts are stored as timestamps in small files under storage/ratelimit
 * (no extra database table). flock() makes simultaneous requests safe.
 */
class RateLimiter
{
    public function __construct(private string $directory)
    {
        if (!is_dir($this->directory)) {
            mkdir($this->directory, 0775, true);
        }
    }

    public static function default(): self
    {
        return new self(APP_ROOT . '/storage/ratelimit');
    }

    /** True if another attempt is allowed right now (does not record anything). */
    public function allows(string $key, int $maxAttempts, int $windowSeconds): bool
    {
        return count($this->recentAttempts($key, $windowSeconds)) < $maxAttempts;
    }

    /** Records one attempt. */
    public function hit(string $key, int $windowSeconds): void
    {
        $this->withFile($key, function (array $times) use ($windowSeconds): array {
            $times = self::keepRecent($times, $windowSeconds);
            $times[] = microtime(true);
            return $times;
        });
    }

    /** Records an attempt and returns false if the limit was already reached. */
    public function attempt(string $key, int $maxAttempts, int $windowSeconds): bool
    {
        $allowed = false;
        $this->withFile($key, function (array $times) use ($maxAttempts, $windowSeconds, &$allowed): array {
            $times = self::keepRecent($times, $windowSeconds);
            if (count($times) < $maxAttempts) {
                $times[] = microtime(true);
                $allowed = true;
            }
            return $times;
        });
        return $allowed;
    }

    /** Seconds until the oldest attempt in the window expires. */
    public function retryAfter(string $key, int $windowSeconds): int
    {
        $times = $this->recentAttempts($key, $windowSeconds);
        if (!$times) {
            return 0;
        }
        return max(1, (int) ceil(min($times) + $windowSeconds - microtime(true)));
    }

    public function clear(string $key): void
    {
        $file = $this->path($key);
        if (is_file($file)) {
            unlink($file);
        }
    }

    private function recentAttempts(string $key, int $windowSeconds): array
    {
        $file = $this->path($key);
        if (!is_file($file)) {
            return [];
        }
        $times = json_decode((string) file_get_contents($file), true);
        return self::keepRecent(is_array($times) ? $times : [], $windowSeconds);
    }

    private function withFile(string $key, callable $update): void
    {
        $handle = fopen($this->path($key), 'c+');
        if ($handle === false) {
            return; // never block users because storage is unavailable
        }
        try {
            flock($handle, LOCK_EX);
            $times = json_decode((string) stream_get_contents($handle), true);
            $times = $update(is_array($times) ? $times : []);
            ftruncate($handle, 0);
            rewind($handle);
            fwrite($handle, json_encode(array_values($times)));
            fflush($handle);
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    private static function keepRecent(array $times, int $windowSeconds): array
    {
        $cutoff = microtime(true) - $windowSeconds;
        return array_values(array_filter($times, fn ($t) => is_numeric($t) && $t > $cutoff));
    }

    /** The key is hashed, so emails or IPs never appear in file names. */
    private function path(string $key): string
    {
        return $this->directory . '/' . hash('sha256', $key) . '.json';
    }
}
