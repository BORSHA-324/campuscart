<?php

declare(strict_types=1);

/** Data access for the favorites table (composite key user_id + listing_id). */
class Favorite
{
    public const ADDED       = 'added';
    public const ALREADY     = 'already';
    public const UNAVAILABLE = 'unavailable';

    public function __construct(private PDO $pdo)
    {
    }

    /**
     * Adds a favorite. Returns ADDED, ALREADY (was already a favorite) or
     * UNAVAILABLE (listing does not exist, is sold or is hidden).
     */
    public function add(int $userId, int $listingId): string
    {
        try {
            // INSERT ... SELECT inserts nothing unless the listing is available,
            // so the status check and the insert happen in one statement.
            $stmt = $this->pdo->prepare(
                "INSERT INTO favorites (user_id, listing_id)
                 SELECT :user, id FROM listings WHERE id = :listing AND status = 'available'"
            );
            $stmt->execute(['user' => $userId, 'listing' => $listingId]);
        } catch (PDOException $e) {
            if (($e->errorInfo[1] ?? 0) === 1062) {
                return self::ALREADY; // composite primary key blocked the duplicate
            }
            throw $e;
        }
        return $stmt->rowCount() === 1 ? self::ADDED : self::UNAVAILABLE;
    }

    /** Returns true if a favorite was removed. */
    public function remove(int $userId, int $listingId): bool
    {
        $stmt = $this->pdo->prepare('DELETE FROM favorites WHERE user_id = :user AND listing_id = :listing');
        $stmt->execute(['user' => $userId, 'listing' => $listingId]);
        return $stmt->rowCount() === 1;
    }

    public function isFavorite(int $userId, int $listingId): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM favorites WHERE user_id = :user AND listing_id = :listing');
        $stmt->execute(['user' => $userId, 'listing' => $listingId]);
        return $stmt->fetchColumn() !== false;
    }

    /** How many users saved this listing (shown to the seller). */
    public function countForListing(int $listingId): int
    {
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM favorites WHERE listing_id = :id');
        $stmt->execute(['id' => $listingId]);
        return (int) $stmt->fetchColumn();
    }

    /**
     * Which of the given listing ids the user has favorited (to colour the
     * heart buttons on a page of product cards with a single query).
     *
     * @param int[] $listingIds
     * @return int[]
     */
    public function favoriteIdsAmong(int $userId, array $listingIds): array
    {
        $listingIds = array_values(array_unique(array_map('intval', $listingIds)));
        if (!$listingIds) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($listingIds), '?'));
        $stmt = $this->pdo->prepare(
            "SELECT listing_id FROM favorites WHERE user_id = ? AND listing_id IN ($placeholders)"
        );
        $stmt->execute([$userId, ...$listingIds]);
        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    /**
     * The user's favorites, newest first. Listings that became sold stay in the
     * list (shown as sold); hidden listings are left out.
     */
    public function getForUser(int $userId): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT l.id, l.title, l.price, l.item_condition, l.status, l.created_at,
                    c.name AS category_name, u.name AS seller_name, f.created_at AS favorited_at,
                    (SELECT li.file_path FROM listing_images li
                      WHERE li.listing_id = l.id ORDER BY li.id LIMIT 1) AS cover_image
             FROM favorites f
             JOIN listings l   ON l.id = f.listing_id
             JOIN categories c ON c.id = l.category_id
             JOIN users u      ON u.id = l.seller_id
             WHERE f.user_id = :user AND l.status <> 'hidden'
             ORDER BY f.created_at DESC"
        );
        $stmt->execute(['user' => $userId]);
        return $stmt->fetchAll();
    }
}
