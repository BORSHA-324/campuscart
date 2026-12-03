<?php

/*
 * HTML snapshots of every page, for checking that the MVC migration changes nothing visible.
 * Command line only (local XAMPP, Apache and MySQL running):
 *
 *   php scripts/page-snapshots.php save baseline      saves storage/snapshots/baseline/
 *   php scripts/page-snapshots.php compare baseline   takes new snapshots and compares (exit 1 if different)
 *
 * How it stays repeatable:
 *   - It creates its own test data (users, listings, a chat, a favorite, a report) with
 *     fixed ids, names and dates, and deletes it again afterwards (emails end in @e2e.test).
 *   - It logs in over HTTP as guest, student buyer, student seller and admin, exactly like a browser.
 *   - Values that change on every request are replaced before saving: CSRF tokens, asset
 *     versions (?v=...) and relative times ("3 minutes ago").
 * Snapshots contain local data, so storage/ is git-ignored.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../includes/bootstrap.php';

const SNAPSHOT_PASSWORD = 'Snapshot-pass-1';
const SNAPSHOT_EMAIL_LIKE = 'snapshot-%@e2e.test';
// Snapshot rows get ids from here, so they are the same on every run.
const SNAPSHOT_ID_BASE = 990000001;
const SNAPSHOT_TABLES = ['users', 'listings', 'conversations', 'messages', 'reports'];
const SNAPSHOT_DATE = '2026-01-15 10:00:00';

[$command, $name] = [$argv[1] ?? '', $argv[2] ?? ''];
if (!in_array($command, ['save', 'compare'], true) || !preg_match('/^[a-z0-9_-]+$/', $name)) {
    fwrite(STDERR, "Usage: php scripts/page-snapshots.php save|compare <name>\n");
    exit(2);
}

$baseUrl = rtrim(getenv('SNAPSHOT_BASE_URL') ?: 'http://localhost/campuscart', '/') . '/';
$root = APP_ROOT . '/storage/snapshots';
$target = $command === 'save' ? "$root/$name" : "$root/_compare";
$pdo = Database::connection();

// Remember the id counters, so they can be put back exactly afterwards. They must never go
// down: a deleted account's id must not be given to a new user (an old session would match it).
$counters = readCounters($pdo);
removeSnapshotData($pdo);
try {
    $ids = createSnapshotData($pdo);
    resetRateLimits();
    $count = takeSnapshots($baseUrl, $target, pagesFor($ids));
} finally {
    removeSnapshotData($pdo);
    restoreCounters($pdo, $counters);
}

if ($command === 'save') {
    echo "Saved $count snapshots to storage/snapshots/$name/\n";
    exit(0);
}
exit(compareSnapshots("$root/$name", $target) ? 0 : 1);

/* --------------------------------------------------------------------- */

