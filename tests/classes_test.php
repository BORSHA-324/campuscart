<?php
/*
 * CampusCart - tests for the model classes (command line only).
 *
 *     C:\xampp\php\php.exe tests\classes_test.php
 *
 * Creates its own users (emails ending in @classes-test.local) and removes
 * them at the end; their listings, favorites and reports are removed with
 * them by ON DELETE CASCADE. Requires sql/schema.sql imported.
 */

declare(strict_types=1);

require __DIR__ . '/helpers/testing.php';

const TEST_DOMAIN = '@classes-test.local';
const TEST_CATEGORY_PREFIX = 'ZZ Test Category';

$pdo        = Database::connection();
$users      = new User($pdo);
$categories = new Category($pdo);
$listings   = new Listing($pdo);
$favorites  = new Favorite($pdo);
$reports    = new Report($pdo);
$courses    = new Course($pdo);

function cleanup(PDO $pdo): void
{
    $pdo->prepare('DELETE FROM users WHERE email LIKE ?')->execute(['%' . TEST_DOMAIN]);
    $pdo->prepare('DELETE FROM categories WHERE name LIKE ?')->execute([TEST_CATEGORY_PREFIX . '%']);
}

cleanup($pdo); // in case an earlier run was interrupted
$before = [
    'users'    => $users->count(),
    'listings' => $listings->countByStatus()['total'],
    'cats'     => count($categories->getAll()),
];

$n = 0;
function newUser(User $users, string $label = 'user'): int
{
    global $n;
    $n++;
    return $users->register("Test $label $n", "$label$n" . TEST_DOMAIN, 'correct-horse-1');
}

function listingInput(array $overrides = []): array
{
    return $overrides + [
        'title'          => 'Casio fx-991EX calculator',
        'description'    => 'Used for two semesters, all buttons work, cover included.',
        'price'          => '1200.50',
        'item_condition' => 'like_new',
        'category_id'    => 5,
    ];
}

echo "\nCampusCart class tests\n";

