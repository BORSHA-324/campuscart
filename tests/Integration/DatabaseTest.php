<?php

declare(strict_types=1);

/**
 * Tests the database schema itself: tables, keys, constraints and cascades.
 * Each test runs inside a transaction that is rolled back afterwards.
 */
final class DatabaseTest extends IntegrationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->pdo->beginTransaction();
    }

    // MySQL / MariaDB error numbers
    private const DUPLICATE = 1062;
    private const PARENT_IN_USE = 1451;
    private const MISSING_PARENT = 1452;
    private const BAD_ENUM = 1265;
    private const CHECK_FAILED = 4025;

    public function testPhpAndMysqlUseTheSameTimezone(): void
    {
        // A time written by MySQL (CURRENT_TIMESTAMP) must mean the same moment when PHP reads it.
        $mysqlNow = (string) $this->pdo->query('SELECT NOW()')->fetchColumn();
        $this->assertEqualsWithDelta(time(), strtotime($mysqlNow), 5);
        $this->assertSame(
            (new DateTimeImmutable())->format('P'),
            $this->pdo->query('SELECT @@session.time_zone')->fetchColumn(),
        );
    }

    private function insertUser(string $email): int
    {
        $this->pdo->prepare('INSERT INTO users (name, email, password_hash) VALUES (?, ?, ?)')
            ->execute(['Test', $email, 'hash']);
        return (int) $this->pdo->lastInsertId();
    }

    private function insertListing(int $sellerId, array $override = []): int
    {
        $v = $override + ['category' => self::categoryId('Calculators'), 'price' => 100, 'condition' => 'good'];
        $this->pdo->prepare('INSERT INTO listings (seller_id, category_id, title, description, price, item_condition)
                             VALUES (?, ?, ?, ?, ?, ?)')
            ->execute([$sellerId, $v['category'], 'Title', 'Description', $v['price'], $v['condition']]);
        return (int) $this->pdo->lastInsertId();
    }

    private function sortedByKey(array $values): array
    {
        ksort($values);
        return $values;
    }

    public function testConnectionUsesStrictSqlMode(): void
    {
        $this->assertSame($this->pdo, Database::connection(), 'Only one connection per request');
        $this->assertStringContainsString('STRICT_ALL_TABLES', $this->pdo->query('SELECT @@SESSION.sql_mode')->fetchColumn());
    }

    public function testExactlyTenInnoDbUtf8mb4Tables(): void
    {
        $rows = $this->pdo->query("SELECT TABLE_NAME, ENGINE, TABLE_COLLATION FROM information_schema.TABLES
                                   WHERE TABLE_SCHEMA = DATABASE() ORDER BY TABLE_NAME")->fetchAll();
        $names = array_column($rows, 'TABLE_NAME');
        sort($names);
        $this->assertSame(
            ['categories', 'conversations', 'course_listings', 'courses', 'favorites', 'listing_images', 'listings',
                'messages', 'reports', 'users'],
            $names
        );
        foreach ($rows as $row) {
            $this->assertSame('InnoDB', $row['ENGINE']);
            $this->assertStringStartsWith('utf8mb4', $row['TABLE_COLLATION']);
        }
    }

    public function testForeignKeysHaveTheIntendedDeleteRules(): void
    {
        $rows = $this->pdo->query("SELECT CONSTRAINT_NAME, DELETE_RULE FROM information_schema.REFERENTIAL_CONSTRAINTS
                                   WHERE CONSTRAINT_SCHEMA = DATABASE() ORDER BY CONSTRAINT_NAME")->fetchAll();
        $this->assertSame([
            'fk_conversations_buyer'     => 'CASCADE',
            'fk_conversations_listing'   => 'CASCADE',
            'fk_conversations_seller'    => 'CASCADE',
            'fk_course_listings_course'  => 'CASCADE',
            'fk_course_listings_listing' => 'CASCADE',
            'fk_favorites_listing'       => 'CASCADE',
            'fk_favorites_user'          => 'CASCADE',
            'fk_listing_images_listing'  => 'CASCADE',
            'fk_listings_category'       => 'RESTRICT',
            'fk_listings_seller'         => 'CASCADE',
            'fk_messages_conversation'   => 'CASCADE',
            'fk_messages_sender'         => 'CASCADE',
            'fk_reports_listing'         => 'CASCADE',
            'fk_reports_reporter'        => 'CASCADE',
        ], $this->sortedByKey(array_column($rows, 'DELETE_RULE', 'CONSTRAINT_NAME')));
    }

    public function testSeedDataHas16CategoriesAndSampleCourses(): void
    {
        $this->assertGreaterThanOrEqual(16, (int) $this->pdo->query('SELECT COUNT(*) FROM categories')->fetchColumn());
        $this->assertGreaterThan(0, (int) $this->pdo->query('SELECT COUNT(*) FROM courses')->fetchColumn());
        $this->assertSame(0, (int) $this->pdo->query("SELECT COUNT(*) FROM courses WHERE semester NOT REGEXP '^Semester [1-8]$'")->fetchColumn());
    }

    public function testDefaultsForRoleListingStatusAndReportStatus(): void
    {
        $user = $this->insertUser('defaults' . self::TEST_DOMAIN);
        $listing = $this->insertListing($user);
        $other = $this->insertUser('defaults2' . self::TEST_DOMAIN);
        $this->pdo->exec("INSERT INTO reports (listing_id, reporter_id, reason) VALUES ($listing, $other, 'Reason')");

        $this->assertSame('user', $this->pdo->query("SELECT role FROM users WHERE id = $user")->fetchColumn());
        $this->assertSame('available', $this->pdo->query("SELECT status FROM listings WHERE id = $listing")->fetchColumn());
        $this->assertSame('pending', $this->pdo->query("SELECT status FROM reports WHERE listing_id = $listing")->fetchColumn());
    }

    public function testUniqueConstraintsBlockDuplicates(): void
    {
        $user = $this->insertUser('dup' . self::TEST_DOMAIN);
        $listing = $this->insertListing($user);
        $buyer = $this->insertUser('dup2' . self::TEST_DOMAIN);

        $this->assertSqlError(self::DUPLICATE, fn () => $this->insertUser('dup' . self::TEST_DOMAIN));
        $this->assertSqlError(self::DUPLICATE, fn () => $this->pdo->exec("INSERT INTO categories (name) VALUES ('Calculators')"));

        $this->pdo->exec("INSERT INTO favorites (user_id, listing_id) VALUES ($buyer, $listing)");
        $this->assertSqlError(self::DUPLICATE, fn () => $this->pdo->exec("INSERT INTO favorites (user_id, listing_id) VALUES ($buyer, $listing)"));

        $this->pdo->exec("INSERT INTO reports (listing_id, reporter_id, reason) VALUES ($listing, $buyer, 'First')");
        $this->assertSqlError(self::DUPLICATE, fn () => $this->pdo->exec("INSERT INTO reports (listing_id, reporter_id, reason) VALUES ($listing, $buyer, 'Again')"));

        $this->pdo->exec("INSERT INTO course_listings (course_id, listing_id) VALUES (1, $listing)");
        $this->assertSqlError(self::DUPLICATE, fn () => $this->pdo->exec("INSERT INTO course_listings (course_id, listing_id) VALUES (1, $listing)"));

        // One conversation per buyer and listing
        $this->pdo->exec("INSERT INTO conversations (listing_id, buyer_id, seller_id) VALUES ($listing, $buyer, $user)");
        $this->assertSqlError(self::DUPLICATE, fn () => $this->pdo->exec("INSERT INTO conversations (listing_id, buyer_id, seller_id) VALUES ($listing, $buyer, $user)"));
    }

    public function testInvalidValuesAreRejected(): void
    {
        $user = $this->insertUser('invalid' . self::TEST_DOMAIN);
        $this->assertSqlError(self::BAD_ENUM, fn () => $this->pdo->exec("UPDATE users SET role = 'superadmin' WHERE id = $user"));
        $this->assertSqlError(self::BAD_ENUM, fn () => $this->insertListing($user, ['condition' => 'broken']));
        $this->assertSqlError(self::CHECK_FAILED, fn () => $this->insertListing($user, ['price' => -5]));
        $this->assertSqlError(self::MISSING_PARENT, fn () => $this->insertListing(999999999));
        $this->assertSqlError(self::MISSING_PARENT, fn () => $this->insertListing($user, ['category' => 999999999]));
    }

    public function testCategoryInUseCannotBeDeleted(): void
    {
        $this->insertListing($this->insertUser('catuse' . self::TEST_DOMAIN));
        $this->assertSqlError(self::PARENT_IN_USE, fn () => $this->pdo->exec('DELETE FROM categories WHERE id = ' . self::categoryId('Calculators')));
    }

    public function testDeletingAListingCascadesToItsChildRows(): void
    {
        $seller = $this->insertUser('cs' . self::TEST_DOMAIN);
        $buyer = $this->insertUser('cb' . self::TEST_DOMAIN);
        $l = $this->insertListing($seller);
        $this->pdo->exec("INSERT INTO listing_images (listing_id, file_path) VALUES ($l, 'uploads/listings/cascade-test.webp')");
        $this->pdo->exec("INSERT INTO favorites (user_id, listing_id) VALUES ($buyer, $l)");
        $this->pdo->exec("INSERT INTO reports (listing_id, reporter_id, reason) VALUES ($l, $buyer, 'Test')");
        $this->pdo->exec("INSERT INTO course_listings (course_id, listing_id) VALUES (1, $l)");
        $this->pdo->exec("INSERT INTO conversations (listing_id, buyer_id, seller_id) VALUES ($l, $buyer, $seller)");
        $conversation = (int) $this->pdo->lastInsertId();
        $this->pdo->exec("INSERT INTO messages (conversation_id, sender_id, body) VALUES ($conversation, $buyer, 'Hi')");

        $this->pdo->exec("DELETE FROM listings WHERE id = $l");

        foreach (['listing_images', 'favorites', 'reports', 'course_listings', 'conversations'] as $table) {
            $this->assertSame(0, (int) $this->pdo->query("SELECT COUNT(*) FROM $table WHERE listing_id = $l")->fetchColumn(), $table);
        }
        $this->assertSame(0, (int) $this->pdo->query("SELECT COUNT(*) FROM messages WHERE conversation_id = $conversation")->fetchColumn());
    }

    public function testUpdatedAtChangesAutomatically(): void
    {
        $l = $this->insertListing($this->insertUser('upd' . self::TEST_DOMAIN));
        $this->pdo->exec("UPDATE listings SET updated_at = '2020-01-01 00:00:00' WHERE id = $l");
        $this->pdo->exec("UPDATE listings SET price = 120 WHERE id = $l");
        $this->assertGreaterThan('2020-01-01 00:00:00', $this->pdo->query("SELECT updated_at FROM listings WHERE id = $l")->fetchColumn());
    }

    /**
     * Documents why Database enables strict mode: with XAMPP's default
     * sql_mode an invalid ENUM value is silently stored as ''.
     */
    public function testWithoutStrictModeInvalidEnumIsSilentlyStoredAsEmpty(): void
    {
        $mode = $this->pdo->query('SELECT @@SESSION.sql_mode')->fetchColumn();
        $this->pdo->exec("SET SESSION sql_mode = 'NO_ENGINE_SUBSTITUTION'");
        try {
            $l = $this->insertListing($this->insertUser('nonstrict' . self::TEST_DOMAIN));
            $this->pdo->exec("UPDATE listings SET status = 'deleted' WHERE id = $l");
            $this->assertSame('', $this->pdo->query("SELECT status FROM listings WHERE id = $l")->fetchColumn());
        } finally {
            $this->pdo->exec('SET SESSION sql_mode = ' . $this->pdo->quote($mode));
        }
    }
}