/** Pages per role: label => path. */
function pagesFor(array $ids): array
{
    ['listing' => $l, 'sold' => $sold, 'conversation' => $c, 'category' => $cat] = $ids;
    return [
        'guest' => [
            'home'               => '',
            'browse'             => 'browse.php',
            'browse-search'      => 'browse.php?q=Snapshot',
            'browse-category'    => "browse.php?category=$cat&sort=price_asc",
            'browse-page-2'      => 'browse.php?page=2',
            'categories'         => 'categories.php',
            'ai-search'          => 'ai-search.php',
            'listing'            => "listing.php?id=$l",
            'listing-sold'       => "listing.php?id=$sold",
            'listing-missing'    => 'listing.php?id=999999999',
            'login'              => 'login.php',
            'signup'             => 'signup.php',
            'sell-redirect'      => 'sell.php',
            'messages-redirect'  => 'messages.php',
            'favorites-redirect' => 'favorites.php',
            'admin-redirect'     => 'admin/dashboard.php',
            'api-search'         => 'api/search.php?q=Snapshot',
            'api-courses'        => 'api/courses.php?q=CSE',
            'api-conversations'  => 'api/conversations.php',
        ],
        'buyer' => [
            'home'              => '',
            'browse'            => 'browse.php',
            'listing'           => "listing.php?id=$l",
            'listing-sold'      => "listing.php?id=$sold",
            'favorites'         => 'favorites.php',
            'my-listings'       => 'my-listings.php',
            'profile'           => 'profile.php',
            'sell'              => 'sell.php',
            'messages'          => 'messages.php',
            'messages-chat'     => "messages.php?c=$c",
            'api-conversations' => 'api/conversations.php',
            'api-messages'      => "api/messages.php?conversation_id=$c",
            'edit-other'        => "edit-listing.php?id=$l",
            'admin-forbidden'   => 'admin/dashboard.php',
        ],
        'seller' => [
            'listing-own'   => "listing.php?id=$l",
            'edit-listing'  => "edit-listing.php?id=$l",
            'my-listings'   => 'my-listings.php',
            'sell'          => 'sell.php',
            'messages-chat' => "messages.php?c=$c",
        ],
        'admin' => [
            'admin-index'      => 'admin/',
            'dashboard'        => 'admin/dashboard.php',
            'users'            => 'admin/users.php',
            'listings'         => 'admin/listings.php',
            'listings-search'  => 'admin/listings.php?q=Snapshot',
            'listings-page-2'  => 'admin/listings.php?page=2',
            'categories'       => 'admin/categories.php',
            'reports'          => 'admin/reports.php',
            'reports-all'      => 'admin/reports.php?status=all',
            'exports'          => 'admin/exports.php',
            'export-users-csv' => 'admin/export.php?type=users&format=csv',
            'listing'          => "listing.php?id=$l",
            'chat-not-member'  => "messages.php?c=$c",
        ],
    ];
}

/** Creates the fixed snapshot data and returns the ids the pages need. */
function createSnapshotData(PDO $pdo): array
{
    foreach (SNAPSHOT_TABLES as $table) {
        $pdo->exec("ALTER TABLE $table AUTO_INCREMENT = " . SNAPSHOT_ID_BASE);
    }
    $users = new User($pdo);
    $seller = $users->register('Snapshot Seller', 'snapshot-seller@e2e.test', SNAPSHOT_PASSWORD);
    $buyer = $users->register('Snapshot Buyer', 'snapshot-buyer@e2e.test', SNAPSHOT_PASSWORD);
    $admin = $users->register('Snapshot Admin', 'snapshot-admin@e2e.test', SNAPSHOT_PASSWORD);
    $users->setRole($admin, 'admin');

    $category = (int) $pdo->query("SELECT id FROM categories WHERE name = 'Calculators'")->fetchColumn();
    $listings = new Listing($pdo);
    $listing = $listings->create($seller, [
        'title'          => 'Snapshot Casio fx-991EX calculator',
        'description'    => "Used for two semesters, all buttons work.\nCover included.",
        'price'          => '1200',
        'item_condition' => 'like_new',
        'category_id'    => $category,
        'contact_phone'  => '+880 1712-345678',
    ]);
    $sold = $listings->create($seller, [
        'title'          => 'Snapshot sold lab coat',
        'description'    => 'White lab coat, size M, washed and ironed.',
        'price'          => '0',
        'item_condition' => 'good',
        'category_id'    => $category,
    ]);
    $listings->markSold($sold, $seller);
    // Enough listings for a second page on Browse (12 per page) and Admin > Listings (20 per page).
    // SNAPSHOT_FILLERS=0 recreates the smaller data set of the snapshots saved before MVC Phase 5.
    $books = (int) $pdo->query("SELECT id FROM categories WHERE name = 'Books and Textbooks'")->fetchColumn();
    $fillers = getenv('SNAPSHOT_FILLERS') === false ? 22 : max(0, (int) getenv('SNAPSHOT_FILLERS'));
    for ($i = 1; $i <= $fillers; $i++) {
        $listings->create($seller, [
            'title'          => sprintf('Snapshot filler textbook %02d', $i),
            'description'    => 'Filler listing so that the pagination links are part of the snapshots.',
            'price'          => (string) (100 + $i),
            'item_condition' => 'good',
            'category_id'    => $books,
        ]);
    }
    $courseId = (int) $pdo->query('SELECT MIN(id) FROM courses')->fetchColumn();
    (new Course($pdo))->setForListing($listing, [$courseId]);

    (new Favorite($pdo))->add($buyer, $listing);
    (new Report($pdo))->create($listing, $buyer, 'Wrong category or misleading information: snapshot test');

    $chats = new Conversation($pdo);
    $conversation = $chats->start($listing, $buyer);
    $chats->send($conversation, $buyer, 'Hi! Is the calculator still available?');
    $chats->send($conversation, $seller, 'Yes, it is. <b>All</b> buttons work.');

    // Fixed dates, so dates and "x ago" texts never depend on when the snapshot runs.
    $date = $pdo->quote(SNAPSHOT_DATE);
    $userIds = implode(',', [$seller, $buyer, $admin]);
    $pdo->exec("UPDATE users SET created_at = $date WHERE id IN ($userIds)");
    $pdo->exec("UPDATE listings SET created_at = $date, updated_at = $date WHERE seller_id = $seller");
    $pdo->exec("UPDATE favorites SET created_at = $date WHERE user_id = $buyer");
    $pdo->exec("UPDATE reports SET created_at = $date WHERE reporter_id = $buyer");
    $pdo->exec("UPDATE conversations SET created_at = $date, last_message_at = $date WHERE id = $conversation");
    $pdo->exec("UPDATE messages SET created_at = $date WHERE conversation_id = $conversation");

    return ['listing' => $listing, 'sold' => $sold, 'conversation' => $conversation, 'category' => $category];
}

