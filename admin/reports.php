<?php

declare(strict_types=1);

require __DIR__ . '/../includes/app.php';

Auth::requireAdmin();
$pdo = Database::connection();
$reports = new Report($pdo);

$filter = in_array($_GET['status'] ?? '', Report::STATUSES, true) ? $_GET['status'] : 'pending';

if (is_post()) {
    require_csrf();
    $controller = new Moderation($pdo, ImageUploader::default());
    try {
        if (isset($_POST['decision'])) {
            $message = $controller->resolveListing(int_param($_POST, 'listing_id') ?? 0, (string) $_POST['decision']);
            Flash::set('success', $message);
        } else {
            $controller->setReportStatus(int_param($_POST, 'report_id') ?? 0, (string) ($_POST['status'] ?? ''));
            Flash::set('success', 'Report updated.');
        }
    } catch (ValidationException $e) {
        Flash::set('error', $e->getMessage());
    }
    redirect('admin/reports.php', ['status' => $filter === 'pending' ? null : $filter]);
}

$flagged = $reports->getFlaggedListings();
$list = $reports->getAll($filter);
$aiEnabled = AIService::fromEnv()->isConfigured();

$pageTitle = 'Reports';
$adminPage = 'reports';
require __DIR__ . '/../views/layouts/admin-header.php';
?>
<h1 class="h3 mb-1">Reports and moderation</h1>
<p class="text-muted">Listings reported by three different students are hidden automatically. You make the final decision; sellers are never banned automatically.</p>

<section class="mb-5" aria-labelledby="flaggedTitle">
    <h2 class="h5 mb-3" id="flaggedTitle">Hidden listings waiting for a decision <span class="badge text-bg-warning"><?= count($flagged) ?></span></h2>
    <?php if (!$flagged) : ?>
        <div class="surface p-4 text-muted" data-testid="no-flagged"><i class="bi bi-check2-circle text-success me-1" aria-hidden="true"></i>Nothing waiting. Great!</div>
    <?php endif; ?>
    <div class="d-grid gap-3" data-testid="flagged-list">
        <?php foreach ($flagged as $item) :
            $itemReports = $reports->getForListing((int) $item['id']); ?>
            <div class="surface p-3 p-md-4" data-testid="flagged-item" data-listing-id="<?= (int) $item['id'] ?>">
                <div class="d-flex flex-wrap justify-content-between gap-3">
                    <div class="min-w-0">
                        <a class="fw-semibold fs-6" href="<?= e(url('listing.php', ['id' => $item['id']])) ?>"><?= e($item['title']) ?></a>
                        <div class="small text-muted">Seller: <?= e($item['seller_name']) ?> · <?= (int) $item['pending_reports'] ?> pending reports · first reported <?= e(time_ago($item['first_reported_at'])) ?></div>
                    </div>
                    <div class="d-flex gap-2 flex-wrap align-items-start">
                        <?php if ($aiEnabled) : ?>
                            <button type="button" class="btn btn-ai btn-sm" data-ai-check="<?= (int) $item['id'] ?>"><i class="bi bi-stars me-1" aria-hidden="true"></i>AI safety check</button>
                        <?php endif; ?>
                        <form method="post" data-confirm="Restore this listing to the marketplace and dismiss its reports?" data-confirm-button="Restore">
                            <?= csrf_field() ?><input type="hidden" name="listing_id" value="<?= (int) $item['id'] ?>"><input type="hidden" name="decision" value="restore">
                            <button class="btn btn-success btn-sm" type="submit" data-testid="decision-restore">Restore</button>
                        </form>
                        <form method="post">
                            <?= csrf_field() ?><input type="hidden" name="listing_id" value="<?= (int) $item['id'] ?>"><input type="hidden" name="decision" value="keep_hidden">
                            <button class="btn btn-light btn-sm" type="submit" data-testid="decision-keep">Keep hidden</button>
                        </form>
                        <form method="post" data-confirm="Delete this listing permanently? This cannot be undone." data-confirm-button="Delete">
                            <?= csrf_field() ?><input type="hidden" name="listing_id" value="<?= (int) $item['id'] ?>"><input type="hidden" name="decision" value="delete">
                            <button class="btn btn-outline-danger btn-sm" type="submit" data-testid="decision-delete">Delete</button>
                        </form>
                    </div>
                </div>
                <ul class="list-unstyled small mt-3 mb-0 d-grid gap-1">
                    <?php foreach ($itemReports as $r) : ?>
                        <li><i class="bi bi-flag me-1 text-danger" aria-hidden="true"></i><strong><?= e($r['reporter_name']) ?>:</strong> <?= e($r['reason']) ?> <span class="text-muted">· <?= e(time_ago($r['created_at'])) ?> · <?= e($r['status']) ?></span></li>
                    <?php endforeach; ?>
                </ul>
                <div class="ai-check-result small mt-3" hidden></div>
            </div>
        <?php endforeach; ?>
    </div>
</section>

<section aria-labelledby="allTitle">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <h2 class="h5 mb-0" id="allTitle">All reports</h2>
        <ul class="nav nav-pills-soft gap-1">
            <?php foreach (Report::STATUSES as $s) : ?>
                <li class="nav-item"><a class="nav-link<?= $filter === $s ? ' active' : '' ?>" href="<?= e(url('admin/reports.php', ['status' => $s === 'pending' ? null : $s])) ?>"><?= ucfirst($s) ?></a></li>
            <?php endforeach; ?>
        </ul>
    </div>
    <div class="surface">
        <div class="table-responsive">
            <table class="table table-app" data-testid="reports-table">
                <thead><tr><th scope="col">Listing</th><th scope="col">Reason</th><th scope="col">Reporter</th><th scope="col">Listing status</th><th scope="col">Date</th><th scope="col" class="text-end">Action</th></tr></thead>
                <tbody>
                <?php foreach ($list as $r) : ?>
                    <tr>
                        <td><a href="<?= e(url('listing.php', ['id' => $r['listing_id']])) ?>"><?= e(mb_strimwidth($r['listing_title'], 0, 40, '…')) ?></a><div class="small text-muted">by <?= e($r['seller_name']) ?></div></td>
                        <td class="small" style="max-width: 22rem"><?= e($r['reason']) ?></td>
                        <td class="small"><?= e($r['reporter_name']) ?></td>
                        <td><?= status_badge($r['listing_status']) ?></td>
                        <td class="small text-muted"><?= e(format_date($r['created_at'])) ?></td>
                        <td class="text-end">
                            <?php if ($r['status'] === 'pending') : ?>
                                <div class="d-inline-flex gap-1">
                                    <form method="post"><?= csrf_field() ?><input type="hidden" name="report_id" value="<?= (int) $r['id'] ?>"><input type="hidden" name="status" value="reviewed"><button class="btn btn-light btn-sm" type="submit">Mark reviewed</button></form>
                                    <form method="post"><?= csrf_field() ?><input type="hidden" name="report_id" value="<?= (int) $r['id'] ?>"><input type="hidden" name="status" value="dismissed"><button class="btn btn-light btn-sm" type="submit" data-testid="dismiss-report">Dismiss</button></form>
                                </div>
                            <?php else : ?>
                                <?= status_badge($r['status']) ?>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$list) :
                    ?><tr><td colspan="6" class="text-center text-muted py-4">No <?= e($filter) ?> reports.</td></tr><?php
                endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</section>
<?php require __DIR__ . '/../views/layouts/admin-footer.php'; ?>
