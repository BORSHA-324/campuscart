<?php

declare(strict_types=1);

/**
 * Data access and rules for listings and their images.
 *
 * Ownership rule: every method a seller can call takes the seller's id and
 * puts it in the SQL WHERE clause, so changing an id in a URL or form can
 * never touch someone else's listing.
 *
 * Status rules:
 *   available -> sold     seller (final, normal edits are then disabled)
 *   available -> hidden   admin, or automatically after 3 reports (see Report)
 *   any       -> any      admin only
 */
class Listing
{
    public const CONDITIONS = [
        'new'      => 'New',
        'like_new' => 'Like New',
        'good'     => 'Good',
        'fair'     => 'Fair',
    ];
    public const STATUSES = ['available', 'sold', 'hidden'];
    public const MAX_IMAGES = 6;

    // Selects a listing with its seller name/email, category name and first image.
    private const SELECT_DETAILS = '
        SELECT l.id, l.seller_id, l.category_id, l.title, l.description, l.price,
               l.item_condition, l.contact_phone, l.status, l.created_at, l.updated_at,
               u.name AS seller_name, u.email AS seller_email,
               c.name AS category_name,
               (SELECT li.file_path FROM listing_images li
                 WHERE li.listing_id = l.id ORDER BY li.id LIMIT 1) AS cover_image
        FROM listings l
        JOIN users u      ON u.id = l.seller_id
        JOIN categories c ON c.id = l.category_id';

    public function __construct(private PDO $pdo)
    {
    }

    /** Hidden listings are only visible to their seller and to administrators. */
    public static function isVisibleTo(array $listing, ?array $user): bool
    {
        if ($listing['status'] !== 'hidden') {
            return true;
        }
        return $user !== null && ((int) $user['id'] === (int) $listing['seller_id'] || $user['role'] === 'admin');
    }

    /** Creates a listing for the given seller and returns its id. */
    public function create(int $sellerId, array $input): int
    {
        $data = $this->validateInput($input);
        $stmt = $this->pdo->prepare(
            'INSERT INTO listings (seller_id, category_id, title, description, price, item_condition, contact_phone)
             VALUES (:seller, :category, :title, :description, :price, :condition, :phone)'
        );
        $stmt->execute(['seller' => $sellerId] + $data);
        return (int) $this->pdo->lastInsertId();
    }

    public function findById(int $id): ?array
    {
        $stmt = $this->pdo->prepare(self::SELECT_DETAILS . ' WHERE l.id = :id');
        $stmt->execute(['id' => $id]);
        return $stmt->fetch() ?: null;
    }

    /** Updates the seller's own listing. Only allowed while it is available. */
    public function update(int $id, int $sellerId, array $input): void
    {
        $this->requireOwnedWithStatus($id, $sellerId, ['available'], 'Sold or hidden listings cannot be edited.');
        $data = $this->validateInput($input);

        $stmt = $this->pdo->prepare(
            "UPDATE listings
             SET category_id = :category, title = :title, description = :description,
                 price = :price, item_condition = :condition, contact_phone = :phone
             WHERE id = :id AND seller_id = :seller AND status = 'available'"
        );
        $stmt->execute($data + ['id' => $id, 'seller' => $sellerId]);
    }

    public function markSold(int $id, int $sellerId): void
    {
        $this->requireOwnedWithStatus($id, $sellerId, ['available'], 'Only available listings can be marked as sold.');
        $this->pdo->prepare(
            "UPDATE listings SET status = 'sold' WHERE id = :id AND seller_id = :seller AND status = 'available'"
        )->execute(['id' => $id, 'seller' => $sellerId]);
    }

    /**
     * Seller deletes their own listing. A hidden listing is under moderation
     * review, so the seller cannot delete it (that would also delete the reports).
     * Returns the image paths so the caller can remove the files.
     */
    public function deleteBySeller(int $id, int $sellerId): array
    {
        $this->requireOwnedWithStatus(
            $id,
            $sellerId,
            ['available', 'sold'],
            'This listing is under review and cannot be deleted right now.'
        );
        $paths = $this->getImagePaths($id);
        $this->pdo->prepare('DELETE FROM listings WHERE id = :id AND seller_id = :seller')
            ->execute(['id' => $id, 'seller' => $sellerId]);
        return $paths;
    }

    /** Admin moderation: set any status. Caller must check the admin role. */
    public function adminSetStatus(int $id, string $status): void
    {
        if (!in_array($status, self::STATUSES, true)) {
            throw new ValidationException(['status' => 'Unknown status.']);
        }
        $stmt = $this->pdo->prepare('UPDATE listings SET status = :status WHERE id = :id');
        $stmt->execute(['status' => $status, 'id' => $id]);
        if ($stmt->rowCount() === 0 && $this->findById($id) === null) {
            throw new ValidationException(['listing' => 'Listing not found.']);
        }
    }

