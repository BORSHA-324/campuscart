<?php
/*
 * CampusCart - database schema tests (command line only).
 *
 * Run from the project folder:
 *     C:\xampp\php\php.exe tests\schema_test.php
 *
 * Every test runs inside a transaction that is rolled back, so the
 * database is left exactly as it was. Requires sql/schema.sql imported.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

// --- Minimal .env reader (Phase 3 replaces this with the shared config loader) ---
$env = [];
$envFile = is_file(__DIR__ . '/../.env') ? __DIR__ . '/../.env' : __DIR__ . '/../.env.example';
foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
    $line = trim($line);
    if ($line === '' || $line[0] === '#' || !str_contains($line, '=')) {
        continue;
    }
    [$key, $value] = explode('=', $line, 2);
    $env[trim($key)] = trim($value);
}

$pdo = new PDO(
    sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
        $env['DB_HOST'] ?? '127.0.0.1', $env['DB_PORT'] ?? '3306', $env['DB_NAME'] ?? 'campuscart'),
    $env['DB_USER'] ?? 'root',
    $env['DB_PASS'] ?? '',
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
);

// XAMPP's MariaDB is not in strict mode by default. The application will set
// strict mode on every connection (Phase 3), so the tests do the same.
$pdo->exec("SET SESSION sql_mode = 'STRICT_ALL_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'");

$passed = 0;
$failed = 0;

/** Runs one test inside a rolled-back transaction. */
function test(string $name, callable $body): void
{
    global $pdo, $passed, $failed;
    $pdo->beginTransaction();
    try {
        $body($pdo);
        echo "  PASS  $name\n";
        $passed++;
    } catch (Throwable $e) {
        echo "  FAIL  $name\n        " . $e->getMessage() . "\n";
        $failed++;
    } finally {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
    }
}

/** Asserts that $sql fails with the given MySQL error number. */
function expectError(PDO $pdo, string $sql, array $params, int $errorNumber): void
{
    try {
        $pdo->prepare($sql)->execute($params);
    } catch (PDOException $e) {
        $actual = (int) ($e->errorInfo[1] ?? 0);
        if ($actual === $errorNumber) {
            return;
        }
        throw new RuntimeException("Expected error $errorNumber, got $actual: " . $e->getMessage());
    }
    throw new RuntimeException("Expected error $errorNumber, but the statement succeeded");
}

function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function addUser(PDO $pdo, string $email): int
{
    $pdo->prepare('INSERT INTO users (name, email, password_hash) VALUES (?, ?, ?)')
        ->execute(['Test User', $email, password_hash('test-password', PASSWORD_DEFAULT)]);
    return (int) $pdo->lastInsertId();
}

