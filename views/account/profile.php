<?php

/*
 * Profile page. Variables: $user, $nameValue, $nameErrors, $passwordErrors, $googleErrors,
 * $google (button data, or null when not shown), $googleEnabled (Client ID set in .env),
 * $statusCounts, $favoriteCount, $recentListings
 */

?>
<main id="main" class="container pb-5">
    <div class="page-header d-flex align-items-center gap-3">
        <?php if ($googleEnabled && $user['profile_picture'] !== null) : ?>
            <img class="avatar avatar-lg avatar-photo" src="<?= e($user['profile_picture']) ?>" alt="" referrerpolicy="no-referrer" width="72" height="72">
        <?php else : ?>
            <span class="avatar avatar-lg" aria-hidden="true"><?= e(initials($user['name'])) ?></span>
        <?php endif; ?>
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
                        <input type="text" class="form-control<?= field_class($nameErrors, 'name') ?>" id="name" name="name" value="<?= e($nameValue) ?>" required maxlength="100" autocomplete="name">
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
                <?php if ($user['has_password']) : ?>
                <h2 class="h5 mb-3">Change password</h2>
                <form method="post" action="<?= e(url('profile.php')) ?>" novalidate>
                    <?= csrf_field() ?>
                    <input type="hidden" name="form" value="password">
                    <div class="mb-3">
                        <label for="current_password" class="form-label">Current password</label>
                        <input type="password" class="form-control<?= field_class($passwordErrors, 'current_password') ?>" id="current_password" name="current_password" required autocomplete="current-password">
                        <?= field_error($passwordErrors, 'current_password') ?>
                    </div>
                <?php else : ?>
                <h2 class="h5 mb-3">Set a password</h2>
                <p class="text-muted small">You signed up with Google. Set a password to also log in with your email, or to disconnect Google later.</p>
                <form method="post" action="<?= e(url('profile.php')) ?>" novalidate data-testid="set-password-form">
                    <?= csrf_field() ?>
                    <input type="hidden" name="form" value="set-password">
                <?php endif; ?>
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
                    <?php if ($user['has_password']) : ?>
                    <button type="submit" class="btn btn-primary" data-loading-text="Changing…">Change password</button>
                    <?php else : ?>
                    <button type="submit" class="btn btn-primary" data-loading-text="Saving…">Set password</button>
                    <?php endif; ?>
                </form>
            </div>
        </div>
        <?php if ($googleEnabled || $user['google_linked']) : ?>
        <div class="col-12">
            <div class="surface surface-pad" data-testid="google-settings">
                <h2 class="h5 mb-2"><i class="bi bi-google" aria-hidden="true"></i> Google sign-in</h2>
                <?php if (isset($googleErrors['google'])) : ?>
                    <div class="alert alert-danger" role="alert"><?= e($googleErrors['google']) ?></div>
                <?php endif; ?>
                <?php if ($user['google_linked']) : ?>
                    <p class="mb-3">Your Google account is connected. You can log in with <strong>Continue with Google</strong>.</p>
                    <?php if ($user['has_password']) : ?>
                        <form method="post" action="<?= e(url('profile.php')) ?>" class="m-0">
                            <?= csrf_field() ?>
                            <input type="hidden" name="form" value="google-unlink">
                            <button type="submit" class="btn btn-outline-danger" data-loading-text="Disconnecting…">Disconnect Google</button>
                        </form>
                    <?php else : ?>
                        <p class="text-muted small mb-0">To disconnect Google, first set a password above, so you can still log in.</p>
                    <?php endif; ?>
                <?php elseif ($user['role'] === 'admin') : ?>
                    <p class="text-muted mb-0">Google sign-in is not available for administrator accounts. Administrators always log in with their email and password.</p>
                <?php elseif ($google !== null) : ?>
                    <p class="mb-3">Connect your Google account to log in with one click. Your CampusCart email and password stay the same.</p>
                    <div class="google-auth-narrow">
                        <?php View::render('partials/google-button', ['google' => $google, 'divider' => 'none']); ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>
    </div>

    <div class="surface surface-pad mt-4">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h2 class="h5 mb-0">Your recent listings</h2>
            <a href="<?= e(url('my-listings.php')) ?>" class="btn btn-link btn-sm text-decoration-none">Manage all</a>
        </div>
        <?php if (!$recentListings) : ?>
            <p class="text-muted mb-0">You have no listings yet. <a href="<?= e(url('sell.php')) ?>">Sell your first item</a>.</p>
        <?php else : ?>
            <div class="table-responsive">
                <table class="table table-app">
                    <thead><tr><th scope="col">Item</th><th scope="col">Price</th><th scope="col">Status</th><th scope="col">Listed</th></tr></thead>
                    <tbody>
                    <?php foreach ($recentListings as $item) : ?>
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
