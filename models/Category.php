<?php

declare(strict_types=1);

/** Data access and rules for the categories table. */
class Category
{
    /** The core categories shown on the homepage (the Categories page lists all of them). */
    public const HOMEPAGE_FEATURED = ['Books and Textbooks', 'Study Notes and Materials', 'Calculators', 'Lab Equipment',
        'Electronics and Gadgets', 'Computer Accessories', 'Stationery and Supplies', 'Furniture and Dorm Essentials'];

    public function __construct(private PDO $pdo)
    {
    }

    /**
     * Homepage selection: the featured categories first (in database order), then, if
     * one was renamed or removed, the next other categories fill the free places.
     */
    public static function pickForHomepage(array $categories, int $limit = 8): array
    {
        $featured = array_values(array_filter($categories, fn ($c) => in_array($c['name'], self::HOMEPAGE_FEATURED, true)));
        $others = array_values(array_filter($categories, fn ($c) => !in_array($c['name'], self::HOMEPAGE_FEATURED, true)));
        return array_slice(array_merge($featured, $others), 0, $limit);
    }

    public function getAll(): array
    {
        return $this->pdo->query('SELECT id, name FROM categories ORDER BY name')->fetchAll();
    }

    /** Categories with total and available listing counts (homepage, admin, charts). */
    public function getAllWithCounts(): array
    {
        return $this->pdo->query(
            "SELECT c.id, c.name,
                    COUNT(l.id) AS listing_count,
                    COALESCE(SUM(l.status = 'available'), 0) AS available_count
             FROM categories c
             LEFT JOIN listings l ON l.category_id = c.id
             GROUP BY c.id
             ORDER BY c.name"
        )->fetchAll();
    }

    public function findById(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT id, name FROM categories WHERE id = :id');
        $stmt->execute(['id' => $id]);
        return $stmt->fetch() ?: null;
    }

    public function exists(int $id): bool
    {
        return $this->findById($id) !== null;
    }

    public function create(string $name): int
    {
        $name = $this->validateName($name);
        try {
            $this->pdo->prepare('INSERT INTO categories (name) VALUES (:name)')->execute(['name' => $name]);
        } catch (PDOException $e) {
            throw $this->translateDuplicate($e);
        }
        return (int) $this->pdo->lastInsertId();
    }

    public function rename(int $id, string $name): void
    {
        $name = $this->validateName($name);
        if (!$this->exists($id)) {
            throw new ValidationException(['category' => 'Category not found.']);
        }
        try {
            $this->pdo->prepare('UPDATE categories SET name = :name WHERE id = :id')
                ->execute(['name' => $name, 'id' => $id]);
        } catch (PDOException $e) {
            throw $this->translateDuplicate($e);
        }
    }

    /** Deletes a category only when no listing uses it. */
    public function delete(int $id): void
    {
        try {
            $stmt = $this->pdo->prepare('DELETE FROM categories WHERE id = :id');
            $stmt->execute(['id' => $id]);
        } catch (PDOException $e) {
            // 1451 = rows in listings still reference this category (ON DELETE RESTRICT)
            if (($e->errorInfo[1] ?? 0) === 1451) {
                throw new ValidationException([
                    'category' => 'This category still has listings. Move or remove them first.',
                ]);
            }
            throw $e;
        }
        if ($stmt->rowCount() === 0) {
            throw new ValidationException(['category' => 'Category not found.']);
        }
    }

    private function validateName(string $name): string
    {
        $name = trim(preg_replace('/\s+/', ' ', $name));
        $length = mb_strlen($name);
        if ($length < 2 || $length > 80) {
            throw new ValidationException(['name' => 'Category name must be between 2 and 80 characters.']);
        }
        return $name;
    }

    private function translateDuplicate(PDOException $e): Throwable
    {
        if (($e->errorInfo[1] ?? 0) === 1062) {
            return new ValidationException(['name' => 'A category with this name already exists.']);
        }
        return $e;
    }
}
