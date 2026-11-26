<?php
/*
 * TEMPORARY Phase 1 environment check.
 * This page is replaced by the real CampusCart homepage in a later phase.
 * It reads local server facts and checks the database connection.
 */

declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';

try {
    $pdo = Database::connection();
    $databaseOk = str_contains((string) $pdo->query('SELECT @@SESSION.sql_mode')->fetchColumn(), 'STRICT_ALL_TABLES')
        && count((new Category($pdo))->getAll()) > 0;
} catch (RuntimeException $e) {
    $databaseOk = false;
}

$checks = [
    'PHP 8.2 or newer'          => version_compare(PHP_VERSION, '8.2.0', '>='),
    'pdo_mysql extension'       => extension_loaded('pdo_mysql'),
    'fileinfo extension'        => extension_loaded('fileinfo'),
    'curl extension'            => extension_loaded('curl'),
    'mbstring extension'        => extension_loaded('mbstring'),
    '.env file present'         => is_file(__DIR__ . '/.env'),
    'uploads/listings writable' => is_writable(__DIR__ . '/uploads/listings'),
    'Database (strict mode, schema imported)' => $databaseOk,
];

$allPassed = !in_array(false, $checks, true);
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>CampusCart - Setup check</title>
    <style>
        :root { --primary:#4F46E5; --success:#10B981; --danger:#EF4444; --bg:#F8FAFC; --text:#0F172A; --muted:#64748B; --border:#E2E8F0; }
        body { margin:0; font-family:system-ui,-apple-system,"Segoe UI",sans-serif; background:var(--bg); color:var(--text); }
        main { max-width:560px; margin:64px auto; padding:0 16px; }
        .card { background:#fff; border:1px solid var(--border); border-radius:14px; padding:28px; }
        h1 { margin:0 0 4px; font-size:1.6rem; } h1 span { color:var(--primary); }
        p { color:var(--muted); margin:0 0 20px; }
        li { display:flex; justify-content:space-between; padding:10px 0; border-top:1px solid var(--border); list-style:none; }
        ul { padding:0; margin:0; } .ok { color:var(--success); font-weight:600; } .bad { color:var(--danger); font-weight:600; }
    </style>
</head>
<body>
<main>
    <div class="card">
        <h1>Campus<span>Cart</span></h1>
        <p>Phase 1 environment check &middot; PHP <?= htmlspecialchars(PHP_VERSION) ?></p>
        <ul>
            <?php foreach ($checks as $label => $passed): ?>
                <li>
                    <span><?= htmlspecialchars($label) ?></span>
                    <span class="<?= $passed ? 'ok' : 'bad' ?>"><?= $passed ? 'OK' : 'Missing' ?></span>
                </li>
            <?php endforeach; ?>
        </ul>
        <p style="margin-top:20px"><?= $allPassed ? 'Environment ready.' : 'Fix the missing items, then reload.' ?></p>
    </div>
</main>
</body>
</html>
