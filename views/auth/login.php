<?php

/* Login form. Variables: $errors, $email, $next, $google (null = no Google button), $pendingGoogleEmail */

?>
<main id="main" class="container auth-wrap">
    <div class="surface surface-pad auth-card">
        <h1 class="h3 mb-1">Welcome back</h1>
        <p class="text-muted mb-4">New to CampusCart? <a href="<?= e(url('signup.php')) ?>">Create an account</a></p>

        <?php if (isset($errors['form'])) : ?>
            <div class="alert alert-danger" role="alert" data-testid="login-error"><?= e($errors['form']) ?></div>
        <?php endif; ?>

        <?php if ($pendingGoogleEmail !== null) : ?>
            <div class="alert alert-info" role="status" data-testid="google-link-pending">
                <p class="mb-2"><i class="bi bi-link-45deg" aria-hidden="true"></i>
                    <strong><?= e($pendingGoogleEmail) ?></strong> already has a CampusCart account.
                    Log in with your password below to connect your Google account to it.</p>
                <form method="post" action="<?= e(url('login.php')) ?>" class="m-0">
                    <?= csrf_field() ?>
                    <input type="hidden" name="google_cancel" value="1">
                    <button type="submit" class="btn btn-link btn-sm p-0">Don't connect Google</button>
                </form>
            </div>
        <?php elseif ($google !== null) : ?>
            <?php View::render('partials/google-button', ['google' => $google]); ?>
        <?php endif; ?>

        <form method="post" action="<?= e(url('login.php')) ?>" novalidate data-testid="login-form">
            <?= csrf_field() ?>
            <input type="hidden" name="next" value="<?= e($next) ?>">
            <div class="mb-3">
                <label for="email" class="form-label">Email</label>
                <input type="email" class="form-control" id="email" name="email" value="<?= e($email) ?>"
                       required autocomplete="email" autofocus>
            </div>
            <div class="mb-4">
                <label for="password" class="form-label">Password</label>
                <div class="input-group">
                    <input type="password" class="form-control" id="password" name="password" required autocomplete="current-password">
                    <button class="btn btn-light password-toggle" type="button" data-toggle-password="password" aria-label="Show password"><i class="bi bi-eye" aria-hidden="true"></i></button>
                </div>
            </div>
            <button type="submit" class="btn btn-primary w-100 py-2" data-loading-text="Logging in…">Log in</button>
        </form>
    </div>
</main>
