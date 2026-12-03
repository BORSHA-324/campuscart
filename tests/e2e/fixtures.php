<?php

/*
 * Test data helper for the Playwright tests (command line only, local use).
 *
 *   php tests/e2e/fixtures.php user <label> [--admin]          -> JSON {id,name,email,password}
 *   php tests/e2e/fixtures.php listings <email> <count> <tag>   -> JSON [ids]
 *   php tests/e2e/fixtures.php reset-limits                     -> clears rate-limit counters
 *   php tests/e2e/fixtures.php cleanup                          -> deletes all @e2e.test users + their photos
 *
 * Every account it creates ends in @e2e.test, so cleanup never touches real data.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../../includes/bootstrap.php';

const E2E_DOMAIN = '@e2e.test';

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
        echo "deleted $deleted e2e users\n";
        break;

    default:
        fwrite(STDERR, "Unknown command\n");
        exit(2);
}
