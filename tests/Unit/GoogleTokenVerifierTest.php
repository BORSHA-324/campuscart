<?php

declare(strict_types=1);

use Firebase\JWT\JWT;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Server-side checks of Google ID tokens. Google is replaced by FakeGoogle
 * (a test key pair), so no Google account or internet is needed.
 */
final class GoogleTokenVerifierTest extends TestCase
{
    public function testValidTokenReturnsTheVerifiedIdentity(): void
    {
        $token = FakeGoogle::token(['sub' => '109876543210987654321', 'email' => 'Ayesha.Khan@Example.test', 'name' => 'Ayesha Khan', 'nonce' => 'n-123']);

        $identity = FakeGoogle::verifier()->verify($token);

        $this->assertSame('109876543210987654321', $identity['sub']);
        $this->assertSame('ayesha.khan@example.test', $identity['email'], 'email is normalised like normal sign-ups');
        $this->assertSame('Ayesha Khan', $identity['name']);
        $this->assertSame('https://lh3.googleusercontent.com/a/test-photo=s96-c', $identity['picture']);
        $this->assertSame('n-123', $identity['nonce']);
    }

    public function testIssuerWithoutHttpsIsAlsoGoogle(): void
    {
        $identity = FakeGoogle::verifier()->verify(FakeGoogle::token(['iss' => 'accounts.google.com']));
        $this->assertNotSame('', $identity['sub']);
    }

    public function testExpiredTokenIsRejected(): void
    {
        $token = FakeGoogle::token(['iat' => time() - 7200, 'exp' => time() - 3600]);
        $this->assertRejected(GoogleAuthException::EXPIRED, $token);
    }

    public function testSmallClockDifferenceIsTolerated(): void
    {
        // The token expired 30 seconds ago by our clock: within the 60-second allowance.
        $identity = FakeGoogle::verifier()->verify(FakeGoogle::token(['iat' => time() - 3630, 'exp' => time() - 30]));
        $this->assertNotSame('', $identity['email']);
    }

    public function testWrongAudienceIsRejected(): void
    {
        // A real Google token, but issued for another website's Client ID.
        $token = FakeGoogle::token(['aud' => '999-other-site.apps.googleusercontent.com']);
        $this->assertRejected(GoogleAuthException::WRONG_AUDIENCE, $token);
    }

    public function testVerifierConfiguredWithAnotherClientIdRejectsTheToken(): void
    {
        $verifier = FakeGoogle::verifier('555-another.apps.googleusercontent.com');
        $this->assertRejected(GoogleAuthException::WRONG_AUDIENCE, FakeGoogle::token(), $verifier);
    }

    public function testAudienceListIsRejected(): void
    {
        $token = FakeGoogle::token(['aud' => [FakeGoogle::CLIENT_ID, 'other']]);
        $this->assertRejected(GoogleAuthException::WRONG_AUDIENCE, $token);
    }

    public static function unverifiedEmails(): array
    {
        return [
            'false'           => [false],
            'string "true"'   => ['true'],
            'number 1'        => [1],
            'missing (null)'  => [null],
        ];
    }

    #[DataProvider('unverifiedEmails')]
    public function testUnverifiedEmailIsRejected(mixed $verified): void
    {
        $this->assertRejected(GoogleAuthException::UNVERIFIED_EMAIL, FakeGoogle::token(['email_verified' => $verified]));
    }

    public static function invalidClaims(): array
    {
        return [
            'wrong issuer'        => [['iss' => 'https://evil.example']],
            'no issuer'           => [['iss' => null]],
            'no expiry'           => [['exp' => null]],
            'no issued-at'        => [['iat' => null]],
            'issued in future'    => [['iat' => time() + 600, 'exp' => time() + 4000]],
            'not yet valid (nbf)' => [['nbf' => time() + 600]],
            'no subject'          => [['sub' => null]],
            'empty subject'       => [['sub' => '']],
            'subject with spaces' => [['sub' => 'a b']],
            'no email'            => [['email' => null]],
            'invalid email'       => [['email' => 'not-an-email']],
        ];
    }

    #[DataProvider('invalidClaims')]
    public function testInvalidClaimsAreRejected(array $overrides): void
    {
        $this->assertRejected(GoogleAuthException::INVALID_TOKEN, FakeGoogle::token($overrides));
    }

    public function testTokenSignedWithAnotherKeyIsRejected(): void
    {
        // Signed by a key Google never published (an attacker's own key), with Google's key id.
        $attackerKey = FakeGoogle::keyPair('attacker')['private'];
        $token = JWT::encode(FakeGoogle::claims(), $attackerKey, 'RS256', FakeGoogle::KID);
        $this->assertRejected(GoogleAuthException::INVALID_TOKEN, $token);
    }

    public function testChangedPayloadBreaksTheSignature(): void
    {
        [$header, , $signature] = explode('.', FakeGoogle::token(['email' => 'victim@example.test']));
        $payload = JWT::urlsafeB64Encode((string) json_encode(FakeGoogle::claims(['email' => 'attacker@example.test'])));
        $this->assertRejected(GoogleAuthException::INVALID_TOKEN, "$header.$payload.$signature");
    }

