<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * Base class for tests that use the real MySQL database.
 *
 * Every user created through createUser() has an email ending in
 * @phpunit.test. After each test those users are deleted, and the database
 * removes their listings, favorites and reports through ON DELETE CASCADE,
 * so the real data is never touched.
 */
abstract class IntegrationTestCase extends TestCase
{
    protected const TEST_DOMAIN = '@phpunit.test';
    protected const TEST_CATEGORY_PREFIX = 'ZZ PHPUnit';
    protected const PASSWORD = 'correct-horse-1';

    protected PDO $pdo;
    private static int $counter = 0;

    protected function setUp(): void
    {
        try {
            $this->pdo = Database::connection();
        } catch (RuntimeException $e) {
            // Locally a stopped MySQL just skips these tests; in CI it must be a visible failure.
            if (getenv('CI') !== false) {
                $this->fail('Database not reachable in CI: ' . $e->getMessage());
            }
            $this->markTestSkipped('MySQL is not running: ' . $e->getMessage());
        }
    }

    protected function tearDown(): void
    {
        if (isset($this->pdo)) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            $this->pdo->prepare('DELETE FROM users WHERE email LIKE ?')->execute(['%' . self::TEST_DOMAIN]);
            $this->pdo->prepare('DELETE FROM categories WHERE name LIKE ?')->execute([self::TEST_CATEGORY_PREFIX . '%']);
        }
    }

    /** Registers a test user and returns its id. */
    protected function createUser(string $label = 'user'): int
    {
        return (new User($this->pdo))->register("Test $label", $this->uniqueEmail($label), self::PASSWORD);
    }

    protected function uniqueEmail(string $label = 'user'): string
    {
        self::$counter++;
        return $label . self::$counter . '-' . bin2hex(random_bytes(3)) . self::TEST_DOMAIN;
    }

    protected static function listingInput(array $overrides = []): array
    {
        return $overrides + [
            'title'          => 'Casio fx-991EX calculator',
            'description'    => 'Used for two semesters, all buttons work, cover included.',
            'price'          => '1200.50',
            'item_condition' => 'like_new',
            'category_id'    => self::categoryId('Calculators'),
        ];
    }

    protected function createListing(?int $sellerId = null, array $overrides = []): int
    {
        return (new Listing($this->pdo))->create($sellerId ?? $this->createUser('seller'), self::listingInput($overrides));
    }

    protected static function categoryId(string $name): int
    {
        $stmt = Database::connection()->prepare('SELECT id FROM categories WHERE name = ?');
        $stmt->execute([$name]);
        return (int) $stmt->fetchColumn();
    }

    protected static function randomImagePath(string $extension = 'webp'): string
    {
        return 'uploads/listings/' . bin2hex(random_bytes(16)) . '.' . $extension;
    }

    /** Asserts that $action throws a ValidationException with an error for $field. */
    protected function assertValidationError(string $field, callable $action): void
    {
        try {
            $action();
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($field, $e->getErrors(), 'Errors: ' . json_encode($e->getErrors()));
            return;
        }
        $this->fail("Expected a ValidationException for '$field'");
    }

    /** Asserts that $action fails with this MySQL error number. */
    protected function assertSqlError(int $errorNumber, callable $action): void
    {
        try {
            $action();
        } catch (PDOException $e) {
            $this->assertSame($errorNumber, (int) ($e->errorInfo[1] ?? 0), $e->getMessage());
            return;
        }
        $this->fail("Expected SQL error $errorNumber");
    }
}
