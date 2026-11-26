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
               l.item_condition, l.status, l.created_at, l.updated_at,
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

    /** Creates a listing for the given seller and returns its id. */
    public function create(int $sellerId, array $input): int
    {
        $data = $this->validate($input);
        $stmt = $this->pdo->prepare(
            'INSERT INTO listings (seller_id, category_id, title, description, price, item_condition)
             VALUES (:seller, :category, :title, :description, :price, :condition)'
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
        $data = $this->validate($input);

        $stmt = $this->pdo->prepare(
            "UPDATE listings
             SET category_id = :category, title = :title, description = :description,
                 price = :price, item_condition = :condition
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
        $this->requireOwnedWithStatus($id, $sellerId, ['available', 'sold'],
            'This listing is under review and cannot be deleted right now.');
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
        $this->requireOwnedWithStatus((int) $image['listing_id'], $sellerId, ['available'],
            'Images can only be changed on available listings.');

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
    private function validate(array $input): array
    {
        $errors = [];

        $title = trim((string) ($input['title'] ?? ''));
        if (mb_strlen($title) < 5 || mb_strlen($title) > 150) {
            $errors['title'] = 'Title must be between 5 and 150 characters.';
        }

        $description = trim((string) ($input['description'] ?? ''));
        if (mb_strlen($description) < 20 || mb_strlen($description) > 5000) {
            $errors['description'] = 'Description must be between 20 and 5000 characters.';
        }

        $price = trim((string) ($input['price'] ?? ''));
        if (!preg_match('/^\d{1,7}(\.\d{1,2})?$/', $price)) {
            $errors['price'] = 'Enter a price from 0 to 9,999,999 with at most two decimals.';
        }

        $condition = (string) ($input['item_condition'] ?? '');
        if (!array_key_exists($condition, self::CONDITIONS)) {
            $errors['item_condition'] = 'Please choose a condition.';
        }

        $categoryId = filter_var($input['category_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($categoryId === false || !(new Category($this->pdo))->exists($categoryId)) {
            $errors['category_id'] = 'Please choose a category.';
        }

        if ($errors) {
            throw new ValidationException($errors);
        }

        return [
            'category'    => $categoryId,
            'title'       => $title,
            'description' => $description,
            'price'       => $price,
            'condition'   => $condition,
        ];
    }
}
