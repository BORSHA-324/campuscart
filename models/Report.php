<?php

declare(strict_types=1);

/**
 * Listing reports and the automatic three-report rule.
 *
 * When three different users have pending reports on the same listing, the
 * listing is hidden automatically and waits for an admin. Nothing else is
 * automatic: the seller is never banned and the listing is never deleted
 * by this rule.
 */
class Report
{
    public const AUTO_HIDE_THRESHOLD = 3;
    public const STATUSES = ['pending', 'reviewed', 'dismissed'];
    /** Ready-made reasons offered in the report pop-up (students can also write their own). */
    public const REASONS = [
        'Looks like a scam or fake item',
        'Prohibited or unsafe item',
        'Wrong category or misleading information',
        'Offensive or inappropriate content',
    ];

    public function __construct(private PDO $pdo)
    {
    }

    /**
     * Files a report. Returns ['hidden' => true] when this report caused the
     * listing to be hidden automatically.
     *
     * Concurrency: the listing row is locked with SELECT ... FOR UPDATE, so if
     * several users report the same listing at the same moment their
     * transactions run one after another. Each one therefore counts the
     * reports of the others, and the third report always triggers the hide.
     */
    public function create(int $listingId, int $reporterId, string $reason): array
    {
        $reason = self::cleanReason($reason);

        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare('SELECT seller_id, status FROM listings WHERE id = :id FOR UPDATE');
            $stmt->execute(['id' => $listingId]);
            $listing = $stmt->fetch();

            if ($listing === false) {
                throw new ValidationException(['listing' => 'Listing not found.']);
            }
            if ((int) $listing['seller_id'] === $reporterId) {
                throw new ValidationException(['listing' => 'You cannot report your own listing.']);
            }
            if ($listing['status'] === 'hidden') {
                throw new ValidationException(['listing' => 'This listing is already under review.']);
            }

            try {
                $this->pdo->prepare(
                    'INSERT INTO reports (listing_id, reporter_id, reason) VALUES (:listing, :reporter, :reason)'
                )->execute(['listing' => $listingId, 'reporter' => $reporterId, 'reason' => $reason]);
            } catch (PDOException $e) {
                if (($e->errorInfo[1] ?? 0) === 1062) { // UNIQUE (listing_id, reporter_id)
                    throw new ValidationException(['listing' => 'You have already reported this listing.']);
                }
                throw $e;
            }

            // A locking read always sees the latest committed rows.
            $stmt = $this->pdo->prepare(
                "SELECT COUNT(*) FROM reports WHERE listing_id = :id AND status = 'pending' LOCK IN SHARE MODE"
            );
            $stmt->execute(['id' => $listingId]);
            $pending = (int) $stmt->fetchColumn();

            $hidden = false;
            if ($pending >= self::AUTO_HIDE_THRESHOLD) {
                $this->pdo->prepare("UPDATE listings SET status = 'hidden' WHERE id = :id")
                    ->execute(['id' => $listingId]);
                $hidden = true;
            }

            $this->pdo->commit();
            return ['hidden' => $hidden];
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /** Collapses whitespace and checks the length (5-255). Pure, no database. */
    public static function cleanReason(string $reason): string
    {
        $reason = trim((string) preg_replace('/\s+/u', ' ', $reason));
        if (mb_strlen($reason) < 5 || mb_strlen($reason) > 255) {
            throw new ValidationException(['reason' => 'Please describe the problem in 5 to 255 characters.']);
        }
        return $reason;
    }

    public function hasReported(int $listingId, int $userId): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM reports WHERE listing_id = :listing AND reporter_id = :user');
        $stmt->execute(['listing' => $listingId, 'user' => $userId]);
        return $stmt->fetchColumn() !== false;
    }

    /** All reports, any status (admin exports page). */
    public function count(): int
    {
        return (int) $this->pdo->query('SELECT COUNT(*) FROM reports')->fetchColumn();
    }

    public function countPending(): int
    {
        return (int) $this->pdo->query("SELECT COUNT(*) FROM reports WHERE status = 'pending'")->fetchColumn();
    }

    /** All reports for the admin page, optionally filtered by status. */
    public function getAll(?string $status = null): array
    {
        $sql = 'SELECT r.id, r.listing_id, r.reason, r.status, r.created_at,
                       l.title AS listing_title, l.status AS listing_status,
                       reporter.name AS reporter_name, seller.name AS seller_name
                FROM reports r
                JOIN listings l      ON l.id = r.listing_id
                JOIN users reporter  ON reporter.id = r.reporter_id
                JOIN users seller    ON seller.id = l.seller_id';
        $params = [];
        if ($status !== null) {
            if (!in_array($status, self::STATUSES, true)) {
                throw new ValidationException(['status' => 'Unknown report status.']);
            }
            $sql .= ' WHERE r.status = :status';
            $params['status'] = $status;
        }
        $stmt = $this->pdo->prepare($sql . ' ORDER BY r.created_at DESC, r.id DESC');
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /** All reports of one listing (admin review page). */
    public function getForListing(int $listingId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT r.id, r.reason, r.status, r.created_at, u.name AS reporter_name
             FROM reports r
             JOIN users u ON u.id = r.reporter_id
             WHERE r.listing_id = :id
             ORDER BY r.created_at, r.id'
        );
        $stmt->execute(['id' => $listingId]);
        return $stmt->fetchAll();
    }

    /**
     * Listings waiting for an admin decision: hidden listings that still have
     * pending reports (this is what "flagged for review" means; no extra table).
     */
    public function getFlaggedListings(): array
    {
        return $this->pdo->query(
            "SELECT l.id, l.title, l.status, u.name AS seller_name,
                    COUNT(r.id) AS pending_reports, MIN(r.created_at) AS first_reported_at
             FROM listings l
             JOIN reports r ON r.listing_id = l.id AND r.status = 'pending'
             JOIN users u   ON u.id = l.seller_id
             WHERE l.status = 'hidden'
             GROUP BY l.id
             ORDER BY first_reported_at"
        )->fetchAll();
    }

    /** Admin marks one report as reviewed or dismissed. */
    public function setStatus(int $reportId, string $status): void
    {
        if (!in_array($status, ['reviewed', 'dismissed'], true)) {
            throw new ValidationException(['status' => 'Unknown report status.']);
        }
        $stmt = $this->pdo->prepare('UPDATE reports SET status = :status WHERE id = :id');
        $stmt->execute(['status' => $status, 'id' => $reportId]);
        if ($stmt->rowCount() === 0 && !$this->exists($reportId)) {
            throw new ValidationException(['report' => 'Report not found.']);
        }
    }

    /**
     * Admin closes all pending reports of a listing at once, e.g. after deciding
     * to restore it (dismissed) or to keep it hidden (reviewed).
     * Returns how many reports were closed.
     */
    public function closePendingForListing(int $listingId, string $status): int
    {
        if (!in_array($status, ['reviewed', 'dismissed'], true)) {
            throw new ValidationException(['status' => 'Unknown report status.']);
        }
        $stmt = $this->pdo->prepare(
            "UPDATE reports SET status = :status WHERE listing_id = :id AND status = 'pending'"
        );
        $stmt->execute(['status' => $status, 'id' => $listingId]);
        return $stmt->rowCount();
    }

    private function exists(int $reportId): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM reports WHERE id = :id');
        $stmt->execute(['id' => $reportId]);
        return $stmt->fetchColumn() !== false;
    }
}
