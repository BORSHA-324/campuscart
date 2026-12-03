<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * Tests the Gemini client without the internet: a fake "transport" returns
 * prepared HTTP responses, so success and every failure case can be checked.
 */
final class AIServiceTest extends TestCase
{
    private const SCHEMA = ['type' => 'object', 'properties' => ['description' => ['type' => 'string']]];

    /** Builds a successful Gemini response body containing $json as the answer text. */
    private static function geminiBody(string $text, string $finish = 'STOP', array $extraParts = []): string
    {
        return json_encode(['candidates' => [[
            'content' => ['parts' => array_merge($extraParts, [['text' => $text]])],
            'finishReason' => $finish,
        ]]]);
    }

    private function service(int $status, string $body, ?array &$captured = null): AIService
    {
        return new AIService('test-key-123', 'gemini-3.5-flash-lite', 10, function ($url, $headers, $payload) use ($status, $body, &$captured) {
            $captured = ['url' => $url, 'headers' => $headers, 'payload' => json_decode($payload, true)];
            return ['status' => $status, 'body' => $body];
        });
    }

    public function testSuccessfulRequestReturnsDecodedJson(): void
    {
        $captured = null;
        $result = $this->service(200, self::geminiBody('{"description":"Clean copy, no notes."}'), $captured)
            ->generateJson('system', 'prompt', self::SCHEMA);

        $this->assertSame(['description' => 'Clean copy, no notes.'], $result);
        $this->assertSame('https://generativelanguage.googleapis.com/v1beta/models/gemini-3.5-flash-lite:generateContent', $captured['url']);
        $this->assertContains('x-goog-api-key: test-key-123', $captured['headers'], 'Key is sent in a header, not the URL');
        $this->assertStringNotContainsString('test-key-123', $captured['url']);
        $this->assertSame('application/json', $captured['payload']['generationConfig']['responseMimeType']);
        $this->assertSame(self::SCHEMA, $captured['payload']['generationConfig']['responseJsonSchema']);
        $this->assertArrayNotHasKey('temperature', $captured['payload']['generationConfig']);
    }

    public function testThoughtPartsAreIgnoredAndCodeFencesRemoved(): void
    {
        $body = self::geminiBody("```json\n{\"description\":\"ok text\"}\n```", 'STOP', [['text' => 'internal reasoning', 'thought' => true]]);
        $this->assertSame(['description' => 'ok text'], $this->service(200, $body)->generateJson('s', 'p', self::SCHEMA));
    }

    public function testMissingOrPlaceholderKeyMeansNotConfigured(): void
    {
        $this->assertFalse((new AIService('', 'gemini-3.5-flash-lite'))->isConfigured());
        $this->assertFalse((new AIService('your-gemini-api-key-here', 'gemini-3.5-flash-lite'))->isConfigured());
        $this->assertFalse((new AIService('key', '../evil'))->isConfigured());
        $this->assertTrue((new AIService('key', 'gemini-3.5-flash-lite'))->isConfigured());

        $called = false;
        $service = new AIService('', 'gemini-3.5-flash-lite', 10, function () use (&$called) {
            $called = true;
            return ['status' => 200, 'body' => ''];
        });
        try {
            $service->generateJson('s', 'p', self::SCHEMA);
            $this->fail('Expected AIException');
        } catch (AIException $e) {
            $this->assertSame(AIException::NOT_CONFIGURED, $e->reason);
        }
        $this->assertFalse($called, 'No request is sent without a key');
    }

