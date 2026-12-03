<?php

declare(strict_types=1);

/** admin/ (index) and admin/dashboard.php (show). The numbers come from DashboardStats. */
final class AdminDashboardController extends Controller
{
    /** admin/ -> the dashboard (admins only). */
    public function index(): void
    {
        $this->requireAdmin();
        $this->redirect('admin/dashboard.php');
    }

    public function show(): void
    {
        $this->requireAdmin(); // checked on the server for every admin page

        $pdo = Database::connection();
        $stats = (new DashboardStats($pdo))->collect();

        $this->adminPage('admin/dashboard', [
            'stats'     => $stats,
            'kpis'      => self::kpis($stats),
            'chartData' => self::chartData($stats),
            'flagged'   => (new Report($pdo))->getFlaggedListings(),
            'recent'    => (new Listing($pdo))->getForAdmin(null, '', 1, 6)['items'],
        ], [
            'pageTitle'   => 'Dashboard',
            'adminPage'   => 'dashboard',
            'pageScripts' => ['vendor/chart.js/chart.umd.min.js'],
        ]);
    }

    /** [label, value, icon, tone (CSS class kpi-icon-<tone> in app.css), link] */
    private static function kpis(array $stats): array
    {
        return [
            ['Total users', $stats['users'], 'people', 'neutral', 'admin/users.php'],
            ['Total listings', $stats['listings']['total'], 'grid', 'neutral', 'admin/listings.php'],
            ['Available', $stats['listings']['available'], 'check-circle', 'dark', 'admin/listings.php?status=available'],
            ['Sold', $stats['listings']['sold'], 'bag-check', 'muted', 'admin/listings.php?status=sold'],
            ['Hidden', $stats['listings']['hidden'], 'eye-slash', 'accent', 'admin/listings.php?status=hidden'],
            ['Pending reports', $stats['pending_reports'], 'flag', 'alert', 'admin/reports.php'],
        ];
    }

    /** Chart data straight from the database (passed as JSON, read by admin.js). */
    private static function chartData(array $stats): array
    {
        return [
            'categories' => [
                'labels' => array_column($stats['categories'], 'name'),
                'values' => array_map('intval', array_column($stats['categories'], 'listing_count')),
            ],
            'status' => [
                'labels' => ['Available', 'Sold', 'Hidden'],
                'values' => [$stats['listings']['available'], $stats['listings']['sold'], $stats['listings']['hidden']],
            ],
            'months' => [
                'labels' => array_map(fn ($m) => date('M Y', strtotime($m . '-01')), array_keys($stats['by_month'])),
                'values' => array_values($stats['by_month']),
            ],
        ];
    }
}
