<?php

declare(strict_types=1);

/**
 * Talks to the Google Gemini API (generateContent) from the server.
 *
 * Checked against the official docs on 2026-11-29:
 *   POST https://generativelanguage.googleapis.com/v1beta/models/{model}:generateContent
 *   Header  x-goog-api-key: <key>
 *   JSON output: generationConfig.responseMimeType = "application/json"
 *                generationConfig.responseJsonSchema = <JSON Schema>
 *   Answer text: candidates[0].content.parts[].text (parts marked "thought" are skipped)
 *
 * The API key never leaves the server. Only listing text is sent: never
 * passwords, emails or other personal data.
 */
class AIService
{
    private const ENDPOINT = 'https://generativelanguage.googleapis.com/v1beta/models/%s:generateContent';
    private const PLACEHOLDER_KEY = 'your-gemini-api-key-here';

    /** @var callable(string, array, string, int): array{status:int, body:string} */
    private $transport;

    /**
     * $transport sends the HTTP request. It defaults to cURL; tests pass a
     * fake one so no real API call (and no key) is needed.
     */
    public function __construct(
        private string $apiKey,
        private string $model,
        private int $timeoutSeconds = 20,
        ?callable $transport = null
    ) {
        $this->transport = $transport ?? [$this, 'curlTransport'];
    }

    public static function fromEnv(): self
    {
        return new self(
            Env::get('GEMINI_API_KEY'),
            Env::get('GEMINI_MODEL', 'gemini-3.5-flash-lite'),
            max(5, Env::getInt('GEMINI_TIMEOUT_SECONDS', 20))
        );
    }

    public function isConfigured(): bool
    {
        $key = trim($this->apiKey);
        return $key !== '' && $key !== self::PLACEHOLDER_KEY && preg_match('/^[A-Za-z0-9._-]+$/', $this->model) === 1;
    }

