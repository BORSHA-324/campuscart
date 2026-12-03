<?php

/*
 * Promotes an existing account to administrator (command line only).
 * Registration can never create admins, so the first admin is made here:
 *
 *     C:\xampp\php\php.exe scripts\make-admin.php student@example.com
 *
 * Use --remove to turn an admin back into a normal user.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../includes/bootstrap.php';

$email = $argv[1] ?? '';
$remove = in_array('--remove', $argv, true);
if ($email === '' || $email === '--remove') {
    fwrite(STDERR, "Usage: php scripts/make-admin.php <email> [--remove]\n");
    exit(2);
}

$pdo = Database::connection();
$stmt = $pdo->prepare('SELECT id, name FROM users WHERE email = ?');
$stmt->execute([UserValidator::normaliseEmail($email)]);
$user = $stmt->fetch();
if ($user === false) {
    fwrite(STDERR, "No account with the email $email. Register it on the website first.\n");
    exit(1);
}

try {
    (new User($pdo))->setRole((int) $user['id'], $remove ? 'user' : 'admin');
} catch (ValidationException $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}

echo $remove
    ? "{$user['name']} is now a normal user.\n"
    : "{$user['name']} is now an administrator. Log in and open /admin/dashboard.php\n";