/** Deletes all snapshot users; their listings, chats, favorites and reports go with them (CASCADE). */
function removeSnapshotData(PDO $pdo): void
{
    $stmt = $pdo->prepare('SELECT id FROM users WHERE email LIKE ?');
    $stmt->execute([SNAPSHOT_EMAIL_LIKE]);
    $users = new User($pdo);
    foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $id) {
        $pdo->prepare("UPDATE users SET role = 'user' WHERE id = ?")->execute([$id]);
        $users->delete((int) $id);
    }
}

/** Current AUTO_INCREMENT value of each snapshot table. */
function readCounters(PDO $pdo): array
{
    $stmt = $pdo->prepare('SELECT AUTO_INCREMENT FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?');
    $counters = [];
    foreach (SNAPSHOT_TABLES as $table) {
        $stmt->execute([$table]);
        $counters[$table] = max(1, (int) $stmt->fetchColumn());
    }
    return $counters;
}

/** Puts the counters back to the values from before the snapshot run. */
function restoreCounters(PDO $pdo, array $counters): void
{
    foreach ($counters as $table => $value) {
        $pdo->exec("ALTER TABLE $table AUTO_INCREMENT = " . (int) $value);
    }
}

function resetRateLimits(): void
{
    foreach (glob(APP_ROOT . '/storage/ratelimit/*.json') ?: [] as $file) {
        unlink($file);
    }
}

/** Logs in per role, fetches every page and writes one file per page. Returns the count. */
function takeSnapshots(string $baseUrl, string $target, array $pagesByRole): int
{
    if (is_dir($target)) {
        foreach (glob("$target/*/*.txt") ?: [] as $old) {
            unlink($old);
        }
    }
    $emails = ['buyer' => 'snapshot-buyer@e2e.test', 'seller' => 'snapshot-seller@e2e.test', 'admin' => 'snapshot-admin@e2e.test'];
    $count = 0;
    foreach ($pagesByRole as $role => $pages) {
        $jar = tempnam(sys_get_temp_dir(), 'cc-snap');
        try {
            if (isset($emails[$role])) {
                login($baseUrl, $jar, $emails[$role]);
            }
            if (!is_dir("$target/$role")) {
                mkdir("$target/$role", 0775, true);
            }
            foreach ($pages as $label => $path) {
                $response = fetch($baseUrl . $path, $jar);
                file_put_contents("$target/$role/$label.txt", describe($path, $response));
                $count++;
            }
        } finally {
            unlink($jar);
        }
    }
    return $count;
}

function login(string $baseUrl, string $jar, string $email): void
{
    $page = fetch($baseUrl . 'login.php', $jar);
    if (!preg_match('/name="csrf-token" content="([a-f0-9]{64})"/', $page['body'], $m)) {
        throw new RuntimeException('No CSRF token on the login page.');
    }
    $result = fetch($baseUrl . 'login.php', $jar, [
        'email'      => $email,
        'password'   => SNAPSHOT_PASSWORD,
        'csrf_token' => $m[1],
    ]);
    if ($result['status'] !== 303) {
        throw new RuntimeException("Login failed for $email (HTTP {$result['status']}).");
    }
}