function addListing(PDO $pdo, int $sellerId, int $categoryId = 1): int
{
    $pdo->prepare('INSERT INTO listings (seller_id, category_id, title, description, price, item_condition)
                   VALUES (?, ?, ?, ?, ?, ?)')
        ->execute([$sellerId, $categoryId, 'Test listing', 'Test description', 100.00, 'good']);
    return (int) $pdo->lastInsertId();
}

// MySQL / MariaDB error numbers used below
const ER_DUP_ENTRY        = 1062;
const ER_ROW_IS_REFERENCED = 1451; // parent row still has children
const ER_NO_REFERENCED_ROW = 1452; // child points at a missing parent
const ER_TRUNCATED_WRONG_VALUE = 1265; // invalid ENUM value in strict mode
const ER_CHECK_CONSTRAINT  = 4025; // MariaDB CHECK constraint failed

echo "\nCampusCart schema tests\n\n";

echo "Structure\n";
test('Exactly eight tables exist, all InnoDB + utf8mb4', function (PDO $pdo) {
    $rows = $pdo->query("SELECT TABLE_NAME, ENGINE, TABLE_COLLATION FROM information_schema.TABLES
                         WHERE TABLE_SCHEMA = DATABASE() ORDER BY TABLE_NAME")->fetchAll();
    $names = array_column($rows, 'TABLE_NAME');
    $expected = ['categories', 'course_listings', 'courses', 'favorites',
                 'listing_images', 'listings', 'reports', 'users'];
    sort($names);
    check($names === $expected, 'Tables found: ' . implode(', ', $names));
    foreach ($rows as $r) {
        check($r['ENGINE'] === 'InnoDB', "{$r['TABLE_NAME']} is not InnoDB");
        check(str_starts_with($r['TABLE_COLLATION'], 'utf8mb4'), "{$r['TABLE_NAME']} is not utf8mb4");
    }
});
test('All nine foreign keys exist with the intended ON DELETE rule', function (PDO $pdo) {
    $rows = $pdo->query("SELECT CONSTRAINT_NAME, DELETE_RULE FROM information_schema.REFERENTIAL_CONSTRAINTS
                         WHERE CONSTRAINT_SCHEMA = DATABASE() ORDER BY CONSTRAINT_NAME")->fetchAll();
    $actual = array_column($rows, 'DELETE_RULE', 'CONSTRAINT_NAME');
    $expected = [
        'fk_course_listings_course'  => 'CASCADE',
        'fk_course_listings_listing' => 'CASCADE',
        'fk_favorites_listing'       => 'CASCADE',
        'fk_favorites_user'          => 'CASCADE',
        'fk_listing_images_listing'  => 'CASCADE',
        'fk_listings_category'       => 'RESTRICT',
        'fk_listings_seller'         => 'CASCADE',
        'fk_reports_listing'         => 'CASCADE',
        'fk_reports_reporter'        => 'CASCADE',
    ];
    ksort($actual);
    check($actual === $expected, 'Found: ' . json_encode($actual));
});
test('Full-text search index exists on listings(title, description)', function (PDO $pdo) {
    $cols = $pdo->query("SELECT COLUMN_NAME FROM information_schema.STATISTICS
                         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'listings'
                         AND INDEX_TYPE = 'FULLTEXT' ORDER BY SEQ_IN_INDEX")->fetchAll(PDO::FETCH_COLUMN);
    check($cols === ['title', 'description'], 'Full-text columns: ' . implode(', ', $cols));
});

echo "\nSeed data\n";
test('16 categories are seeded', function (PDO $pdo) {
    check((int) $pdo->query('SELECT COUNT(*) FROM categories')->fetchColumn() === 16, 'Wrong category count');
});
test('Sample courses are seeded with "Semester N" format', function (PDO $pdo) {
    $bad = (int) $pdo->query("SELECT COUNT(*) FROM courses WHERE semester NOT REGEXP '^Semester [1-8]$'")->fetchColumn();
    $all = (int) $pdo->query('SELECT COUNT(*) FROM courses')->fetchColumn();
    check($all > 0 && $bad === 0, "$all courses, $bad with a bad semester value");
});
test('No users or listings are seeded', function (PDO $pdo) {
    check((int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() === 0, 'users is not empty');
    check((int) $pdo->query('SELECT COUNT(*) FROM listings')->fetchColumn() === 0, 'listings is not empty');
});

echo "\nusers\n";
test('New user gets role "user" by default', function (PDO $pdo) {
    $id = addUser($pdo, 'default-role@test.local');
    $role = $pdo->query("SELECT role FROM users WHERE id = $id")->fetchColumn();
    check($role === 'user', "Role was '$role'");
});
test('Duplicate email is rejected', function (PDO $pdo) {
    addUser($pdo, 'dup@test.local');
    expectError($pdo, 'INSERT INTO users (name, email, password_hash) VALUES (?, ?, ?)',
        ['Other', 'dup@test.local', 'x'], ER_DUP_ENTRY);
});
test('Invalid role value is rejected', function (PDO $pdo) {
    expectError($pdo, 'INSERT INTO users (name, email, password_hash, role) VALUES (?, ?, ?, ?)',
        ['X', 'role@test.local', 'x', 'superadmin'], ER_TRUNCATED_WRONG_VALUE);
});

echo "\ncategories\n";
test('Duplicate category name is rejected', function (PDO $pdo) {
    expectError($pdo, 'INSERT INTO categories (name) VALUES (?)', ['Calculators'], ER_DUP_ENTRY);
});
test('Category that has listings cannot be deleted', function (PDO $pdo) {
    addListing($pdo, addUser($pdo, 'cat@test.local'), 5);
    expectError($pdo, 'DELETE FROM categories WHERE id = ?', [5], ER_ROW_IS_REFERENCED);
});
test('Empty category can be deleted', function (PDO $pdo) {
    $pdo->exec("INSERT INTO categories (name) VALUES ('Temporary Test Category')");
    $id = (int) $pdo->lastInsertId();
    $pdo->exec("DELETE FROM categories WHERE id = $id");
    check((int) $pdo->query("SELECT COUNT(*) FROM categories WHERE id = $id")->fetchColumn() === 0, 'Not deleted');
});

echo "\nlistings\n";
test('New listing gets status "available" by default', function (PDO $pdo) {
    $id = addListing($pdo, addUser($pdo, 'status@test.local'));
    $status = $pdo->query("SELECT status FROM listings WHERE id = $id")->fetchColumn();
    check($status === 'available', "Status was '$status'");
});
test('Listing with a non-existent seller is rejected', function (PDO $pdo) {
    expectError($pdo, 'INSERT INTO listings (seller_id, category_id, title, description, price, item_condition)
                       VALUES (?, 1, ?, ?, 10, ?)', [999999, 'T', 'D', 'good'], ER_NO_REFERENCED_ROW);
});
test('Listing with a non-existent category is rejected', function (PDO $pdo) {
    $u = addUser($pdo, 'nocat@test.local');
    expectError($pdo, 'INSERT INTO listings (seller_id, category_id, title, description, price, item_condition)
                       VALUES (?, 999999, ?, ?, 10, ?)', [$u, 'T', 'D', 'good'], ER_NO_REFERENCED_ROW);
});
test('Negative price is rejected', function (PDO $pdo) {
    $u = addUser($pdo, 'price@test.local');
    expectError($pdo, 'INSERT INTO listings (seller_id, category_id, title, description, price, item_condition)
                       VALUES (?, 1, ?, ?, -5, ?)', [$u, 'T', 'D', 'good'], ER_CHECK_CONSTRAINT);
});
test('Invalid condition value is rejected', function (PDO $pdo) {
    $u = addUser($pdo, 'cond@test.local');
    expectError($pdo, 'INSERT INTO listings (seller_id, category_id, title, description, price, item_condition)
                       VALUES (?, 1, ?, ?, 10, ?)', [$u, 'T', 'D', 'broken'], ER_TRUNCATED_WRONG_VALUE);
});
test('Invalid status value is rejected', function (PDO $pdo) {
    $id = addListing($pdo, addUser($pdo, 'badstatus@test.local'));
    expectError($pdo, 'UPDATE listings SET status = ? WHERE id = ?', ['deleted', $id], ER_TRUNCATED_WRONG_VALUE);
});
test('updated_at changes automatically on update', function (PDO $pdo) {
    $id = addListing($pdo, addUser($pdo, 'updated@test.local'));
    $pdo->exec("UPDATE listings SET updated_at = '2020-01-01 00:00:00' WHERE id = $id");
    $pdo->exec("UPDATE listings SET price = 120 WHERE id = $id");
    $updated = $pdo->query("SELECT updated_at FROM listings WHERE id = $id")->fetchColumn();
    check($updated > '2020-01-01 00:00:00', "updated_at stayed at $updated");
});

echo "\nfavorites / reports / course_listings\n";
test('Duplicate favorite is rejected', function (PDO $pdo) {
    $u = addUser($pdo, 'fav@test.local');
    $l = addListing($pdo, addUser($pdo, 'favseller@test.local'));
    $pdo->prepare('INSERT INTO favorites (user_id, listing_id) VALUES (?, ?)')->execute([$u, $l]);
    expectError($pdo, 'INSERT INTO favorites (user_id, listing_id) VALUES (?, ?)', [$u, $l], ER_DUP_ENTRY);
});
test('Same user cannot report a listing twice; a different user can', function (PDO $pdo) {
    $l  = addListing($pdo, addUser($pdo, 'repseller@test.local'));
    $r1 = addUser($pdo, 'rep1@test.local');
    $r2 = addUser($pdo, 'rep2@test.local');
    $sql = 'INSERT INTO reports (listing_id, reporter_id, reason) VALUES (?, ?, ?)';
    $pdo->prepare($sql)->execute([$l, $r1, 'Looks fake']);
    expectError($pdo, $sql, [$l, $r1, 'Again'], ER_DUP_ENTRY);
    $pdo->prepare($sql)->execute([$l, $r2, 'Wrong category']);
    $status = $pdo->query("SELECT status FROM reports WHERE reporter_id = $r2")->fetchColumn();
    check($status === 'pending', "Default report status was '$status'");
});
test('Duplicate course-listing link is rejected', function (PDO $pdo) {
    $l = addListing($pdo, addUser($pdo, 'course@test.local'));
    $pdo->prepare('INSERT INTO course_listings (course_id, listing_id) VALUES (1, ?)')->execute([$l]);
    expectError($pdo, 'INSERT INTO course_listings (course_id, listing_id) VALUES (1, ?)', [$l], ER_DUP_ENTRY);
});
test('Duplicate course code is rejected', function (PDO $pdo) {
    expectError($pdo, 'INSERT INTO courses (department, semester, course_code, course_name) VALUES (?, ?, ?, ?)',
        ['CSE', 'Semester 1', 'CSE101', 'Copy'], ER_DUP_ENTRY);
});

echo "\nCascades\n";
test('Deleting a listing removes its images, favorites, reports and course links', function (PDO $pdo) {
    $seller = addUser($pdo, 'cascseller@test.local');
    $buyer  = addUser($pdo, 'cascbuyer@test.local');
    $l = addListing($pdo, $seller);
    $pdo->exec("INSERT INTO listing_images (listing_id, file_path) VALUES ($l, 'uploads/listings/test-cascade.webp')");
    $pdo->exec("INSERT INTO favorites (user_id, listing_id) VALUES ($buyer, $l)");
    $pdo->exec("INSERT INTO reports (listing_id, reporter_id, reason) VALUES ($l, $buyer, 'Test')");
    $pdo->exec("INSERT INTO course_listings (course_id, listing_id) VALUES (1, $l)");
    $pdo->exec("DELETE FROM listings WHERE id = $l");
    foreach (['listing_images', 'favorites', 'reports', 'course_listings'] as $table) {
        $left = (int) $pdo->query("SELECT COUNT(*) FROM $table WHERE listing_id = $l")->fetchColumn();
        check($left === 0, "$table still has $left row(s)");
    }
});
test('Deleting a user removes their listings, favorites and reports', function (PDO $pdo) {
    $u = addUser($pdo, 'cascuser@test.local');
    $other = addListing($pdo, addUser($pdo, 'cascother@test.local'));
    addListing($pdo, $u);
    $pdo->exec("INSERT INTO favorites (user_id, listing_id) VALUES ($u, $other)");
    $pdo->exec("INSERT INTO reports (listing_id, reporter_id, reason) VALUES ($other, $u, 'Test')");
    $pdo->exec("DELETE FROM users WHERE id = $u");
    check((int) $pdo->query("SELECT COUNT(*) FROM listings WHERE seller_id = $u")->fetchColumn() === 0, 'listings left');
    check((int) $pdo->query("SELECT COUNT(*) FROM favorites WHERE user_id = $u")->fetchColumn() === 0, 'favorites left');
    check((int) $pdo->query("SELECT COUNT(*) FROM reports WHERE reporter_id = $u")->fetchColumn() === 0, 'reports left');
    check((int) $pdo->query("SELECT COUNT(*) FROM listings WHERE id = $other")->fetchColumn() === 1, 'other listing removed');
});

echo "\nWhy the application must enable strict mode\n";
test('Without strict mode, XAMPP silently stores an invalid ENUM as empty', function (PDO $pdo) {
    $mode = $pdo->query('SELECT @@SESSION.sql_mode')->fetchColumn();
    $pdo->exec("SET SESSION sql_mode = 'NO_ENGINE_SUBSTITUTION'");
    try {
        $id = addListing($pdo, addUser($pdo, 'nonstrict@test.local'));
        $pdo->exec("UPDATE listings SET status = 'deleted' WHERE id = $id"); // no error here
        $stored = $pdo->query("SELECT status FROM listings WHERE id = $id")->fetchColumn();
        check($stored === '', "Expected '' but got '$stored'");
    } finally {
        $pdo->exec("SET SESSION sql_mode = " . $pdo->quote($mode));
    }
});

echo "\nResult: $passed passed, $failed failed\n\n";
exit($failed === 0 ? 0 : 1);
