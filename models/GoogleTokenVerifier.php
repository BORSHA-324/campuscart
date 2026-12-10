<?php

declare(strict_types=1);

use Firebase\JWT\ExpiredException;
use Firebase\JWT\JWK;
use Firebase\JWT\JWT;

/**
 * Checks a Google ID token (the "credential" that Google Identity Services
 * gives the browser) on the server. Nothing the browser sends is trusted:
 * the name, email and Google id are read only from a token whose
 * signature, issuer, audience, expiry and email verification all pass.
 *
 * The signature is checked with the maintained firebase/php-jwt library
 * against Google's public keys (see GoogleCertificates).
 */
class GoogleTokenVerifier
{
    private const ISSUERS = ['accounts.google.com', 'https://accounts.google.com'];
    private const ALGORITHM = 'RS256';
    private const CLOCK_SKEW_SECONDS = 60; // small allowance for a server clock that is slightly off
    private const MAX_TOKEN_LENGTH = 4096;

    /** @var Closure(bool): array */
    private Closure $keys;

    /** @var Closure(): int */
    private Closure $clock;

    /**
     * @param Closure(bool $refresh): array $keys  returns Google's JWK set
     * @param Closure(): int|null           $clock current Unix time (tests pass a fixed time)
     */
    public function __construct(private string $clientId, Closure $keys, ?Closure $clock = null)
    {
        $this->keys = $keys;
        $this->clock = $clock ?? time(...);
    }

    public static function default(): self
    {
        $certificates = GoogleCertificates::default();
        return new self(self::configuredClientId(), fn (bool $refresh) => $certificates->keys($refresh));
    }

    /** The OAuth Client ID from .env, or '' when Google sign-in is not set up. */
    public static function configuredClientId(): string
    {
        $id = trim(Env::get('GOOGLE_CLIENT_ID'));
        // The placeholder from .env.example counts as "not set up".
        return str_ends_with($id, '.apps.googleusercontent.com') && !str_starts_with($id, 'your-') ? $id : '';
    }

    public function isConfigured(): bool
    {
        return $this->clientId !== '';
    }

    /**
     * Returns the verified identity: sub (Google id), email, name, picture, nonce.
     *
     * @return array{sub: string, email: string, name: string, picture: ?string, nonce: string}
     */
    public function verify(string $credential): array
    {
        if (!$this->isConfigured()) {
            throw new GoogleAuthException('Google sign-in is not set up on this site.', GoogleAuthException::NOT_CONFIGURED, 503);
        }
        if (
            $credential === '' || strlen($credential) > self::MAX_TOKEN_LENGTH
            || !preg_match('/^[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+$/', $credential)
        ) {
            throw self::invalid();
        }

        $claims = $this->decode($credential);

        if (!in_array($claims['iss'] ?? null, self::ISSUERS, true)) {
            throw self::invalid();
        }
        // The token must have been issued for OUR Client ID, not for another website.
        $audience = $claims['aud'] ?? null;
        if (!is_string($audience) || !hash_equals($this->clientId, $audience)) {
            throw new GoogleAuthException(
                'This Google sign-in was not issued for CampusCart. Please try again.',
                GoogleAuthException::WRONG_AUDIENCE,
                401
            );
        }
        // firebase/php-jwt only checks exp when it is present; Google always sends it, so require it.
        if (!isset($claims['exp'], $claims['iat']) || !is_numeric($claims['exp']) || !is_numeric($claims['iat'])) {
            throw self::invalid();
        }

        $sub = $claims['sub'] ?? null;
        if (!is_string($sub) || !preg_match('/^[\x21-\x7E]{1,255}$/', $sub)) {
            throw self::invalid();
        }
        $email = UserValidator::normaliseEmail((string) ($claims['email'] ?? ''));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > UserValidator::EMAIL_MAX) {
            throw self::invalid();
        }
        // Google sends a real boolean; accept only true (never "a non-empty value").
        if (($claims['email_verified'] ?? false) !== true) {
            throw new GoogleAuthException(
                'Your Google email address is not verified. Verify it with Google first, or sign up with a password.',
                GoogleAuthException::UNVERIFIED_EMAIL,
                403
            );
        }

        return [
            'sub'     => $sub,
            'email'   => $email,
            'name'    => is_string($claims['name'] ?? null) ? $claims['name'] : '',
            'picture' => self::safePictureUrl($claims['picture'] ?? null),
            'nonce'   => is_string($claims['nonce'] ?? null) ? $claims['nonce'] : '',
        ];
    }

    /** Only https URLs on Google's image server, so the profile page never loads anything else. */
    public static function safePictureUrl(mixed $url): ?string
    {
        if (!is_string($url) || strlen($url) > 500 || !str_starts_with($url, 'https://')) {
            return null;
        }
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        return str_ends_with($host, '.googleusercontent.com') ? $url : null;
    }

    private function decode(string $credential): array
    {
        $header = json_decode(JWT::urlsafeB64Decode(explode('.', $credential)[0]), true);
        if (!is_array($header) || ($header['alg'] ?? null) !== self::ALGORITHM || !is_string($header['kid'] ?? null)) {
            throw self::invalid(); // e.g. "alg": "none" or HS256 is never accepted
        }

        $jwks = ($this->keys)(false);
        if (!self::hasKey($jwks, $header['kid'])) {
            $jwks = ($this->keys)(true); // Google may have rotated its keys since we cached them
        }

        $previous = [JWT::$leeway, JWT::$timestamp];
        JWT::$leeway = self::CLOCK_SKEW_SECONDS;
        JWT::$timestamp = ($this->clock)();
        try {
            $payload = JWT::decode($credential, JWK::parseKeySet($jwks, self::ALGORITHM));
        } catch (ExpiredException) {
            throw new GoogleAuthException('Your Google sign-in expired. Please try again.', GoogleAuthException::EXPIRED, 401);
        } catch (Throwable) {
            // Bad signature, unknown key, not yet valid, malformed: one message, no details for attackers.
            throw self::invalid();
        } finally {
            [JWT::$leeway, JWT::$timestamp] = $previous;
        }

        return json_decode((string) json_encode($payload), true) ?: [];
    }

    private static function hasKey(array $jwks, string $kid): bool
    {
        foreach ($jwks['keys'] ?? [] as $key) {
            if (is_array($key) && ($key['kid'] ?? null) === $kid) {
                return true;
            }
        }
        return false;
    }

    private static function invalid(): GoogleAuthException
    {
        return new GoogleAuthException(
            'Google sign-in failed: the sign-in could not be verified. Please try again.',
            GoogleAuthException::INVALID_TOKEN,
            401
        );
    }
}