    /** @return array<string, array{int, string, string}> */
    public static function failures(): array
    {
        return [
            'rate limited (429)'        => [429, '{"error":{"status":"RESOURCE_EXHAUSTED"}}', AIException::RATE_LIMITED],
            'key rejected (403)'        => [403, '{}', AIException::NOT_CONFIGURED],
            'invalid key (400)'         => [400, self::invalidKeyBody(), AIException::NOT_CONFIGURED],
            'other bad request (400)'   => [400, '{"error":{"status":"INVALID_ARGUMENT","message":"bad schema"}}', AIException::UNAVAILABLE],
            'unknown model (404)'       => [404, '{"error":{"status":"NOT_FOUND","message":"model not found"}}', AIException::UNAVAILABLE],
            'server error (500)'        => [500, 'oops', AIException::UNAVAILABLE],
            'service unavailable (503)' => [503, '', AIException::UNAVAILABLE],
            'not JSON at all'           => [200, '<html>proxy error</html>', AIException::INVALID_RESPONSE],
            'answer is not JSON'        => [200, self::geminiBody('Sure! Here is your text.'), AIException::INVALID_RESPONSE],
            'empty answer'              => [200, json_encode(['candidates' => [['content' => ['parts' => []]]]]), AIException::INVALID_RESPONSE],
            'cut off (MAX_TOKENS)'      => [200, self::geminiBody('{"description":"abc', 'MAX_TOKENS'), AIException::INVALID_RESPONSE],
            'blocked prompt'            => [200, json_encode(['promptFeedback' => ['blockReason' => 'SAFETY']]), AIException::BLOCKED],
            'blocked answer'            => [200, self::geminiBody('{}', 'SAFETY'), AIException::BLOCKED],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('failures')]
    public function testFailuresBecomeFriendlyAIExceptions(int $status, string $body, string $reason): void
    {
        try {
            $this->service($status, $body)->generateJson('s', 'p', self::SCHEMA);
            $this->fail('Expected AIException');
        } catch (AIException $e) {
            $this->assertSame($reason, $e->reason);
            $this->assertStringNotContainsString('test-key-123', $e->getMessage());
        }
    }

    /** The real shape of Gemini's answer to an invalid key (checked 2026-12-02). */
    private static function invalidKeyBody(): string
    {
        return json_encode(['error' => [
            'code' => 400,
            'message' => 'API key not valid. Please pass a valid API key.',
            'status' => 'INVALID_ARGUMENT',
            'details' => [['@type' => 'type.googleapis.com/google.rpc.ErrorInfo', 'reason' => 'API_KEY_INVALID']],
        ]]);
    }

    public function testErrorLogIsOneLineAndNeverContainsTheKey(): void
    {
        $logFile = tempnam(sys_get_temp_dir(), 'cc-log');
        $previous = ini_set('error_log', $logFile);
        try {
            // A misbehaving proxy that echoes the key back must not leak it into the log.
            $echo = json_encode(['error' => ['status' => 'INTERNAL', 'message' => "bad key test-key-123\nsecond line"]]);
            foreach ([[400, self::invalidKeyBody()], [500, $echo], [404, '{"error":{"status":"NOT_FOUND"}}']] as [$status, $body]) {
                try {
                    $this->service($status, $body)->generateJson('s', 'p', self::SCHEMA);
                } catch (AIException) {
                    // expected
                }
            }
            $log = (string) file_get_contents($logFile);
        } finally {
            ini_set('error_log', (string) $previous);
            @unlink($logFile);
        }

        $this->assertStringNotContainsString('test-key-123', $log);
        $this->assertStringContainsString('[REDACTED]', $log);
        $this->assertStringContainsString('API_KEY_INVALID). Check GEMINI_API_KEY', $log);
        $this->assertStringContainsString('Check GEMINI_MODEL', $log);
        $this->assertSame(3, substr_count(trim($log), "\n") + 1, 'One line per failure');
    }

    public function testTimeoutFromTransportIsPassedOn(): void
    {
        $service = new AIService('k', 'gemini-3.5-flash-lite', 10, function () {
            throw new AIException('The AI service took too long to answer.', AIException::TIMEOUT);
        });
        $this->expectExceptionObject(new AIException('The AI service took too long to answer.', AIException::TIMEOUT));
        $service->generateJson('s', 'p', self::SCHEMA);
    }
}
