<?php

/*
 * Test data helper for the Playwright tests (command line only, local use).
 *
 *   php tests/e2e/fixtures.php user <label> [--admin]          -> JSON {id,name,email,password}
 *   php tests/e2e/fixtures.php listings <email> <count> <tag>   -> JSON [ids]
 *   php tests/e2e/fixtures.php reset-limits                     -> clears rate-limit counters
 *   php tests/e2e/fixtures.php cleanup                          -> deletes all @e2e.test users + their photos
 *                                                                  and the fake Google key (below)
 *   php tests/e2e/fixtures.php google-setup                     -> JSON {configured}; installs a fake Google key
 *   php tests/e2e/fixtures.php google-token <base64 JSON claims> -> an ID token signed with that key
 *
 * Every account it creates ends in @e2e.test, so cleanup never touches real data.
 *
 * Fake Google: google-setup creates a throw-away RSA key and puts ONLY its public
 * half into storage/google/certs.json (the site's cache of Google's keys), so the
 * site accepts tokens signed by google-token during the test run. cleanup deletes
 * that cache, and the site downloads Google's real keys again on the next sign-in.
 * Nothing here is used unless GOOGLE_CLIENT_ID is set in .env.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../../includes/bootstrap.php';

const E2E_DOMAIN = '@e2e.test';
const E2E_GOOGLE_KID = 'campuscart-e2e-key';
const GOOGLE_DIR = APP_ROOT . '/storage/google';

/** Removes the fake Google key (the key cache only if it holds the e2e key). */
function remove_fake_google(): void
{
    $certs = GOOGLE_DIR . '/certs.json';
    if (is_file($certs) && str_contains((string) file_get_contents($certs), E2E_GOOGLE_KID)) {
        unlink($certs);
    }
    if (is_file(GOOGLE_DIR . '/e2e-test-key.pem')) {
        unlink(GOOGLE_DIR . '/e2e-test-key.pem');
    }
}

$pdo = Database::connection();
$command = $argv[1] ?? '';

switch ($command) {
    case 'user':
        $label = preg_replace('/[^a-z0-9]/', '', strtolower($argv[2] ?? 'user')) ?: 'user';
        $email = $label . '-' . bin2hex(random_bytes(4)) . E2E_DOMAIN;
        $password = 'E2e-' . bin2hex(random_bytes(6));
        $name = 'E2E ' . ucfirst($label);
        $users = new User($pdo);
        $id = $users->register($name, $email, $password);
        if (in_array('--admin', $argv, true)) {
            $users->setRole($id, 'admin');
        }
        echo json_encode(['id' => $id, 'name' => $name, 'email' => $email, 'password' => $password]);
        break;

    case 'listings':
        $stmt = $pdo->prepare('SELECT id FROM users WHERE email = ?');
        $stmt->execute([$argv[2] ?? '']);
        $sellerId = (int) $stmt->fetchColumn();
        $count = max(1, min(40, (int) ($argv[3] ?? 1)));
        $tag = preg_replace('/[^A-Za-z0-9]/', '', $argv[4] ?? 'e2e');
        if ($sellerId === 0 || !str_ends_with($argv[2], E2E_DOMAIN)) {
            fwrite(STDERR, "Unknown e2e seller\n");
            exit(1);
        }
        $listing = new Listing($pdo);
        $categoryId = (int) $pdo->query("SELECT id FROM categories WHERE name = 'Study Notes and Materials'")->fetchColumn();
        $ids = [];
        for ($i = 1; $i <= $count; $i++) {
            $ids[] = $listing->create($sellerId, [
                'title'          => "$tag notes item $i",
                'description'    => "Handwritten study notes number $i for testing pagination.",
                'price'          => (string) (50 * $i),
                'item_condition' => 'good',
                'category_id'    => $categoryId,
            ]);
        }
        echo json_encode($ids);
        break;

    case 'reset-limits':
        foreach (glob(APP_ROOT . '/storage/ratelimit/*.json') ?: [] as $file) {
            unlink($file);
        }
        echo "ok\n";
        break;

    case 'cleanup':
        $users = new User($pdo);
        $uploader = ImageUploader::default();
        $stmt = $pdo->prepare('SELECT id FROM users WHERE email LIKE ?');
        $stmt->execute(['%' . E2E_DOMAIN]);
        $deleted = 0;
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $id) {
            // Keep the last-admin rule out of the way for test admins.
            $pdo->prepare("UPDATE users SET role = 'user' WHERE id = ?")->execute([$id]);
            $uploader->deleteFiles($users->delete((int) $id));
            $deleted++;
        }
        $pdo->exec("DELETE FROM categories WHERE name LIKE 'E2E %'");
        remove_fake_google();
        echo "deleted $deleted e2e users\n";
        break;

    case 'google-setup':
        if (GoogleTokenVerifier::configuredClientId() === '') {
            echo json_encode(['configured' => false]);
            break;
        }
        require __DIR__ . '/../Support/FakeGoogle.php';
        $pair = FakeGoogle::keyPair(E2E_GOOGLE_KID);
        if (!is_dir(GOOGLE_DIR)) {
            mkdir(GOOGLE_DIR, 0775, true);
        }
        file_put_contents(GOOGLE_DIR . '/e2e-test-key.pem', $pair['private']);
        file_put_contents(GOOGLE_DIR . '/certs.json', json_encode([
            'fetched' => time(),
            'expires' => time() + 7200,
            'keys'    => [$pair['jwk']],
        ], JSON_UNESCAPED_SLASHES));
        echo json_encode(['configured' => true]);
        break;

    case 'google-token':
        $claims = json_decode((string) base64_decode($argv[2] ?? '', true), true);
        $email = is_array($claims) ? (string) ($claims['email'] ?? '') : '';
        if (!is_file(GOOGLE_DIR . '/e2e-test-key.pem') || !str_ends_with($email, E2E_DOMAIN)) {
            fwrite(STDERR, "Run google-setup first, and use an @e2e.test email\n");
            exit(1);
        }
        $now = time();
        $claims += [
            'iss'            => 'https://accounts.google.com',
            'aud'            => GoogleTokenVerifier::configuredClientId(),
            'email_verified' => true,
            'iat'            => $now - 5,
            'exp'            => $now + 3600,
        ];
        $claims = array_filter($claims, fn ($v) => $v !== null);
        $pem = (string) file_get_contents(GOOGLE_DIR . '/e2e-test-key.pem');
        echo Firebase\JWT\JWT::encode($claims, $pem, 'RS256', E2E_GOOGLE_KID);
        break;

    default:
        fwrite(STDERR, "Unknown command\n");
        exit(2);
}
