<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/** Unit tests for CSRF tokens, rate limiting and CSV injection protection. */
final class SecurityHelpersTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $_SESSION = [];
        $this->dir = sys_get_temp_dir() . '/cc-rate-' . bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir . '/*') ?: [] as $file) {
            unlink($file);
        }
        @rmdir($this->dir);
        $_SESSION = [];
    }

    public function testCsrfTokenIsStableRandomAndChecked(): void
    {
        $token = Csrf::token();
        $this->assertSame(64, strlen($token));
        $this->assertSame($token, Csrf::token(), 'Same token for the whole session');
        $this->assertTrue(Csrf::isValid($token));
        $this->assertFalse(Csrf::isValid('wrong'));
        $this->assertFalse(Csrf::isValid(null));
        $this->assertFalse(Csrf::isValid(''));
    }

    public function testCsrfTokenChangesAfterRegenerate(): void
    {
        $old = Csrf::token();
        Csrf::regenerate();
        $this->assertFalse(Csrf::isValid($old));
    }

    public function testNoTokenInSessionNeverValidates(): void
    {
        $this->assertFalse(Csrf::isValid(''));
    }

    public function testCsrfFieldIsEscapedHiddenInput(): void
    {
        $this->assertStringStartsWith('<input type="hidden" name="csrf_token" value="', Csrf::field());
    }

    public function testRateLimiterAllowsUpToTheLimitThenBlocks(): void
    {
        $limiter = new RateLimiter($this->dir);
        for ($i = 0; $i < 3; $i++) {
            $this->assertTrue($limiter->attempt('login:test', 3, 60));
        }
        $this->assertFalse($limiter->attempt('login:test', 3, 60));
        $this->assertFalse($limiter->allows('login:test', 3, 60));
        $this->assertGreaterThan(0, $limiter->retryAfter('login:test', 60));
        $this->assertTrue($limiter->allows('login:other', 3, 60), 'Keys are independent');
    }

    public function testRateLimiterForgetsOldAttemptsAndCanBeCleared(): void
    {
        $limiter = new RateLimiter($this->dir);
        $limiter->hit('k', 60);
        $this->assertFalse($limiter->allows('k', 1, 60));
        usleep(1_100_000);
        $this->assertTrue($limiter->allows('k', 1, 1), 'An attempt older than the window no longer counts');
        $limiter->clear('k');
        $this->assertTrue($limiter->allows('k', 1, 60));
    }

    public function testRateLimiterFileNamesDoNotContainTheKey(): void
    {
        $limiter = new RateLimiter($this->dir);
        $limiter->hit('login:student@uni.edu|127.0.0.1', 60);
        $files = array_map('basename', glob($this->dir . '/*'));
        $this->assertCount(1, $files);
        $this->assertStringNotContainsString('student', $files[0]);
    }

    public function testCsvCellsThatLookLikeFormulasAreNeutralised(): void
    {
        $this->assertSame("'=HYPERLINK(\"http://x\")", Exporter::csvCell('=HYPERLINK("http://x")'));
        $this->assertSame("'+cmd", Exporter::csvCell('+cmd'));
        $this->assertSame("'@SUM(A1)", Exporter::csvCell('@SUM(A1)'));
        $this->assertSame('-5', Exporter::csvCell('-5'), 'Negative numbers stay numbers');
        $this->assertSame('Casio calculator', Exporter::csvCell('Casio calculator'));
        $this->assertSame('1200.00', Exporter::csvCell('1200.00'));
    }
}