    /** Admin moderation: delete any listing. Returns its image paths. */
    public function adminDelete(int $id): array
    {
        $paths = $this->getImagePaths($id);
        $stmt = $this->pdo->prepare('DELETE FROM listings WHERE id = :id');
        $stmt->execute(['id' => $id]);
        if ($stmt->rowCount() === 0) {
            throw new ValidationException(['listing' => 'Listing not found.']);
        }
        return $paths;
    }

    /** The phone number from the seller's newest listing that has one (pre-fills the Sell form). */
    public function latestPhoneForSeller(int $sellerId): ?string
    {
        $stmt = $this->pdo->prepare(
            'SELECT contact_phone FROM listings
             WHERE seller_id = :seller AND contact_phone IS NOT NULL
             ORDER BY created_at DESC, id DESC LIMIT 1'
        );
        $stmt->execute(['seller' => $sellerId]);
        $phone = $stmt->fetchColumn();
        return $phone === false ? null : (string) $phone;
    }

    /** All listings of one seller, any status (the "My listings" page). */
    public function getBySeller(int $sellerId): array
    {
        $stmt = $this->pdo->prepare(self::SELECT_DETAILS . ' WHERE l.seller_id = :seller ORDER BY l.created_at DESC, l.id DESC');
        $stmt->execute(['seller' => $sellerId]);
        return $stmt->fetchAll();
    }

    /** Newest available listings (homepage). */
    public function getLatestAvailable(int $limit = 8): array
    {
        $stmt = $this->pdo->prepare(self::SELECT_DETAILS . " WHERE l.status = 'available' ORDER BY l.created_at DESC, l.id DESC LIMIT :limit");
        $stmt->bindValue('limit', max(1, min($limit, 50)), PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /** @return array{available:int, sold:int, hidden:int, total:int} */
    public function countByStatus(): array
    {
        $counts = ['available' => 0, 'sold' => 0, 'hidden' => 0];
        foreach ($this->pdo->query('SELECT status, COUNT(*) AS n FROM listings GROUP BY status') as $row) {
            $counts[$row['status']] = (int) $row['n'];
        }
        return $counts + ['total' => array_sum($counts)];
    }

    // ----------------------------------------------------------------- search

    /**
     * Marketplace search: only available listings, with keyword, category,
     * price, condition and course filters, sorted and paginated.
     * Every value from the user is a bound "?" parameter, never part of the SQL text.
     *
     * @return array{items: array, total: int, page: int, pages: int, per_page: int}
     */
    public function search(SearchFilters $filters, int $perPage = 12): array
    {
        $where = ["l.status = 'available'"];
        $params = [];

        // Each keyword must appear in the title, description, category or a linked course.
        foreach ($filters->keywords() as $word) {
            $like = '%' . Course::escapeLike($word) . '%';
            $where[] = '(l.title LIKE ? OR l.description LIKE ? OR c.name LIKE ? OR EXISTS (
                SELECT 1 FROM course_listings cl JOIN courses co ON co.id = cl.course_id
                WHERE cl.listing_id = l.id AND (co.course_code LIKE ? OR co.course_name LIKE ?)))';
            array_push($params, $like, $like, $like, $like, $like);
        }
        if ($filters->category !== null) {
            $where[] = 'l.category_id = ?';
            $params[] = $filters->category;
        }
        if ($filters->minPrice !== null) {
            $where[] = 'l.price >= ?';
            $params[] = $filters->minPrice;
        }
        if ($filters->maxPrice !== null) {
            $where[] = 'l.price <= ?';
            $params[] = $filters->maxPrice;
        }
        if ($filters->condition !== '') {
            $where[] = 'l.item_condition = ?';
            $params[] = $filters->condition;
        }
        // Course matching through the course_listings many-to-many table
        if ($filters->course !== null) {
            $where[] = 'EXISTS (SELECT 1 FROM course_listings cl WHERE cl.listing_id = l.id AND cl.course_id = ?)';
            $params[] = $filters->course;
        }
        if ($filters->department !== '' || $filters->semester !== '') {
            $courseWhere = [];
            if ($filters->department !== '') {
                $courseWhere[] = 'co.department = ?';
                $params[] = $filters->department;
            }
            if ($filters->semester !== '') {
                $courseWhere[] = 'co.semester = ?';
                $params[] = $filters->semester;
            }
            $where[] = 'EXISTS (SELECT 1 FROM course_listings cl JOIN courses co ON co.id = cl.course_id
                        WHERE cl.listing_id = l.id AND ' . implode(' AND ', $courseWhere) . ')';
        }

