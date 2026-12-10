<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/** Downloading and caching Google's public keys, with a fake download (no internet). */
final class GoogleCertificatesTest extends TestCase
{
    private string $file;
    private int $downloads = 0;
    private array $response;

    protected function setUp(): void
    {
        $this->file = sys_get_temp_dir() . '/cc-google-certs-' . bin2hex(random_bytes(4)) . '/certs.json';
        $this->response = ['status' => 200, 'body' => (string) json_encode(FakeGoogle::jwks()), 'maxAge' => 21600];
    }

    protected function tearDown(): void
    {
        @unlink($this->file);
        @rmdir(dirname($this->file));
    }

    private function certificates(): GoogleCertificates
    {
        return new GoogleCertificates($this->file, function (): array {
            $this->downloads++;
            return $this->response;
        });
    }

    public function testKeysAreDownloadedOnceAndCached(): void
    {
        $this->assertSame(FakeGoogle::KID, $this->certificates()->keys()['keys'][0]['kid']);
        $this->certificates()->keys();
        $this->certificates()->keys();

        $this->assertSame(1, $this->downloads);
        $cache = json_decode((string) file_get_contents($this->file), true);
        $this->assertEqualsWithDelta(time() + 21600, $cache['expires'], 5, 'Google\'s Cache-Control max-age is used');
        $this->assertArrayNotHasKey('d', $cache['keys'][0], 'only public key parts are stored');
    }

    public function testRefreshRightAfterADownloadDoesNotDownloadAgain(): void
    {
        $this->certificates()->keys();
        $this->certificates()->keys(true); // unknown key id, but we just downloaded: no hammering Google
        $this->assertSame(1, $this->downloads);
    }

    public function testExpiredCacheIsDownloadedAgain(): void
    {
        $this->response['maxAge'] = 1; // raised to the 60-second minimum
        $this->certificates()->keys();
        $cache = json_decode((string) file_get_contents($this->file), true);
        $cache['expires'] = time() - 1;
        file_put_contents($this->file, json_encode($cache));

        $this->certificates()->keys();
        $this->assertSame(2, $this->downloads);
    }

    public function testFailedDownloadWithoutCacheIsAClearError(): void
    {
        $this->response = ['status' => 0, 'body' => '', 'maxAge' => null];
        try {
            $this->certificates()->keys();
            $this->fail('Expected an error.');
        } catch (GoogleAuthException $e) {
            $this->assertSame(GoogleAuthException::UNAVAILABLE, $e->reason);
            $this->assertSame(503, $e->status);
        }
    }

    public function testFailedDownloadFallsBackToARecentlyExpiredCache(): void
    {
        $this->certificates()->keys();
        $cache = json_decode((string) file_get_contents($this->file), true);
        $cache['expires'] = time() - 60;
        $cache['fetched'] = time() - 4000;
        file_put_contents($this->file, json_encode($cache));

        $this->response = ['status' => 500, 'body' => 'error', 'maxAge' => null];
        $this->assertSame(FakeGoogle::KID, $this->certificates()->keys()['keys'][0]['kid']);
    }

    public function testInvalidResponseIsNotCached(): void
    {
        $this->response = ['status' => 200, 'body' => '{"keys": []}', 'maxAge' => 3600];
        try {
            $this->certificates()->keys();
            $this->fail('Expected an error.');
        } catch (GoogleAuthException $e) {
            $this->assertSame(GoogleAuthException::UNAVAILABLE, $e->reason);
        }
        $this->assertFileDoesNotExist($this->file);
    }
}