    public function testUnsignedAndSharedSecretTokensAreRejected(): void
    {
        $payload = JWT::urlsafeB64Encode((string) json_encode(FakeGoogle::claims()));
        $none = JWT::urlsafeB64Encode('{"alg":"none","kid":"' . FakeGoogle::KID . '"}') . '.' . $payload . '.x';
        $this->assertRejected(GoogleAuthException::INVALID_TOKEN, $none);

        // HS256 "signed" with the public key as a shared secret (a classic JWT attack).
        $hs = JWT::encode(FakeGoogle::claims(), json_encode(FakeGoogle::jwks()), 'HS256', FakeGoogle::KID);
        $this->assertRejected(GoogleAuthException::INVALID_TOKEN, $hs);
    }

    public static function malformedTokens(): array
    {
        return [
            'empty'           => [''],
            'random text'     => ['hello'],
            'two parts'       => ['abc.def'],
            'bad characters'  => ['a.b.c<script>'],
            'very long'       => [str_repeat('a', 3000) . '.' . str_repeat('b', 2000) . '.c'],
        ];
    }

    #[DataProvider('malformedTokens')]
    public function testMalformedTokensAreRejected(string $token): void
    {
        $this->assertRejected(GoogleAuthException::INVALID_TOKEN, $token);
    }

    public function testUnknownKeyIdRefreshesGooglesKeysOnce(): void
    {
        // Google rotated its keys: the cached set does not have the new key yet.
        $calls = [];
        $verifier = new GoogleTokenVerifier(FakeGoogle::CLIENT_ID, function (bool $refresh) use (&$calls) {
            $calls[] = $refresh;
            return $refresh ? FakeGoogle::jwks(FakeGoogle::KID, 'rotated-key') : FakeGoogle::jwks();
        });

        $identity = $verifier->verify(FakeGoogle::token([], 'rotated-key'));

        $this->assertNotSame('', $identity['sub']);
        $this->assertSame([false, true], $calls);
    }

    public function testNotConfiguredVerifierRefusesEverything(): void
    {
        $verifier = FakeGoogle::verifier('');
        $this->assertFalse($verifier->isConfigured());
        $this->assertRejected(GoogleAuthException::NOT_CONFIGURED, FakeGoogle::token(), $verifier);
    }

    public function testConfiguredClientIdIgnoresThePlaceholder(): void
    {
        $previous = getenv('GOOGLE_CLIENT_ID');
        try {
            putenv('GOOGLE_CLIENT_ID=your-google-client-id.apps.googleusercontent.com');
            $this->assertSame('', GoogleTokenVerifier::configuredClientId());
            putenv('GOOGLE_CLIENT_ID=not-a-client-id');
            $this->assertSame('', GoogleTokenVerifier::configuredClientId());
            putenv('GOOGLE_CLIENT_ID= ' . FakeGoogle::CLIENT_ID . ' ');
            $this->assertSame(FakeGoogle::CLIENT_ID, GoogleTokenVerifier::configuredClientId());
        } finally {
            putenv($previous === false ? 'GOOGLE_CLIENT_ID' : 'GOOGLE_CLIENT_ID=' . $previous);
        }
    }

    public function testOnlyGoogleProfilePhotosAreKept(): void
    {
        $this->assertSame('https://lh3.googleusercontent.com/a/x', GoogleTokenVerifier::safePictureUrl('https://lh3.googleusercontent.com/a/x'));
        $this->assertNull(GoogleTokenVerifier::safePictureUrl('http://lh3.googleusercontent.com/a/x'));
        $this->assertNull(GoogleTokenVerifier::safePictureUrl('https://evil.example/a.png'));
        $this->assertNull(GoogleTokenVerifier::safePictureUrl('https://googleusercontent.com.evil.example/a.png'));
        $this->assertNull(GoogleTokenVerifier::safePictureUrl('javascript:alert(1)'));
        $this->assertNull(GoogleTokenVerifier::safePictureUrl(['https://lh3.googleusercontent.com/a/x']));

        $identity = FakeGoogle::verifier()->verify(FakeGoogle::token(['picture' => 'https://evil.example/track.gif']));
        $this->assertNull($identity['picture']);
    }

    public function testVerifierLeavesTheLibrarySettingsUnchanged(): void
    {
        FakeGoogle::verifier()->verify(FakeGoogle::token());
        $this->assertSame(0, JWT::$leeway);
        $this->assertNull(JWT::$timestamp);
    }

    private function assertRejected(string $reason, string $token, ?GoogleTokenVerifier $verifier = null): void
    {
        try {
            ($verifier ?? FakeGoogle::verifier())->verify($token);
            $this->fail("Expected the token to be rejected ($reason).");
        } catch (GoogleAuthException $e) {
            $this->assertSame($reason, $e->reason, $e->getMessage());
            $this->assertGreaterThanOrEqual(400, $e->status);
        }
    }
}