        $from = ' FROM listings l JOIN users u ON u.id = l.seller_id JOIN categories c ON c.id = l.category_id
                  WHERE ' . implode(' AND ', $where);

        $count = $this->pdo->prepare('SELECT COUNT(*)' . $from);
        $count->execute($params);
        $total = (int) $count->fetchColumn();

        $pages = max(1, (int) ceil($total / $perPage));
        $page = min($filters->page, $pages);

        $order = match ($filters->sort) {
            'price_asc'  => 'l.price ASC, l.id DESC',
            'price_desc' => 'l.price DESC, l.id DESC',
            'newest'     => 'l.created_at DESC, l.id DESC',
            // Relevance uses the FULLTEXT index; title matches rank higher.
            default      => '(l.title LIKE ?) DESC, MATCH(l.title, l.description) AGAINST (?) DESC, l.created_at DESC',
        };
        $orderParams = $filters->sort === 'relevance'
            ? ['%' . Course::escapeLike($filters->q) . '%', $filters->q]
            : [];

        $sql = 'SELECT l.id, l.seller_id, l.title, l.price, l.item_condition, l.status, l.created_at,
                       u.name AS seller_name, c.id AS category_id, c.name AS category_name,
                       (SELECT li.file_path FROM listing_images li WHERE li.listing_id = l.id ORDER BY li.id LIMIT 1) AS cover_image'
            . $from . ' ORDER BY ' . $order . ' LIMIT ' . (int) $perPage . ' OFFSET ' . (int) (($page - 1) * $perPage);

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([...$params, ...$orderParams]);

