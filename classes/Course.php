<?php

declare(strict_types=1);

/** Data access for courses and the course_listings link table. */
class Course
{
    public function __construct(private PDO $pdo)
    {
    }

    public function getAll(): array
    {
        return $this->pdo->query(
            'SELECT id, department, semester, course_code, course_name
             FROM courses ORDER BY department, semester, course_code'
        )->fetchAll();
    }

    /** @return string[] */
    public function getDepartments(): array
    {
        return $this->pdo->query('SELECT DISTINCT department FROM courses ORDER BY department')
            ->fetchAll(PDO::FETCH_COLUMN);
    }

    /** @return string[] e.g. ['Semester 1', 'Semester 2', ...] in numeric order */
    public function getSemesters(): array
    {
        return $this->pdo->query(
            'SELECT DISTINCT semester FROM courses ORDER BY CAST(SUBSTRING(semester, 10) AS UNSIGNED), semester'
        )->fetchAll(PDO::FETCH_COLUMN);
    }

    public function findById(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, department, semester, course_code, course_name FROM courses WHERE id = :id'
        );
        $stmt->execute(['id' => $id]);
        return $stmt->fetch() ?: null;
    }

    /** Finds courses by code, name, department or semester text. */
    public function search(string $term, int $limit = 20): array
    {
        $term = trim($term);
        if ($term === '') {
            return [];
        }
        $like = '%' . self::escapeLike($term) . '%';
        $stmt = $this->pdo->prepare(
            'SELECT id, department, semester, course_code, course_name
             FROM courses
             WHERE course_code LIKE :t1 OR course_name LIKE :t2
                OR department LIKE :t3 OR semester LIKE :t4
             ORDER BY course_code
             LIMIT :limit'
        );
        $stmt->bindValue('t1', $like);
        $stmt->bindValue('t2', $like);
        $stmt->bindValue('t3', $like);
        $stmt->bindValue('t4', $like);
        $stmt->bindValue('limit', max(1, min($limit, 100)), PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /** Courses linked to one listing. */
    public function getForListing(int $listingId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT c.id, c.department, c.semester, c.course_code, c.course_name
             FROM course_listings cl
             JOIN courses c ON c.id = cl.course_id
             WHERE cl.listing_id = :id
             ORDER BY c.course_code'
        );
        $stmt->execute(['id' => $listingId]);
        return $stmt->fetchAll();
    }

    /**
     * Replaces the course links of a listing with the given course ids.
     * Unknown ids are ignored. Runs in a transaction so the listing is never
     * left half-updated.
     *
     * @param int[] $courseIds
     */
    public function setForListing(int $listingId, array $courseIds): void
    {
        $courseIds = array_values(array_unique(array_filter(array_map('intval', $courseIds), fn ($id) => $id > 0)));
        if (count($courseIds) > 10) {
            throw new ValidationException(['courses' => 'A listing can be linked to at most 10 courses.']);
        }

        $ownTransaction = !$this->pdo->inTransaction();
        if ($ownTransaction) {
            $this->pdo->beginTransaction();
        }
        try {
            $this->pdo->prepare('DELETE FROM course_listings WHERE listing_id = :id')
                ->execute(['id' => $listingId]);

            // INSERT ... SELECT only inserts ids that really exist in courses.
            $insert = $this->pdo->prepare(
                'INSERT INTO course_listings (course_id, listing_id)
                 SELECT id, :listing FROM courses WHERE id = :course'
            );
            foreach ($courseIds as $courseId) {
                $insert->execute(['listing' => $listingId, 'course' => $courseId]);
            }

            if ($ownTransaction) {
                $this->pdo->commit();
            }
        } catch (Throwable $e) {
            if ($ownTransaction && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /** Escapes % and _ so user text is matched literally inside LIKE. */
    public static function escapeLike(string $text): string
    {
        return addcslashes($text, '\\%_');
    }
}
