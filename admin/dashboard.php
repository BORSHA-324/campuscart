<?php

declare(strict_types=1);

require __DIR__ . '/../includes/app.php';

Auth::requireAdmin(); // checked on the server for every admin page

$pdo = Database::connection();
$stats = (new AdminController($pdo, ImageUploader::default()))->dashboardStats();
$flagged = (new Report($pdo))->getFlaggedListings();
$recent = (new Listing($pdo))->getForAdmin(null, '', 1, 6)['items'];

// Chart data comes straight from the database (passed as JSON, read by admin.js).
$chartData = [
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

// [label, value, icon, tone (CSS class kpi-icon-<tone> in app.css), link]
$kpis = [
    ['Total users', $stats['users'], 'people', 'neutral', 'admin/users.php'],
    ['Total listings', $stats['listings']['total'], 'grid', 'neutral', 'admin/listings.php'],
    ['Available', $stats['listings']['available'], 'check-circle', 'dark', 'admin/listings.php?status=available'],
    ['Sold', $stats['listings']['sold'], 'bag-check', 'muted', 'admin/listings.php?status=sold'],
    ['Hidden', $stats['listings']['hidden'], 'eye-slash', 'accent', 'admin/listings.php?status=hidden'],
    ['Pending reports', $stats['pending_reports'], 'flag', 'alert', 'admin/reports.php'],
];

$pageTitle = 'Dashboard';
$adminPage = 'dashboard';
$pageScripts = ['vendor/chart.js/chart.umd.min.js'];
require __DIR__ . '/../includes/admin-header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-4">
    <div>
        <h1 class="h3 mb-1">Dashboard</h1>
        <p class="text-muted mb-0">Live numbers from the CampusCart database.</p>
    </div>
    <a href="<?= e(url('admin/exports.php')) ?>" class="btn btn-light btn-sm"><i class="bi bi-download me-1" aria-hidden="true"></i>Export data</a>
</div>

<div class="row g-3 mb-4" data-testid="kpis">
    <?php foreach ($kpis as [$label, $value, $icon, $tone, $link]) : ?>
        <div class="col-6 col-md-4 col-xl-2">
            <a class="kpi text-decoration-none text-reset" href="<?= e(url($link)) ?>">
                <span class="kpi-icon kpi-icon-<?= $tone ?>"><i class="bi bi-<?= $icon ?>" aria-hidden="true"></i></span>
                <span><span class="kpi-value d-block"><?= number_format((int) $value) ?></span><span class="kpi-label"><?= e($label) ?></span></span>
            </a>
        </div>
    <?php endforeach; ?>
</div>

<?php if ($flagged) : ?>
    <div class="notice notice-warning mb-4">
        <i class="bi bi-exclamation-triangle" aria-hidden="true"></i>
        <div><strong><?= count($flagged) ?> listing<?= count($flagged) === 1 ? ' was' : 's were' ?> hidden automatically</strong> after three reports and need<?= count($flagged) === 1 ? 's' : '' ?> your decision.
            <a href="<?= e(url('admin/reports.php')) ?>">Review now</a></div>
    </div>
<?php endif; ?>

<script type="application/json" id="chartData"><?= json_encode($chartData, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>

<div class="row g-4 mb-4">
    <div class="col-xl-8">
        <div class="surface p-3 p-md-4 h-100">
            <h2 class="h6 mb-3">Listings by category</h2>
            <div class="chart-box"><canvas id="categoryChart" role="img" aria-label="Bar chart of listings per category"></canvas></div>
        </div>
    </div>
    <div class="col-xl-4">
        <div class="surface p-3 p-md-4 h-100">
            <h2 class="h6 mb-3">Available vs sold vs hidden</h2>
            <div class="chart-box"><canvas id="statusChart" role="img" aria-label="Doughnut chart of listing statuses"></canvas></div>
        </div>
    </div>
</div>

<div class="row g-4">
    <div class="col-xl-5">
        <div class="surface p-3 p-md-4 h-100">
            <h2 class="h6 mb-3">New listings per month</h2>
            <div class="chart-box" style="height: 240px"><canvas id="monthChart" role="img" aria-label="Line chart of new listings in the last six months"></canvas></div>
        </div>
    </div>
    <div class="col-xl-7">
        <div class="surface h-100">
            <div class="d-flex justify-content-between align-items-center p-3 p-md-4 pb-2">
                <h2 class="h6 mb-0">Latest listings</h2>
                <a href="<?= e(url('admin/listings.php')) ?>" class="small">View all</a>
            </div>
            <?php if (!$recent) : ?>
                <p class="text-muted px-4 pb-4 mb-0">No listings yet.</p>
            <?php else : ?>
                <div class="table-responsive">
                    <table class="table table-app">
                        <thead><tr><th scope="col">Item</th><th scope="col">Seller</th><th scope="col">Price</th><th scope="col">Status</th></tr></thead>
                        <tbody>
                        <?php foreach ($recent as $item) : ?>
                            <tr>
                                <td><a href="<?= e(url('listing.php', ['id' => $item['id']])) ?>"><?= e(mb_strimwidth($item['title'], 0, 40, '…')) ?></a></td>
                                <td class="text-muted"><?= e($item['seller_name']) ?></td>
                                <td><?= e(format_price($item['price'])) ?></td>
                                <td><?= status_badge($item['status']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php require __DIR__ . '/../includes/admin-footer.php'; ?>
