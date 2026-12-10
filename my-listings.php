<?php

declare(strict_types=1);

require __DIR__ . '/includes/app.php';

$user = Auth::requireLogin();
$all = (new Listing(Database::connection()))->getBySeller((int) $user['id']);

$tabs = ['all' => 'All', 'available' => 'Available', 'sold' => 'Sold', 'hidden' => 'Hidden'];
$tab = array_key_exists($_GET['status'] ?? '', $tabs) ? $_GET['status'] : 'all';
$counts = ['all' => count($all)];
foreach (Listing::STATUSES as $s) {
    $counts[$s] = count(array_filter($all, fn ($l) => $l['status'] === $s));
}
$shown = $tab === 'all' ? $all : array_values(array_filter($all, fn ($l) => $l['status'] === $tab));

$pageTitle = 'My listings';
require __DIR__ . '/views/layouts/header.php';
?>
<main id="main" class="container pb-5">
    <div class="page-header d-flex flex-wrap justify-content-between align-items-end gap-3">
        <div>
            <h1>My listings</h1>
            <p class="text-muted mb-0">Manage what you are selling.</p>
        </div>
        <a href="<?= e(url('sell.php')) ?>" class="btn btn-primary"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i>New listing</a>
    </div>

    <ul class="nav nav-pills-soft gap-1 mb-3">
        <?php foreach ($tabs as $key => $label) : ?>
            <li class="nav-item">
                <a class="nav-link<?= $tab === $key ? ' active' : '' ?>" href="<?= e(url('my-listings.php', ['status' => $key === 'all' ? null : $key])) ?>"<?= $tab === $key ? ' aria-current="page"' : '' ?>>
                    <?= e($label) ?> <span class="text-muted">(<?= $counts[$key] ?>)</span>
                </a>
            </li>
        <?php endforeach; ?>
    </ul>

    <?php if (!$shown) : ?>
        <div class="surface empty-state mx-auto">
            <div class="empty-state-icon"><i class="bi bi-box-seam" aria-hidden="true"></i></div>
            <h2 class="h5"><?= $tab === 'all' ? 'You have not listed anything yet' : 'No ' . strtolower($tabs[$tab]) . ' listings' ?></h2>
            <p class="text-muted">Old textbooks, a spare calculator, lab gear… someone needs it.</p>
            <a href="<?= e(url('sell.php')) ?>" class="btn btn-primary">Sell an item</a>
        </div>
    <?php else : ?>
        <div class="surface" data-testid="my-listings">
            <?php foreach ($shown as $item) : ?>
                <div class="listing-row" data-testid="my-listing-row" data-listing-id="<?= (int) $item['id'] ?>">
                    <img class="listing-row-thumb" src="<?= e(image_url($item['cover_image'])) ?>" alt="" width="72" height="72" loading="lazy">
                    <div class="listing-row-main">
                        <a class="listing-row-title d-block text-decoration-none text-reset" href="<?= e(url('listing.php', ['id' => $item['id']])) ?>"><?= e($item['title']) ?></a>
                        <div class="small text-muted d-flex flex-wrap gap-2 align-items-center mt-1">
                            <strong class="text-body"><?= e(format_price($item['price'])) ?></strong>
                            <span>·</span><span><?= e($item['category_name']) ?></span>
                            <span>·</span><span><?= e(time_ago($item['created_at'])) ?></span>
                            <?= status_badge($item['status']) ?>
                        </div>
                        <?php if ($item['status'] === 'hidden') : ?>
                            <div class="small text-warning-emphasis mt-1"><i class="bi bi-info-circle me-1" aria-hidden="true"></i>Hidden while an administrator reviews reports.</div>
                        <?php endif; ?>
                    </div>
                    <div class="listing-row-actions d-flex gap-2 flex-wrap">
                        <?php if ($item['status'] === 'available') : ?>
                            <a href="<?= e(url('edit-listing.php', ['id' => $item['id']])) ?>" class="btn btn-light btn-sm"><i class="bi bi-pencil me-1" aria-hidden="true"></i>Edit</a>
                            <form method="post" action="<?= e(url('listing-action.php')) ?>" data-confirm="Mark &quot;<?= e($item['title']) ?>&quot; as sold? You will not be able to edit it afterwards." data-confirm-button="Mark as sold">
                                <?= csrf_field() ?>
                                <input type="hidden" name="listing_id" value="<?= (int) $item['id'] ?>">
                                <input type="hidden" name="action" value="sold">
                                <button type="submit" class="btn btn-light btn-sm" data-testid="row-mark-sold"><i class="bi bi-bag-check me-1" aria-hidden="true"></i>Mark sold</button>
                            </form>
                        <?php endif; ?>
                        <?php if ($item['status'] !== 'hidden') : ?>
                            <form method="post" action="<?= e(url('listing-action.php')) ?>" data-confirm="Delete &quot;<?= e($item['title']) ?>&quot; permanently? Its photos are deleted too. This cannot be undone." data-confirm-button="Delete">
                                <?= csrf_field() ?>
                                <input type="hidden" name="listing_id" value="<?= (int) $item['id'] ?>">
                                <input type="hidden" name="action" value="delete">
                                <button type="submit" class="btn btn-outline-danger btn-sm" data-testid="row-delete"><i class="bi bi-trash me-1" aria-hidden="true"></i>Delete</button>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</main>
<?php require __DIR__ . '/views/layouts/footer.php'; ?>
