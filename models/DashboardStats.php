<?php

declare(strict_types=1);

/** Numbers for the admin dashboard cards and charts - all real database values. */
class DashboardStats
{
    private User $users;
    private Listing $listings;
    private Report $reports;

    public function __construct(private PDO $pdo)
    {
        $this->users = new User($pdo);
        $this->listings = new Listing($pdo);
        $this->reports = new Report($pdo);
    }

    public function collect(): array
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
