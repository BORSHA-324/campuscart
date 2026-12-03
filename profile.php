<?php

declare(strict_types=1);

require __DIR__ . '/includes/app.php';

$user = Auth::requireLogin();
$pdo = Database::connection();
$nameErrors = [];
$passwordErrors = [];

if (is_post()) {
    require_csrf();
    $controller = new ProfileService($pdo);
    try {
        if (($_POST['form'] ?? '') === 'name') {
            $controller->updateName((int) $user['id'], $_POST);
            Flash::set('success', 'Your name was updated.');
        } elseif (($_POST['form'] ?? '') === 'password') {
            $controller->changePassword((int) $user['id'], $_POST);
            Flash::set('success', 'Your password was changed.');
        }
        redirect('profile.php');
    } catch (ValidationException $e) {
        if (($_POST['form'] ?? '') === 'name') {
            $nameErrors = $e->getErrors();
        } else {
            $passwordErrors = $e->getErrors();
        }
    }
}

$myListings = (new Listing($pdo))->getBySeller((int) $user['id']);
$statusCounts = array_count_values(array_column($myListings, 'status'));
$favoriteCount = count((new Favorite($pdo))->getForUser((int) $user['id']));

$pageTitle = 'Your profile';
require __DIR__ . '/views/layouts/header.php';
?>
<main id="main" class="container pb-5">
    <div class="page-header d-flex align-items-center gap-3">
        <span class="avatar avatar-lg" aria-hidden="true"><?= e(initials($user['name'])) ?></span>
        <div>
            <h1 class="mb-0" data-testid="profile-name"><?= e($user['name']) ?></h1>
            <p class="text-muted mb-0"><?= e($user['email']) ?> · member since <?= e(format_date($user['created_at'])) ?>
                <?php if ($user['role'] === 'admin') :
                    ?> · <span class="badge text-bg-primary">Administrator</span><?php
                endif; ?></p>
        </div>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-6 col-md-3"><a class="stat-tile d-block text-decoration-none text-reset" href="<?= e(url('my-listings.php', ['status' => 'available'])) ?>"><div class="stat-value"><?= (int) ($statusCounts['available'] ?? 0) ?></div><div class="stat-label">Available listings</div></a></div>
        <div class="col-6 col-md-3"><a class="stat-tile d-block text-decoration-none text-reset" href="<?= e(url('my-listings.php', ['status' => 'sold'])) ?>"><div class="stat-value"><?= (int) ($statusCounts['sold'] ?? 0) ?></div><div class="stat-label">Sold</div></a></div>
        <div class="col-6 col-md-3"><a class="stat-tile d-block text-decoration-none text-reset" href="<?= e(url('my-listings.php', ['status' => 'hidden'])) ?>"><div class="stat-value"><?= (int) ($statusCounts['hidden'] ?? 0) ?></div><div class="stat-label">Hidden for review</div></a></div>
        <div class="col-6 col-md-3"><a class="stat-tile d-block text-decoration-none text-reset" href="<?= e(url('favorites.php')) ?>"><div class="stat-value"><?= $favoriteCount ?></div><div class="stat-label">Favorites</div></a></div>
    </div>

    <div class="row g-4">
        <div class="col-lg-6">
            <div class="surface surface-pad h-100">
                <h2 class="h5 mb-3">Account details</h2>
                <form method="post" action="<?= e(url('profile.php')) ?>" novalidate>
                    <?= csrf_field() ?>
                    <input type="hidden" name="form" value="name">
                    <div class="mb-3">
                        <label for="name" class="form-label">Name</label>
                        <input type="text" class="form-control<?= field_class($nameErrors, 'name') ?>" id="name" name="name" value="<?= e($_POST['name'] ?? $user['name']) ?>" required maxlength="100" autocomplete="name">
                        <?= field_error($nameErrors, 'name') ?>
                    </div>
                    <div class="mb-3">
                        <label for="emailShown" class="form-label">Email</label>
                        <input type="email" class="form-control" id="emailShown" value="<?= e($user['email']) ?>" readonly aria-describedby="emailHelp">
                        <div class="form-text" id="emailHelp">Your email is your login and the way buyers contact you. It is only shown to logged-in students, on your available listings.</div>
                    </div>
                    <button type="submit" class="btn btn-primary" data-loading-text="Saving…">Save name</button>
                </form>
            </div>
        </div>
        <div class="col-lg-6">
            <div class="surface surface-pad h-100">
                <h2 class="h5 mb-3">Change password</h2>
                <form method="post" action="<?= e(url('profile.php')) ?>" novalidate>
                    <?= csrf_field() ?>
                    <input type="hidden" name="form" value="password">
                    <div class="mb-3">
                        <label for="current_password" class="form-label">Current password</label>
                        <input type="password" class="form-control<?= field_class($passwordErrors, 'current_password') ?>" id="current_password" name="current_password" required autocomplete="current-password">
                        <?= field_error($passwordErrors, 'current_password') ?>
                    </div>
                    <div class="mb-3">
                        <label for="new_password" class="form-label">New password</label>
                        <input type="password" class="form-control<?= field_class($passwordErrors, 'new_password') ?>" id="new_password" name="new_password" required minlength="8" maxlength="72" autocomplete="new-password">
                        <?= field_error($passwordErrors, 'new_password') ?>
                    </div>
                    <div class="mb-3">
                        <label for="new_password_confirm" class="form-label">Confirm new password</label>
                        <input type="password" class="form-control<?= field_class($passwordErrors, 'new_password_confirm') ?>" id="new_password_confirm" name="new_password_confirm" required autocomplete="new-password">
                        <?= field_error($passwordErrors, 'new_password_confirm') ?>
                    </div>
                    <button type="submit" class="btn btn-primary" data-loading-text="Changing…">Change password</button>
                </form>
            </div>
        </div>
    </div>

    <div class="surface surface-pad mt-4">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h2 class="h5 mb-0">Your recent listings</h2>
            <a href="<?= e(url('my-listings.php')) ?>" class="btn btn-link btn-sm text-decoration-none">Manage all</a>
        </div>
        <?php if (!$myListings) : ?>
            <p class="text-muted mb-0">You have no listings yet. <a href="<?= e(url('sell.php')) ?>">Sell your first item</a>.</p>
        <?php else : ?>
            <div class="table-responsive">
                <table class="table table-app">
                    <thead><tr><th scope="col">Item</th><th scope="col">Price</th><th scope="col">Status</th><th scope="col">Listed</th></tr></thead>
                    <tbody>
                    <?php foreach (array_slice($myListings, 0, 5) as $item) : ?>
                        <tr>
                            <td><a href="<?= e(url('listing.php', ['id' => $item['id']])) ?>"><?= e($item['title']) ?></a></td>
                            <td><?= e(format_price($item['price'])) ?></td>
                            <td><?= status_badge($item['status']) ?></td>
                            <td class="text-muted"><?= e(time_ago($item['created_at'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</main>
<?php require __DIR__ . '/views/layouts/footer.php'; ?>