try {
    echo "\nDatabase\n";
    run_test('One shared connection with strict SQL mode', function () use ($pdo) {
        check(Database::connection() === $pdo, 'A second connection was created');
        $mode = $pdo->query('SELECT @@SESSION.sql_mode')->fetchColumn();
        check(str_contains($mode, 'STRICT_ALL_TABLES'), "sql_mode is '$mode'");
    });
    run_test('Invalid ENUM is now rejected instead of stored as empty', function () use ($pdo, $users, $listings) {
        $id = $listings->create(newUser($users), listingInput());
        // 1265 = "Data truncated": strict mode turns the silent change into an error.
        expect_sql_error(fn () => $pdo->exec("UPDATE listings SET status = 'deleted' WHERE id = $id"), 1265);
        check($listings->findById($id)['status'] === 'available', 'status was changed');
    });

    echo "\nUser\n";
    run_test('Register creates a "user" with a hashed password', function () use ($users, $pdo) {
        $id = newUser($users);
        $row = $pdo->query("SELECT role, password_hash FROM users WHERE id = $id")->fetch();
        check($row['role'] === 'user', 'role is ' . $row['role']);
        check($row['password_hash'] !== 'correct-horse-1' && password_get_info($row['password_hash'])['algoName'] === 'bcrypt',
            'password is not stored as a bcrypt hash');
    });
    run_test('Email is normalised and duplicates are rejected', function () use ($users) {
        $users->register('Case Test', 'Mixed.Case' . TEST_DOMAIN, 'correct-horse-1');
        check($users->emailExists('mixed.case' . TEST_DOMAIN), 'lower-case lookup failed');
        expect_validation(fn () => $users->register('Again', '  MIXED.case' . TEST_DOMAIN . ' ', 'correct-horse-1'), 'email');
    });
    run_test('Invalid name, email and short password are rejected together', function () use ($users) {
        try {
            $users->register('A', 'not-an-email', 'short');
            throw new RuntimeException('No exception');
        } catch (ValidationException $e) {
            check(array_keys($e->getErrors()) === ['name', 'email', 'password'], json_encode($e->getErrors()));
        }
    });
    run_test('Authenticate: right password works, wrong password and unknown email fail', function () use ($users) {
        $id = newUser($users, 'login');
        $email = "login$GLOBALS[n]" . TEST_DOMAIN;
        $user = $users->authenticate(strtoupper($email), 'correct-horse-1');
        check($user !== null && (int) $user['id'] === $id, 'correct login failed');
        check(!array_key_exists('password_hash', $user), 'password_hash was returned');
        check($users->authenticate($email, 'wrong-password') === null, 'wrong password accepted');
        check($users->authenticate('nobody' . TEST_DOMAIN, 'correct-horse-1') === null, 'unknown email accepted');
    });
    run_test('Unknown email takes about as long as a wrong password (timing)', function () use ($users) {
        newUser($users, 'timing');
        $email = "timing$GLOBALS[n]" . TEST_DOMAIN;
        $time = function (string $e) use ($users) {
            $start = hrtime(true);
            $users->authenticate($e, 'wrong-password');
            return (hrtime(true) - $start) / 1e6;
        };
        $wrongPassword = $time($email);
        $unknownEmail  = $time('ghost' . TEST_DOMAIN);
        check($unknownEmail > $wrongPassword * 0.5,
            sprintf('unknown email %.1f ms vs wrong password %.1f ms', $unknownEmail, $wrongPassword));
    });
    run_test('Change password needs the current password', function () use ($users) {
        $id = newUser($users, 'pw');
        $email = "pw$GLOBALS[n]" . TEST_DOMAIN;
        expect_validation(fn () => $users->changePassword($id, 'wrong', 'new-password-9'), 'current_password');
        expect_validation(fn () => $users->changePassword($id, 'correct-horse-1', 'short'), 'new_password');
        $users->changePassword($id, 'correct-horse-1', 'new-password-9');
        check($users->authenticate($email, 'new-password-9') !== null, 'new password does not work');
        check($users->authenticate($email, 'correct-horse-1') === null, 'old password still works');
    });
    run_test('Update name validates and saves', function () use ($users) {
        $id = newUser($users);
        $users->updateName($id, '  Renamed Student ');
        check($users->findById($id)['name'] === 'Renamed Student', 'name not saved');
        expect_validation(fn () => $users->updateName($id, ''), 'name');
    });
    run_test('The last admin cannot be demoted or deleted', function () use ($users, $pdo) {
        if ($users->countAdmins() > 0) {
            echo "        (skipped: real admin accounts exist)\n";
            return;
        }
        $id = newUser($users, 'admin');
        $users->setRole($id, 'admin');
        expect_validation(fn () => $users->setRole($id, 'user'), 'role');
        expect_validation(fn () => $users->delete($id), 'user');
        expect_validation(fn () => $users->setRole($id, 'superuser'), 'role');
        $pdo->exec("UPDATE users SET role = 'user' WHERE id = $id"); // reset for cleanup
    });

    echo "\nCategory\n";
    run_test('Create, rename and delete an empty category', function () use ($categories) {
        $id = $categories->create('  ' . TEST_CATEGORY_PREFIX . '   One ');
        check($categories->findById($id)['name'] === TEST_CATEGORY_PREFIX . ' One', 'whitespace not normalised');
        $categories->rename($id, TEST_CATEGORY_PREFIX . ' Two');
        $categories->delete($id);
        check(!$categories->exists($id), 'not deleted');
    });
    run_test('Duplicate name is rejected (case-insensitive collation)', function () use ($categories) {
        expect_validation(fn () => $categories->create('calculators'), 'name');
        $id = $categories->create(TEST_CATEGORY_PREFIX . ' Three');
        expect_validation(fn () => $categories->rename($id, 'Calculators'), 'name');
    });
    run_test('Category in use cannot be deleted', function () use ($categories, $listings, $users) {
        $id = $categories->create(TEST_CATEGORY_PREFIX . ' InUse');
        $listings->create(newUser($users), listingInput(['category_id' => $id]));
        expect_validation(fn () => $categories->delete($id), 'category');
    });
    run_test('Counts per category are returned', function () use ($categories) {
        $row = array_values(array_filter($categories->getAllWithCounts(), fn ($c) => $c['name'] === TEST_CATEGORY_PREFIX . ' InUse'))[0] ?? null;
        check($row !== null && (int) $row['listing_count'] === 1 && (int) $row['available_count'] === 1, json_encode($row));
    });

    echo "\nListing\n";
    run_test('Create and read back with seller and category names', function () use ($listings, $users) {
        $seller = newUser($users, 'seller');
        $id = $listings->create($seller, listingInput());
        $l = $listings->findById($id);
        check($l['status'] === 'available' && $l['category_name'] === 'Calculators'
            && $l['seller_name'] === "Test seller $GLOBALS[n]" && $l['price'] === '1200.50', json_encode($l));
    });
    run_test('Invalid input is rejected field by field', function () use ($listings, $users) {
        $seller = newUser($users);
        foreach ([
            'title'          => ['title' => 'abc'],
            'description'    => ['description' => 'too short'],
            'price'          => ['price' => '-5'],
            'item_condition' => ['item_condition' => 'broken'],
            'category_id'    => ['category_id' => 999999],
        ] as $field => $bad) {
            expect_validation(fn () => $listings->create($seller, listingInput($bad)), $field);
        }
        foreach (['12.345', '1e5', 'abc', '10000000'] as $price) {
            expect_validation(fn () => $listings->create($seller, listingInput(['price' => $price])), 'price');
        }
    });
    run_test("Another user cannot edit, sell or delete someone's listing", function () use ($listings, $users) {
        $owner = newUser($users);
        $attacker = newUser($users);
        $id = $listings->create($owner, listingInput());
        expect_validation(fn () => $listings->update($id, $attacker, listingInput(['title' => 'Hacked title'])), 'listing');
        expect_validation(fn () => $listings->markSold($id, $attacker), 'listing');
        expect_validation(fn () => $listings->deleteBySeller($id, $attacker), 'listing');
        $l = $listings->findById($id);
        check($l !== null && $l['title'] === 'Casio fx-991EX calculator' && $l['status'] === 'available', 'listing was changed');
    });
    run_test('Owner can edit; sold listings can no longer be edited', function () use ($listings, $users) {
        $owner = newUser($users);
        $id = $listings->create($owner, listingInput());
        $listings->update($id, $owner, listingInput(['title' => 'Casio fx-991EX, like new', 'price' => '1100']));
        check($listings->findById($id)['title'] === 'Casio fx-991EX, like new', 'update not saved');
        $listings->markSold($id, $owner);
        check($listings->findById($id)['status'] === 'sold', 'not sold');
        expect_validation(fn () => $listings->update($id, $owner, listingInput()), 'listing');
        expect_validation(fn () => $listings->markSold($id, $owner), 'listing');
    });
    run_test('Seller cannot delete a hidden (under review) listing; admin can', function () use ($listings, $users) {
        $owner = newUser($users);
        $id = $listings->create($owner, listingInput());
        $listings->adminSetStatus($id, 'hidden');
        expect_validation(fn () => $listings->deleteBySeller($id, $owner), 'listing');
        $listings->adminDelete($id);
        check($listings->findById($id) === null, 'admin delete failed');
    });
    run_test('Images: path whitelist, max 6, ownership, cover image', function () use ($listings, $users) {
        $owner = newUser($users);
        $other = newUser($users);
        $id = $listings->create($owner, listingInput());
        $paths = [];
        for ($i = 0; $i < Listing::MAX_IMAGES; $i++) {
            $paths[] = $p = 'uploads/listings/' . bin2hex(random_bytes(16)) . '.webp';
            $listings->addImage($id, $owner, $p);
        }
        expect_validation(fn () => $listings->addImage($id, $owner, 'uploads/listings/' . bin2hex(random_bytes(16)) . '.jpg'), 'images');
        foreach (['../../config/database.php', 'uploads/listings/shell.php', 'uploads/listings/' . str_repeat('a', 32) . '.php'] as $bad) {
            try {
                $listings->addImage($id, $owner, $bad);
                throw new RuntimeException("Accepted unsafe path $bad");
            } catch (InvalidArgumentException) {
            }
        }
        check($listings->findById($id)['cover_image'] === $paths[0], 'cover image is not the first upload');
        $firstImageId = (int) $listings->getImages($id)[0]['id'];
        expect_validation(fn () => $listings->deleteImage($firstImageId, $other), 'image');
        check($listings->deleteImage($firstImageId, $owner) === $paths[0], 'wrong path returned');
        check($listings->countImages($id) === Listing::MAX_IMAGES - 1, 'image not removed');
        expect_validation(fn () => $listings->addImage($id, $other, 'uploads/listings/' . bin2hex(random_bytes(16)) . '.png'), 'listing');
    });
    run_test('Deleting returns image paths so files can be removed', function () use ($listings, $users) {
        $owner = newUser($users);
        $id = $listings->create($owner, listingInput());
        $p = 'uploads/listings/' . bin2hex(random_bytes(16)) . '.jpg';
        $listings->addImage($id, $owner, $p);
        check($listings->deleteBySeller($id, $owner) === [$p], 'paths not returned');
        check($listings->findById($id) === null, 'not deleted');
    });
    run_test('My listings and latest available', function () use ($listings, $users) {
        $owner = newUser($users);
        $a = $listings->create($owner, listingInput(['title' => 'First test item']));
        $b = $listings->create($owner, listingInput(['title' => 'Second test item']));
        $listings->markSold($a, $owner);
        $mine = array_map('intval', array_column($listings->getBySeller($owner), 'id'));
        check($mine === [$b, $a], 'getBySeller: ' . json_encode($mine));
        $latest = array_map('intval', array_column($listings->getLatestAvailable(50), 'id'));
        check(in_array($b, $latest, true) && !in_array($a, $latest, true), 'sold listing in latest available');
    });

    echo "\nFavorite\n";
    run_test('Add, duplicate, list, remove', function () use ($favorites, $listings, $users) {
        $buyer = newUser($users);
        $id = $listings->create(newUser($users), listingInput());
        check($favorites->add($buyer, $id) === Favorite::ADDED, 'not added');
        check($favorites->add($buyer, $id) === Favorite::ALREADY, 'duplicate not detected');
        check($favorites->isFavorite($buyer, $id), 'isFavorite false');
        check(array_column($favorites->getForUser($buyer), 'id') === [$id], 'getForUser wrong');
        check($favorites->favoriteIdsAmong($buyer, [$id, 999999]) === [$id], 'favoriteIdsAmong wrong');
        check($favorites->remove($buyer, $id) && !$favorites->remove($buyer, $id), 'remove wrong');
    });
    run_test('Sold, hidden and missing listings cannot be favorited', function () use ($favorites, $listings, $users) {
        $buyer = newUser($users);
        $seller = newUser($users);
        $sold = $listings->create($seller, listingInput());
        $listings->markSold($sold, $seller);
        $hidden = $listings->create($seller, listingInput());
        $listings->adminSetStatus($hidden, 'hidden');
        check($favorites->add($buyer, $sold) === Favorite::UNAVAILABLE, 'sold favorited');
        check($favorites->add($buyer, $hidden) === Favorite::UNAVAILABLE, 'hidden favorited');
        check($favorites->add($buyer, 999999) === Favorite::UNAVAILABLE, 'missing favorited');
    });
    run_test('Favorites list keeps sold items, drops hidden ones', function () use ($favorites, $listings, $users) {
        $buyer = newUser($users);
        $seller = newUser($users);
        $a = $listings->create($seller, listingInput());
        $b = $listings->create($seller, listingInput());
        $favorites->add($buyer, $a);
        $favorites->add($buyer, $b);
        $listings->markSold($a, $seller);
        $listings->adminSetStatus($b, 'hidden');
        $rows = $favorites->getForUser($buyer);
        check(count($rows) === 1 && (int) $rows[0]['id'] === $a && $rows[0]['status'] === 'sold', json_encode($rows));
    });

    echo "\nReport\n";
    run_test('Self-report, duplicate report and bad reason are rejected', function () use ($reports, $listings, $users) {
        $seller = newUser($users);
        $reporter = newUser($users);
        $id = $listings->create($seller, listingInput());
        expect_validation(fn () => $reports->create($id, $seller, 'My own listing'), 'listing');
        expect_validation(fn () => $reports->create($id, $reporter, 'no'), 'reason');
        $reports->create($id, $reporter, 'Price looks wrong');
        check($reports->hasReported($id, $reporter), 'hasReported false');
        expect_validation(fn () => $reports->create($id, $reporter, 'Reporting again'), 'listing');
        expect_validation(fn () => $reports->create(999999, $reporter, 'Missing listing'), 'listing');
    });
    run_test('Third distinct report hides the listing (not before)', function () use ($reports, $listings, $users) {
        $id = $listings->create(newUser($users), listingInput());
        check($reports->create($id, newUser($users), 'Looks like a scam')['hidden'] === false, 'hidden after 1');
        check($reports->create($id, newUser($users), 'Looks like a scam')['hidden'] === false, 'hidden after 2');
        check($reports->create($id, newUser($users), 'Looks like a scam')['hidden'] === true, 'not hidden after 3');
        check($listings->findById($id)['status'] === 'hidden', 'status not hidden');
        expect_validation(fn () => $reports->create($id, newUser($users), 'Fourth report'), 'listing');
        $flagged = array_map('intval', array_column($reports->getFlaggedListings(), 'id'));
        check(in_array($id, $flagged, true), 'not in admin review queue');
    });
    run_test('Dismissed reports do not count toward auto-hide', function () use ($reports, $listings, $users) {
        $id = $listings->create(newUser($users), listingInput());
        $reports->create($id, newUser($users), 'Wrong category');
        $reports->create($id, newUser($users), 'Wrong category');
        check($reports->closePendingForListing($id, 'dismissed') === 2, 'not dismissed');
        check($reports->create($id, newUser($users), 'Wrong category')['hidden'] === false, 'hidden with dismissed reports');
        check($listings->findById($id)['status'] === 'available', 'status changed');
    });
    run_test('Admin report status changes are validated', function () use ($reports, $listings, $users) {
        $id = $listings->create(newUser($users), listingInput());
        $reports->create($id, newUser($users), 'Duplicate listing');
        $reportId = (int) array_values(array_filter($reports->getAll('pending'), fn ($r) => (int) $r['listing_id'] === $id))[0]['id'];
        $reports->setStatus($reportId, 'reviewed');
        check(in_array($reportId, array_map('intval', array_column($reports->getAll('reviewed'), 'id')), true), 'not reviewed');
        expect_validation(fn () => $reports->setStatus($reportId, 'pending'), 'status');
        expect_validation(fn () => $reports->setStatus(999999, 'dismissed'), 'report');
        expect_validation(fn () => $reports->getAll('bogus'), 'status');
    });
    run_test('5 simultaneous reports from 5 processes: exactly 3 accepted, listing hidden', function () use ($reports, $listings, $users, $pdo) {
        foreach (range(1, 3) as $round) {
            $id = $listings->create(newUser($users), listingInput());
            $reporters = array_map(fn () => newUser($users), range(1, 5));
            $startAt = microtime(true) + 1.0;
            $procs = [];
            foreach ($reporters as $r) {
                $cmd = [PHP_BINARY, __DIR__ . '/helpers/report_worker.php', (string) $id, (string) $r, sprintf('%.6F', $startAt)];
                $procs[] = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
                $outputs[] = $pipes;
            }
            $results = [];
            foreach ($outputs as $i => $pipes) {
                $results[] = json_decode(stream_get_contents($pipes[1]), true);
                $err = stream_get_contents($pipes[2]);
                proc_close($procs[$i]);
                check($err === '', "worker error: $err");
            }
            $outputs = [];
            $accepted = count(array_filter($results, fn ($r) => $r['ok'] ?? false));
            $hiddenBy = count(array_filter($results, fn ($r) => $r['hidden'] ?? false));
            $stored = (int) $pdo->query("SELECT COUNT(*) FROM reports WHERE listing_id = $id")->fetchColumn();
            $status = $listings->findById($id)['status'];
            check($accepted === 3 && $hiddenBy === 1 && $stored === 3 && $status === 'hidden',
                "round $round: accepted=$accepted hiddenBy=$hiddenBy stored=$stored status=$status");
        }
    });

    echo "\nCourse\n";
    run_test('Search by code, name and department; LIKE wildcards are literal', function () use ($courses) {
        check(array_column($courses->search('CSE207'), 'course_code') === ['CSE207'], 'code search');
        check(in_array('CSE205', array_column($courses->search('algorithm'), 'course_code'), true), 'name search');
        check(count($courses->search('BBA')) === 4, 'department search');
        check($courses->search('%') === [] && $courses->search('_') === [], 'wildcards not escaped');
        check($courses->search('   ') === [], 'blank search returned rows');
    });
    run_test('Link courses to a listing, replace links, ignore unknown ids', function () use ($courses, $listings, $users) {
        $id = $listings->create(newUser($users), listingInput());
        $courses->setForListing($id, [1, 2, 2, 999999, -1]);
        check(array_map('intval', array_column($courses->getForListing($id), 'id')) === [1, 2], 'links wrong');
        $courses->setForListing($id, [3]);
        check(array_map('intval', array_column($courses->getForListing($id), 'id')) === [3], 'links not replaced');
        $courses->setForListing($id, []);
        check($courses->getForListing($id) === [], 'links not cleared');
        expect_validation(fn () => $courses->setForListing($id, range(1, 11)), 'courses');
    });
} finally {
    cleanup($pdo);
}

echo "\nCleanup\n";
run_test('Database is back to its state before the tests', function () use ($users, $listings, $categories, $before) {
    $after = [
        'users'    => $users->count(),
        'listings' => $listings->countByStatus()['total'],
        'cats'     => count($categories->getAll()),
    ];
    check($after === $before, 'before ' . json_encode($before) . ' after ' . json_encode($after));
});

finish_tests();
