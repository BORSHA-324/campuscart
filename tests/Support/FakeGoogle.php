<?php

declare(strict_types=1);

use Firebase\JWT\JWT;

/**
 * A stand-in for Google in tests: a throw-away RSA key pair (made when the
 * tests run, never stored in the repository), its public JWK set, and
 * ID tokens signed with it. No Google account or internet is needed.
 */
final class FakeGoogle
{
    public const CLIENT_ID = '123456789012-campuscarttests.apps.googleusercontent.com';
    public const KID = 'campuscart-test-key';

    private static array $keyPairs = [];

    /** Private key (PEM) and public JWK for a key id; created once per key id. */
    public static function keyPair(string $kid = self::KID): array
    {
        if (!isset(self::$keyPairs[$kid])) {
            // Windows PHP builds often have no openssl.cnf; a minimal one is enough.
            $config = sys_get_temp_dir() . '/campuscart-test-openssl.cnf';
            if (!is_file($config)) {
                file_put_contents($config, "[req]\ndistinguished_name=dn\n[dn]\n");
            }
            $options = ['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA, 'config' => $config];
            $key = openssl_pkey_new($options);
            if ($key === false) {
                throw new RuntimeException('Could not create a test RSA key: ' . openssl_error_string());
            }
            openssl_pkey_export($key, $pem, null, ['config' => $config]);
            $rsa = openssl_pkey_get_details($key)['rsa'];
            self::$keyPairs[$kid] = [
                'private' => $pem,
                'jwk'     => [
                    'kty' => 'RSA',
                    'alg' => 'RS256',
                    'use' => 'sig',
                    'kid' => $kid,
                    'n'   => JWT::urlsafeB64Encode($rsa['n']),
                    'e'   => JWT::urlsafeB64Encode($rsa['e']),
                ],
            ];
        }
        return self::$keyPairs[$kid];
    }

    /** The JWK set the fake Google publishes. */
    public static function jwks(string ...$kids): array
    {
        return ['keys' => array_map(fn ($kid) => self::keyPair($kid)['jwk'], $kids ?: [self::KID])];
    }

    /** Claims of a normal, valid ID token; $overrides replace or (with null) remove claims. */
    public static function claims(array $overrides = [], ?int $now = null): array
    {
        $now ??= time();
        $claims = array_merge([
            'iss'            => 'https://accounts.google.com',
            'azp'            => self::CLIENT_ID,
            'aud'            => self::CLIENT_ID,
            'sub'            => '1' . random_int(10 ** 15, 10 ** 16 - 1) . random_int(10, 99),
            'email'          => 'student' . random_int(1000, 9999) . '@example.test',
            'email_verified' => true,
            'name'           => 'Google Student',
            'picture'        => 'https://lh3.googleusercontent.com/a/test-photo=s96-c',
            'nonce'          => '',
            'iat'            => $now - 10,
            'exp'            => $now + 3590,
        ], $overrides);
        return array_filter($claims, fn ($v) => $v !== null);
    }

    /** A signed ID token. $kid chooses the signing key; $alg/$key can fake attacks. */
    public static function token(array $overrides = [], string $kid = self::KID, ?int $now = null): string
    {
        return JWT::encode(self::claims($overrides, $now), self::keyPair($kid)['private'], 'RS256', $kid);
    }

    /** A verifier for CLIENT_ID that trusts only the fake keys. */
    public static function verifier(string $clientId = self::CLIENT_ID, ?Closure $clock = null): GoogleTokenVerifier
    {
        return new GoogleTokenVerifier($clientId, fn (bool $refresh) => self::jwks(), $clock);
    }
}
