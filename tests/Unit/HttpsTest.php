<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/** Unit tests for HTTPS detection and the trusted-proxy rule. */
final class HttpsTest extends TestCase
{
    public function testPlainHttpIsNotSecure(): void
    {
        $this->assertFalse(Https::isSecure(['REMOTE_ADDR' => '203.0.113.5']));
        $this->assertFalse(Https::isSecure([]));
    }

    public function testServerSetHttpsFlagIsTrusted(): void
    {
        $this->assertTrue(Https::isSecure(['HTTPS' => 'on']));
        $this->assertTrue(Https::isSecure(['HTTPS' => '1']));
        $this->assertTrue(Https::isSecure(['REQUEST_SCHEME' => 'https']));
        $this->assertFalse(Https::isSecure(['HTTPS' => 'off']));
        $this->assertFalse(Https::isSecure(['HTTPS' => 'OFF']));
    }

    public function testForwardedProtoFromUnknownClientIsIgnored(): void
    {
        $server = ['REMOTE_ADDR' => '198.51.100.7', 'HTTP_X_FORWARDED_PROTO' => 'https'];
        $this->assertFalse(Https::isSecure($server), 'no trusted proxies configured');
        $this->assertFalse(Https::isSecure($server, '10.0.0.0/8, 192.0.2.1'), 'client not in the list');
    }

    public function testForwardedProtoFromTrustedProxyIsUsed(): void
    {
        $server = ['REMOTE_ADDR' => '10.1.2.3', 'HTTP_X_FORWARDED_PROTO' => 'https'];
        $this->assertTrue(Https::isSecure($server, '10.0.0.0/8'));
        $this->assertTrue(Https::isSecure(['HTTP_X_FORWARDED_PROTO' => 'HTTPS, http'] + $server, '10.0.0.0/8'));
        $this->assertFalse(Https::isSecure(['HTTP_X_FORWARDED_PROTO' => 'http'] + $server, '10.0.0.0/8'));
        $this->assertFalse(Https::isSecure(['REMOTE_ADDR' => '10.1.2.3'], '10.0.0.0/8'), 'header missing');
    }

    public function testIpRanges(): void
    {
        $this->assertTrue(Https::ipInRange('192.0.2.1', '192.0.2.1'));
        $this->assertFalse(Https::ipInRange('192.0.2.2', '192.0.2.1'));
        $this->assertTrue(Https::ipInRange('203.0.113.200', '203.0.113.0/24'));
        $this->assertFalse(Https::ipInRange('203.0.114.1', '203.0.113.0/24'));
        $this->assertTrue(Https::ipInRange('172.31.255.255', '172.16.0.0/12'));
        $this->assertFalse(Https::ipInRange('172.32.0.1', '172.16.0.0/12'));
        $this->assertTrue(Https::ipInRange('2001:db8::42', '2001:db8::/32'));
        $this->assertFalse(Https::ipInRange('2001:db9::1', '2001:db8::/32'));
        $this->assertFalse(Https::ipInRange('192.0.2.1', '2001:db8::/32'), 'IPv4 never matches an IPv6 range');
        $this->assertFalse(Https::ipInRange('not-an-ip', '0.0.0.0/0'));
        $this->assertFalse(Https::ipInRange('192.0.2.1', '192.0.2.0/33'), 'invalid prefix');
        $this->assertFalse(Https::ipInRange('192.0.2.1', '192.0.2.0/abc'), 'invalid prefix');
        $this->assertTrue(Https::isTrustedProxy('192.0.2.9', ' , 10.0.0.0/8 ,192.0.2.0/28'));
        $this->assertFalse(Https::isTrustedProxy('192.0.2.9', ''));
    }
}
