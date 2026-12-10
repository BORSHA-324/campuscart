<?php

declare(strict_types=1);

/**
 * Google's public signing keys (a JWK set), used to check ID token signatures.
 *
 * The keys are downloaded from Google over HTTPS and cached in
 * storage/google/certs.json for as long as Google's Cache-Control header
 * allows (Google rotates them every few days). Only public keys are stored.
 */
class GoogleCertificates
{
    public const CERTS_URL = 'https://www.googleapis.com/oauth2/v3/certs';
    private const DEFAULT_MAX_AGE = 3600;
    private const LONGEST_MAX_AGE = 86400;
    private const MIN_REFRESH_INTERVAL = 300; // unknown key id: download again at most every 5 minutes

    /** @var Closure(): array{status:int, body:string, maxAge:?int} */
    private Closure $fetch;

    public function __construct(private string $cacheFile, ?Closure $fetch = null)
    {
        $this->fetch = $fetch ?? self::httpFetch(...);
    }

    public static function default(): self
    {
        return new self(APP_ROOT . '/storage/google/certs.json');
    }

    /**
     * The JWK set, e.g. ['keys' => [['kid' => ..., 'n' => ..., 'e' => ..., ...]]].
     * $refresh asks for a fresh download (used when a token names an unknown key).
     */
    public function keys(bool $refresh = false): array
    {
        $cache = $this->readCache();
        $now = time();
        $fresh = $cache !== null && $cache['expires'] > $now;
        $recentlyFetched = $cache !== null && $now - $cache['fetched'] < self::MIN_REFRESH_INTERVAL;

        if ($fresh && (!$refresh || $recentlyFetched)) {
            return ['keys' => $cache['keys']];
        }

        try {
            $downloaded = $this->download();
        } catch (GoogleAuthException $e) {
            // Google's keys change slowly: a recently expired copy is still better than failing.
            if ($cache !== null && $cache['expires'] > $now - self::LONGEST_MAX_AGE) {
                return ['keys' => $cache['keys']];
            }
            throw $e;
        }
        $this->writeCache($downloaded['keys'], $now, $now + $downloaded['maxAge']);
        return ['keys' => $downloaded['keys']];
    }

    /** @return array{keys: array, maxAge: int} */
    private function download(): array
    {
        $response = ($this->fetch)();
        $data = json_decode($response['body'], true);
        if ($response['status'] !== 200 || !is_array($data) || !isset($data['keys']) || !is_array($data['keys']) || $data['keys'] === []) {
            throw new GoogleAuthException(
                'Could not reach Google to check your sign-in. Please try again in a moment.',
                GoogleAuthException::UNAVAILABLE,
                503
            );
        }
        $maxAge = $response['maxAge'] ?? self::DEFAULT_MAX_AGE;
        return ['keys' => array_values($data['keys']), 'maxAge' => max(60, min(self::LONGEST_MAX_AGE, $maxAge))];
    }

    /** @return array{keys: array, fetched: int, expires: int}|null */
    private function readCache(): ?array
    {
        if (!is_file($this->cacheFile)) {
            return null;
        }
        $data = json_decode((string) file_get_contents($this->cacheFile), true);
        if (!is_array($data) || !is_array($data['keys'] ?? null) || !is_int($data['expires'] ?? null)) {
            return null;
        }
        return ['keys' => $data['keys'], 'fetched' => (int) ($data['fetched'] ?? 0), 'expires' => $data['expires']];
    }

    private function writeCache(array $keys, int $fetched, int $expires): void
    {
        $dir = dirname($this->cacheFile);
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        $json = json_encode(['fetched' => $fetched, 'expires' => $expires, 'keys' => $keys], JSON_UNESCAPED_SLASHES);
        // Write to a temporary file first so a parallel request never reads half a file.
        $tmp = $this->cacheFile . '.' . bin2hex(random_bytes(4)) . '.tmp';
        file_put_contents($tmp, $json);
        rename($tmp, $this->cacheFile);
    }

    /** @return array{status:int, body:string, maxAge:?int} */
    private static function httpFetch(): array
    {
        $maxAge = null;
        $ch = curl_init(self::CERTS_URL);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT        => 8,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_PROTOCOLS      => CURLPROTO_HTTPS,
            CURLOPT_HEADERFUNCTION => function ($ch, string $header) use (&$maxAge): int {
                if (preg_match('/^cache-control:.*max-age=(\d+)/i', $header, $m)) {
                    $maxAge = (int) $m[1];
                }
                return strlen($header);
            },
        ]);
        $body = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);

        return ['status' => $body === false ? 0 : $status, 'body' => $body === false ? '' : (string) $body, 'maxAge' => $maxAge];
    }
}