/** One HTTP request with the role's cookies. Redirects are recorded, not followed. */
function fetch(string $url, string $jar, ?array $post = null): array
{
    $curl = curl_init($url);
    $headers = [];
    curl_setopt_array($curl, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_COOKIEJAR      => $jar,
        CURLOPT_COOKIEFILE     => $jar,
        CURLOPT_TIMEOUT        => 30,
        CURLOPT_HEADERFUNCTION => function ($curl, string $line) use (&$headers): int {
            if (str_contains($line, ':')) {
                [$key, $value] = explode(':', $line, 2);
                $headers[strtolower(trim($key))] = trim($value);
            }
            return strlen($line);
        },
    ]);
    if ($post !== null) {
        curl_setopt($curl, CURLOPT_POSTFIELDS, http_build_query($post));
    }
    $body = curl_exec($curl);
    if ($body === false) {
        throw new RuntimeException("Request failed: $url: " . curl_error($curl));
    }
    $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    unset($curl);
    return ['status' => $status, 'headers' => $headers, 'body' => (string) $body];
}

/** Status line, the headers that matter, then the body with per-request values replaced. */
function describe(string $path, array $response): string
{
    $lines = ["GET /$path", 'STATUS ' . $response['status']];
    foreach (['location', 'content-type', 'content-disposition', 'cache-control', 'content-security-policy', 'x-frame-options'] as $header) {
        if (isset($response['headers'][$header])) {
            $lines[] = strtoupper($header) . ': ' . normalise($response['headers'][$header]);
        }
    }
    return implode("\n", $lines) . "\n\n" . normalise($response['body']);
}

function normalise(string $text): string
{
    $text = (string) preg_replace('/\b[a-f0-9]{64}\b/', '{CSRF}', $text);
    $text = (string) preg_replace('/\?v=\d+/', '?v={V}', $text);
    $text = (string) preg_replace('/\b(\d+ (minute|hour|day|week|month|year)s? ago|just now)\b/', '{AGO}', $text);
    return (string) preg_replace('/campuscart-(users|listings|reports)-\d{4}-\d{2}-\d{2}/', 'campuscart-$1-{DATE}', $text);
}

/** Compares two snapshot folders file by file and prints the result. */
function compareSnapshots(string $expectedDir, string $actualDir): bool
{
    if (!is_dir($expectedDir)) {
        fwrite(STDERR, "No snapshots called " . basename($expectedDir) . " yet. Run 'save' first.\n");
        return false;
    }
    $list = fn (string $dir): array => array_map(
        fn (string $f): string => substr($f, strlen($dir) + 1),
        glob("$dir/*/*.txt") ?: []
    );
    $expected = $list($expectedDir);
    $actual = $list($actualDir);
    $problems = 0;

    foreach (array_diff($expected, $actual) as $missing) {
        echo "MISSING  $missing\n";
        $problems++;
    }
    foreach (array_diff($actual, $expected) as $extra) {
        echo "NEW      $extra\n";
        $problems++;
    }
    foreach (array_intersect($expected, $actual) as $file) {
        $a = explode("\n", (string) file_get_contents("$expectedDir/$file"));
        $b = explode("\n", (string) file_get_contents("$actualDir/$file"));
        if ($a === $b) {
            continue;
        }
        $problems++;
        $line = 0;
        while (($a[$line] ?? null) === ($b[$line] ?? null)) {
            $line++;
        }
        echo "CHANGED  $file (first difference at line " . ($line + 1) . ")\n";
        echo '   before: ' . mb_strimwidth(trim($a[$line] ?? '(end of file)'), 0, 150, '…') . "\n";
        echo '   after:  ' . mb_strimwidth(trim($b[$line] ?? '(end of file)'), 0, 150, '…') . "\n";
    }

    echo $problems === 0
        ? 'All ' . count($expected) . " pages identical.\n"
        : "$problems difference(s) out of " . count($expected) . " pages.\n";
    return $problems === 0;
}
