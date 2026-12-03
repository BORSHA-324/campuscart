<?php

declare(strict_types=1);

/**
 * Administrator actions. Every admin page checks the role with
 * Auth::requireAdmin() before calling these methods; this class adds the
 * rules about what an admin may do (e.g. not delete their own account).
 */
class AdminController
{
    private User $users;
    private Listing $listings;
    private Report $reports;

    public function __construct(private PDO $pdo, private ImageUploader $uploader)
    {
        $this->users = new User($pdo);
        $this->listings = new Listing($pdo);
        $this->reports = new Report($pdo);
    }

    public function setUserRole(int $adminId, int $userId, string $role): void
    {
        if ($adminId === $userId && $role !== 'admin') {
            throw new ValidationException(['role' => 'You cannot remove your own administrator role.']);
        }
        $this->users->setRole($userId, $role);
    }

    public function deleteUser(int $adminId, int $userId): void
    {
        if ($adminId === $userId) {
            throw new ValidationException(['user' => 'You cannot delete your own account here.']);
        }
        $paths = $this->users->delete($userId);
        $this->uploader->deleteFiles($paths);
    }

    public function setListingStatus(int $listingId, string $status): void
    {
        $this->listings->adminSetStatus($listingId, $status);
    }

    public function deleteListing(int $listingId): void
    {
        $this->uploader->deleteFiles($this->listings->adminDelete($listingId));
    }

    /**
     * Final decision on a reported listing:
     *  restore      -> listing available again, pending reports dismissed
     *  keep_hidden  -> listing stays hidden, pending reports marked reviewed
     *  delete       -> listing (and its reports) deleted
     */
    public function resolveListing(int $listingId, string $decision): string
    {
        $listing = $this->listings->findById($listingId);
        if ($listing === null) {
            throw new ValidationException(['listing' => 'Listing not found.']);
        }

        switch ($decision) {
            case 'restore':
                $this->pdo->beginTransaction();
                try {
                    $this->reports->closePendingForListing($listingId, 'dismissed');
                    $this->listings->adminSetStatus($listingId, 'available');
                    $this->pdo->commit();
                } catch (Throwable $e) {
                    $this->pdo->rollBack();
                    throw $e;
                }
                return 'Listing restored and its reports dismissed.';
            case 'keep_hidden':
                $this->pdo->beginTransaction();
                try {
                    $this->reports->closePendingForListing($listingId, 'reviewed');
                    $this->listings->adminSetStatus($listingId, 'hidden');
                    $this->pdo->commit();
                } catch (Throwable $e) {
                    $this->pdo->rollBack();
                    throw $e;
                }
                return 'Listing kept hidden and its reports marked as reviewed.';
            case 'delete':
                $this->deleteListing($listingId);
                return 'Listing deleted.';
            default:
                throw new ValidationException(['decision' => 'Unknown decision.']);
        }
    }

    public function setReportStatus(int $reportId, string $status): void
    {
        $this->reports->setStatus($reportId, $status);
    }

    /** Numbers for the dashboard cards and charts - all real database values. */
    public function dashboardStats(): array
    {
        $counts = $this->listings->countByStatus();
        $categories = (new Category($this->pdo))->getAllWithCounts();
        usort($categories, fn ($a, $b) => (int) $b['listing_count'] <=> (int) $a['listing_count']);

        return [
            'users'           => $this->users->count(),
            'admins'          => $this->users->countAdmins(),
            'listings'        => $counts,
            'pending_reports' => $this->reports->countPending(),
            'flagged'         => count($this->reports->getFlaggedListings()),
            'categories'      => $categories,
            'by_month'        => $this->listings->countByMonth(6),
            'favorites'       => (int) $this->pdo->query('SELECT COUNT(*) FROM favorites')->fetchColumn(),
        ];
    }
}