        return ['items' => $stmt->fetchAll(), 'total' => $total, 'page' => $page, 'pages' => $pages, 'per_page' => $perPage];
    }

    /** Other available listings in the same category (details page). */
    public function getRelated(int $listingId, int $categoryId, int $limit = 4): array
    {
        $stmt = $this->pdo->prepare(self::SELECT_DETAILS . " WHERE l.status = 'available' AND l.category_id = :category AND l.id <> :id
                                     ORDER BY l.created_at DESC LIMIT :limit");
        $stmt->bindValue('category', $categoryId, PDO::PARAM_INT);
        $stmt->bindValue('id', $listingId, PDO::PARAM_INT);
        $stmt->bindValue('limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /**
     * Real CampusCart listings to compare prices with (price advisor):
     * same category, available or sold, newest first. Only title, price,
     * condition and status are returned - no seller information.
     */
    public function getPriceComparables(int $categoryId, int $excludeId = 0, int $limit = 40): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT title, price, item_condition, status FROM listings
             WHERE category_id = :category AND status IN ('available', 'sold') AND id <> :exclude
             ORDER BY created_at DESC LIMIT :limit"
        );
        $stmt->bindValue('category', $categoryId, PDO::PARAM_INT);
        $stmt->bindValue('exclude', $excludeId, PDO::PARAM_INT);
        $stmt->bindValue('limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /** Admin listing table with optional status filter and title search. */
    public function getForAdmin(?string $status, string $q, int $page, int $perPage = 20): array
    {
        $where = [];
        $params = [];
        if ($status !== null && in_array($status, self::STATUSES, true)) {
            $where[] = 'l.status = ?';
            $params[] = $status;
        }
        if ($q !== '') {
            $where[] = '(l.title LIKE ? OR u.name LIKE ? OR u.email LIKE ?)';
            $like = '%' . Course::escapeLike($q) . '%';
            array_push($params, $like, $like, $like);
        }
        $from = ' FROM listings l JOIN users u ON u.id = l.seller_id JOIN categories c ON c.id = l.category_id'
            . ($where ? ' WHERE ' . implode(' AND ', $where) : '');

        $count = $this->pdo->prepare('SELECT COUNT(*)' . $from);
        $count->execute($params);
        $total = (int) $count->fetchColumn();
        $pages = max(1, (int) ceil($total / $perPage));
        $page = max(1, min($page, $pages));

        $stmt = $this->pdo->prepare(
            "SELECT l.id, l.title, l.price, l.status, l.item_condition, l.created_at, u.name AS seller_name, u.email AS seller_email,
                    c.name AS category_name,
                    (SELECT COUNT(*) FROM reports r WHERE r.listing_id = l.id AND r.status = 'pending') AS pending_reports,
                    (SELECT li.file_path FROM listing_images li WHERE li.listing_id = l.id ORDER BY li.id LIMIT 1) AS cover_image"
            . $from . ' ORDER BY l.created_at DESC, l.id DESC LIMIT ' . (int) $perPage . ' OFFSET ' . (int) (($page - 1) * $perPage)
        );
        $stmt->execute($params);
        return ['items' => $stmt->fetchAll(), 'total' => $total, 'page' => $page, 'pages' => $pages];
    }

    /** Listings created per month for the last N months (admin chart). */
    public function countByMonth(int $months = 6): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT DATE_FORMAT(created_at, '%Y-%m') AS month, COUNT(*) AS total
             FROM listings
             WHERE created_at >= DATE_SUB(DATE_FORMAT(CURDATE(), '%Y-%m-01'), INTERVAL :months MONTH)
             GROUP BY month ORDER BY month"
        );
        $stmt->bindValue('months', $months - 1, PDO::PARAM_INT);
        $stmt->execute();
        $found = array_column($stmt->fetchAll(), 'total', 'month');

        $result = [];
        for ($i = $months - 1; $i >= 0; $i--) {
            $key = date('Y-m', strtotime("first day of -$i month"));
            $result[$key] = (int) ($found[$key] ?? 0);
        }
        return $result;
    }

    // ----------------------------------------------------------------- images

    public function getImages(int $listingId): array
    {
        $stmt = $this->pdo->prepare('SELECT id, file_path, created_at FROM listing_images WHERE listing_id = :id ORDER BY id');
        $stmt->execute(['id' => $listingId]);
        return $stmt->fetchAll();
    }

    public function countImages(int $listingId): int
    {
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM listing_images WHERE listing_id = :id');
        $stmt->execute(['id' => $listingId]);
        return (int) $stmt->fetchColumn();
    }

    /**
     * Records an already-saved image file for the seller's own listing.
     * The file itself is validated and saved by the upload code (Phase 5).
     */
    public function addImage(int $listingId, int $sellerId, string $filePath): int
    {
        $this->requireOwnedWithStatus($listingId, $sellerId, ['available'], 'Images can only be changed on available listings.');
        if (!preg_match('#^uploads/listings/[a-f0-9]{32}\.(jpg|png|webp|gif)$#', $filePath)) {
            throw new InvalidArgumentException('Unsafe image path.');
        }
        if ($this->countImages($listingId) >= self::MAX_IMAGES) {
            throw new ValidationException(['images' => 'A listing can have at most ' . self::MAX_IMAGES . ' images.']);
        }
        $this->pdo->prepare('INSERT INTO listing_images (listing_id, file_path) VALUES (:listing, :path)')
            ->execute(['listing' => $listingId, 'path' => $filePath]);
        return (int) $this->pdo->lastInsertId();
    }

    /** Removes one image from the seller's own listing. Returns its file path. */
    public function deleteImage(int $imageId, int $sellerId): string
    {
        // The JOIN checks ownership: the image must belong to a listing of this seller.
        $stmt = $this->pdo->prepare(
            'SELECT li.file_path, l.id AS listing_id
             FROM listing_images li
             JOIN listings l ON l.id = li.listing_id
             WHERE li.id = :image AND l.seller_id = :seller'
        );
        $stmt->execute(['image' => $imageId, 'seller' => $sellerId]);
        $image = $stmt->fetch();
        if ($image === false) {
            throw new ValidationException(['image' => 'Image not found.']);
        }
        $this->requireOwnedWithStatus(
            (int) $image['listing_id'],
            $sellerId,
            ['available'],
            'Images can only be changed on available listings.'
        );

        $this->pdo->prepare('DELETE FROM listing_images WHERE id = :id')->execute(['id' => $imageId]);
        return $image['file_path'];
    }

    // ---------------------------------------------------------------- helpers

    private function getImagePaths(int $listingId): array
    {
        $stmt = $this->pdo->prepare('SELECT file_path FROM listing_images WHERE listing_id = :id');
        $stmt->execute(['id' => $listingId]);
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    /**
     * Throws unless the listing exists, belongs to the seller and has one of
     * the allowed statuses. Someone else's listing is reported as "not found"
     * so the response does not reveal that the id exists.
     */
    private function requireOwnedWithStatus(int $id, int $sellerId, array $allowed, string $statusMessage): void
    {
        $stmt = $this->pdo->prepare('SELECT seller_id, status FROM listings WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        if ($row === false || (int) $row['seller_id'] !== $sellerId) {
            throw new ValidationException(['listing' => 'Listing not found.']);
        }
        if (!in_array($row['status'], $allowed, true)) {
            throw new ValidationException(['listing' => $statusMessage]);
        }
    }

    /** Validates form input and returns values ready for the SQL parameters. */
    public function validateInput(array $input): array
    {
        $categories = new Category($this->pdo);
        return ListingValidator::validate($input, fn (int $id): bool => $categories->exists($id));
    }
}
