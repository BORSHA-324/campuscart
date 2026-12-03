<?php

declare(strict_types=1);

require __DIR__ . '/../includes/app.php';

Auth::requireAdmin();
$pdo = Database::connection();

$status = in_array($_GET['status'] ?? '', Listing::STATUSES, true) ? $_GET['status'] : null;
$q = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 100);
$page = int_param($_GET, 'page') ?? 1;

if (is_post()) {
    require_csrf();
    $controller = new Moderation($pdo, ImageUploader::default());
    $listingId = int_param($_POST, 'listing_id') ?? 0;
    try {
        $action = (string) ($_POST['action'] ?? '');
        if ($action === 'delete') {
            $controller->deleteListing($listingId);
            Flash::set('success', 'Listing deleted.');
        } else {
            $controller->setListingStatus($listingId, $action);
            Flash::set('success', 'Listing status changed to ' . $action . '.');
        }
    } catch (ValidationException $e) {
        Flash::set('error', $e->getMessage());
    }
    redirect('admin/listings.php', ['status' => $status, 'q' => $q, 'page' => $page > 1 ? $page : null]);
}

$result = (new Listing($pdo))->getForAdmin($status, $q, $page);
$aiEnabled = AIService::fromEnv()->isConfigured();

$pageTitle = 'Listings';
$adminPage = 'listings';
require __DIR__ . '/../views/layouts/admin-header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-3">
    <div><h1 class="h3 mb-1">Listings</h1><p class="text-muted mb-0"><?= number_format($result['total']) ?> listing<?= $result['total'] === 1 ? '' : 's' ?></p></div>
    <form class="d-flex gap-2 flex-wrap" method="get" role="search">
        <label for="status" class="visually-hidden">Status</label>
        <select class="form-select form-select-sm w-auto" id="status" name="status">
            <option value="">All statuses</option>
            <?php foreach (Listing::STATUSES as $s) :
                ?><option value="<?= $s ?>"<?= $status === $s ? ' selected' : '' ?>><?= ucfirst($s) ?></option><?php
            endforeach; ?>
        </select>
        <label for="q" class="visually-hidden">Search</label>
        <input type="search" class="form-control form-control-sm w-auto" id="q" name="q" value="<?= e($q) ?>" placeholder="Title or seller">
        <button class="btn btn-sm btn-primary" type="submit">Filter</button>
    </form>
</div>

<?php if (!$aiEnabled) : ?>
    <p class="small text-muted"><i class="bi bi-info-circle me-1" aria-hidden="true"></i>The AI safety check is unavailable because no Gemini API key is configured.</p>
<?php endif; ?>

<div class="surface">
    <div class="table-responsive">
        <table class="table table-app" data-testid="admin-listings">
            <thead><tr><th scope="col">Listing</th><th scope="col">Seller</th><th scope="col">Price</th><th scope="col">Status</th><th scope="col">Reports</th><th scope="col" class="text-end">Moderation</th></tr></thead>
            <tbody>
            <?php foreach ($result['items'] as $item) : ?>
                <tr data-listing-id="<?= (int) $item['id'] ?>">
                    <td>
                        <div class="d-flex align-items-center gap-2">
                            <img class="table-thumb" src="<?= e(image_url($item['cover_image'])) ?>" alt="" width="44" height="44" loading="lazy">
                            <div class="min-w-0">
                                <a class="fw-semibold" href="<?= e(url('listing.php', ['id' => $item['id']])) ?>"><?= e(mb_strimwidth($item['title'], 0, 50, '…')) ?></a>
                                <div class="small text-muted"><?= e($item['category_name']) ?> · <?= e(condition_label($item['item_condition'])) ?> · <?= e(time_ago($item['created_at'])) ?></div>
                            </div>
                        </div>
                        <div class="ai-check-result small mt-2" hidden></div>
                    </td>
                    <td class="small"><?= e($item['seller_name']) ?><div class="text-muted"><?= e($item['seller_email']) ?></div></td>
                    <td><?= e(format_price($item['price'])) ?></td>
                    <td><?= status_badge($item['status']) ?></td>
                    <td><?= (int) $item['pending_reports'] > 0 ? '<span class="badge text-bg-danger">' . (int) $item['pending_reports'] . ' pending</span>' : '<span class="text-muted">–</span>' ?></td>
                    <td class="text-end">
                        <div class="d-inline-flex gap-1 flex-wrap justify-content-end">
                            <?php if ($aiEnabled) : ?>
                                <button type="button" class="btn btn-ai btn-sm" data-ai-check="<?= (int) $item['id'] ?>" title="AI safety check (advice only)"><i class="bi bi-stars" aria-hidden="true"></i><span class="visually-hidden">AI safety check</span></button>
                            <?php endif; ?>
                            <form method="post" class="d-inline-flex gap-1">
                                <?= csrf_field() ?>
                                <input type="hidden" name="listing_id" value="<?= (int) $item['id'] ?>">
                                <label class="visually-hidden" for="st<?= (int) $item['id'] ?>">New status</label>
                                <select class="form-select form-select-sm w-auto" name="action" id="st<?= (int) $item['id'] ?>">
                                    <?php foreach (Listing::STATUSES as $s) :
                                        ?><option value="<?= $s ?>"<?= $item['status'] === $s ? ' selected' : '' ?>><?= ucfirst($s) ?></option><?php
                                    endforeach; ?>
                                </select>
                                <button class="btn btn-light btn-sm" type="submit">Set</button>
                            </form>
                            <form method="post" data-confirm="Delete &quot;<?= e($item['title']) ?>&quot; permanently, including its photos and reports?" data-confirm-button="Delete">
                                <?= csrf_field() ?>
                                <input type="hidden" name="listing_id" value="<?= (int) $item['id'] ?>">
                                <input type="hidden" name="action" value="delete">
                                <button class="btn btn-outline-danger btn-sm" type="submit" aria-label="Delete listing"><i class="bi bi-trash" aria-hidden="true"></i></button>
                            </form>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$result['items']) :
                ?><tr><td colspan="6" class="text-center text-muted py-4">No listings found.</td></tr><?php
            endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php
View::render('partials/pagination', [
    'page'      => $result['page'],
    'pages'     => $result['pages'],
    'baseQuery' => array_filter(['status' => $status, 'q' => $q]),
    'pagePath'  => 'admin/listings.php',
]);
require __DIR__ . '/../views/layouts/admin-footer.php';
