<?php

declare(strict_types=1);

/**
 * Was this request made over HTTPS?
 *
 * On shared hosting (LiteSpeed or Apache) the web server itself handles the
 * TLS connection and sets $_SERVER['HTTPS'] = 'on'. That value comes from the
 * server, not from the browser, so it is trusted.
 *
 * The X-Forwarded-Proto header is different: any client can send it. It is
 * only believed when the request comes directly from a proxy listed in
 * TRUSTED_PROXIES (.env), e.g. a load balancer or CDN that ends the HTTPS
 * connection and talks plain HTTP to this server. Empty = never trusted.
 */
final class Https
{
    /** HTTPS check for the current request (uses $_SERVER and TRUSTED_PROXIES). */
    public static function isCurrentRequest(): bool
    {
        return self::isSecure($_SERVER, Env::get('TRUSTED_PROXIES'));
    }

    /**
     * @param array  $server         $_SERVER (or test data)
     * @param string $trustedProxies comma-separated IP addresses or CIDR ranges, e.g. "10.0.0.0/8, 2001:db8::/32"
     */
    public static function isSecure(array $server, string $trustedProxies = ''): bool
    {
        $https = strtolower((string) ($server['HTTPS'] ?? ''));
        if ($https !== '' && $https !== 'off') {
            return true;
        }
        if (strtolower((string) ($server['REQUEST_SCHEME'] ?? '')) === 'https') {
            return true; // set by Apache from its own configuration
        }

        $remote = (string) ($server['REMOTE_ADDR'] ?? '');
        if ($remote === '' || !self::isTrustedProxy($remote, $trustedProxies)) {
            return false;
        }
        // "https, http": the first value is what the first proxy saw from the browser.
        $proto = strtolower(trim(explode(',', (string) ($server['HTTP_X_FORWARDED_PROTO'] ?? ''))[0]));
        return $proto === 'https';
    }

    public static function isTrustedProxy(string $ip, string $trustedProxies): bool
    {
        foreach (explode(',', $trustedProxies) as $range) {
            $range = trim($range);
            if ($range !== '' && self::ipInRange($ip, $range)) {
                return true;
            }
        }
        return false;
    }

    /** IPv4 or IPv6 address inside a single address or a CIDR range ("203.0.113.0/24"). */
    public static function ipInRange(string $ip, string $range): bool
    {
        [$subnet, $bits] = array_pad(explode('/', $range, 2), 2, null);
        $ipBytes = @inet_pton($ip);
        $subnetBytes = @inet_pton((string) $subnet);
        if ($ipBytes === false || $subnetBytes === false || strlen($ipBytes) !== strlen($subnetBytes)) {
            return false;
        }

        $maxBits = strlen($ipBytes) * 8;
        if ($bits === null) {
            $bits = $maxBits;
        } elseif (!ctype_digit($bits) || (int) $bits > $maxBits) {
            return false;
        }
        $bits = (int) $bits;

        $fullBytes = intdiv($bits, 8);
        if (substr($ipBytes, 0, $fullBytes) !== substr($subnetBytes, 0, $fullBytes)) {
            return false;
        }
        $rest = $bits % 8;
        if ($rest === 0) {
            return true;
        }
        $mask = (0xFF << (8 - $rest)) & 0xFF;
        return (ord($ipBytes[$fullBytes]) & $mask) === (ord($subnetBytes[$fullBytes]) & $mask);
    }
}