    /**
     * Sends a prompt and returns the model's JSON answer as an array.
     * @throws AIException
     */
    public function generateJson(string $systemInstruction, string $prompt, array $schema, int $maxOutputTokens = 1024): array
    {
        if (!$this->isConfigured()) {
            throw new AIException('AI features are not configured on this server.', AIException::NOT_CONFIGURED);
        }

        $body = json_encode([
            'systemInstruction' => ['parts' => [['text' => $systemInstruction]]],
            'contents'          => [['role' => 'user', 'parts' => [['text' => $prompt]]]],
            'generationConfig'  => [
                'responseMimeType'   => 'application/json',
                'responseJsonSchema' => $schema,
                'maxOutputTokens'    => $maxOutputTokens,
            ],
        ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        $url = sprintf(self::ENDPOINT, rawurlencode($this->model));
        $headers = ['Content-Type: application/json', 'x-goog-api-key: ' . $this->apiKey];

        $response = ($this->transport)($url, $headers, $body, $this->timeoutSeconds);

        return self::parseResponse((int) $response['status'], (string) $response['body'], $this->apiKey);
    }

    /**
     * Turns an HTTP response from Gemini into the decoded JSON answer.
     * Public and static so it can be unit-tested with sample responses.
     * $secret (the API key) is removed from anything written to the log.
     * @throws AIException
     */
    public static function parseResponse(int $status, string $body, string $secret = ''): array
    {
        if ($status < 200 || $status >= 300) {
            $error = self::describeError($body);
            $keyRejected = $status === 401 || $status === 403
                || ($status === 400 && str_contains($error['reasons'], 'API_KEY'));

            if ($status === 429) {
                self::log("Gemini rate limit or quota reached (HTTP 429 {$error['text']}).", $secret);
                throw new AIException('The AI service is busy right now. Please try again in a minute.', AIException::RATE_LIMITED);
            }
            if ($keyRejected) {
                self::log("Gemini rejected the API key (HTTP $status {$error['reasons']}). Check GEMINI_API_KEY in .env.", $secret);
                throw new AIException('The AI service rejected this server\'s API key.', AIException::NOT_CONFIGURED);
            }
            if ($status === 404) {
                self::log("Gemini model not found (HTTP 404 {$error['text']}). Check GEMINI_MODEL in .env.", $secret);
            } else {
                self::log("Gemini HTTP $status {$error['text']}", $secret);
            }
            throw new AIException('The AI service is unavailable right now. Please try again later.', AIException::UNAVAILABLE);
        }

        $data = json_decode($body, true);
        if (!is_array($data)) {
            throw new AIException('The AI service sent an unreadable answer.', AIException::INVALID_RESPONSE);
        }
        if (!empty($data['promptFeedback']['blockReason'])) {
            throw new AIException('The AI service declined this request.', AIException::BLOCKED);
        }

        $candidate = $data['candidates'][0] ?? null;
        $finish = (string) ($candidate['finishReason'] ?? '');
        if (in_array($finish, ['SAFETY', 'PROHIBITED_CONTENT', 'BLOCKLIST', 'SPII', 'RECITATION'], true)) {
            throw new AIException('The AI service declined this request.', AIException::BLOCKED);
        }

        // Join the answer parts, skipping internal "thought" parts.
        $text = '';
        foreach ((array) ($candidate['content']['parts'] ?? []) as $part) {
            if (empty($part['thought']) && isset($part['text']) && is_string($part['text'])) {
                $text .= $part['text'];
            }
        }
        $text = trim($text);
        // Some models wrap JSON in ```json fences; remove them.
        $text = (string) preg_replace('/^```(?:json)?\s*|\s*```$/i', '', $text);

        $json = json_decode($text, true);
        if ($text === '' || !is_array($json)) {
            throw new AIException(
                $finish === 'MAX_TOKENS' ? 'The AI answer was cut off. Please try again.' : 'The AI service sent an unreadable answer.',
                AIException::INVALID_RESPONSE
            );
        }
        return $json;
    }

    /**
     * Short summary of a Gemini error body: "STATUS: message" plus the machine
     * reasons (e.g. API_KEY_INVALID). The raw body is never logged.
     * @return array{text: string, reasons: string}
     */
    private static function describeError(string $body): array
    {
        $error = json_decode($body, true)['error'] ?? null;
        if (!is_array($error)) {
            return ['text' => '(no error details)', 'reasons' => ''];
        }
        $reasons = [];
        foreach ((array) ($error['details'] ?? []) as $detail) {
            if (is_array($detail) && isset($detail['reason']) && is_string($detail['reason'])) {
                $reasons[] = $detail['reason'];
            }
        }
        $text = trim((string) ($error['status'] ?? '') . ': ' . mb_substr((string) ($error['message'] ?? ''), 0, 160), ': ');
        return ['text' => $text, 'reasons' => implode(',', $reasons)];
    }

    /** Writes one line to the PHP error log, never including the API key. */
    private static function log(string $message, string $secret): void
    {
        $message = (string) preg_replace('/\s+/', ' ', $message);
        if ($secret !== '') {
            $message = str_replace($secret, '[REDACTED]', $message);
        }
        error_log($message);
    }

    /** Default transport: a POST request with cURL and strict timeouts. */
    private function curlTransport(string $url, array $headers, string $body, int $timeout): array
    {
        $curl = curl_init($url);
        curl_setopt_array($curl, [
            CURLOPT_POST           => true,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_POSTFIELDS     => $body,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);
        $responseBody = curl_exec($curl);
        $errno = curl_errno($curl);
        $error = curl_error($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        // No curl_close(): it does nothing since PHP 8.0 and is deprecated in PHP 8.5
        // (its warning would break the JSON answer). The handle is freed automatically.
        unset($curl);

        if ($errno === CURLE_OPERATION_TIMEDOUT) {
            throw new AIException('The AI service took too long to answer. Please try again.', AIException::TIMEOUT);
        }
        if ($errno !== 0 || $responseBody === false) {
            self::log('Gemini connection error ' . $errno . ': ' . $error, $this->apiKey);
            throw new AIException('Could not reach the AI service. Check the internet connection.', AIException::UNAVAILABLE);
        }
        return ['status' => $status, 'body' => (string) $responseBody];
    }
}
