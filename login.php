<?php

declare(strict_types=1);

require __DIR__ . '/includes/app.php';

$next = safe_next($_GET['next'] ?? $_POST['next'] ?? null);

if (Auth::check()) {
    redirect($next);
}

$errors = [];
$email = '';

if (is_post()) {
    require_csrf();
    $email = (string) ($_POST['email'] ?? '');
    try {
        $controller = new AuthService(Database::connection(), RateLimiter::default(), client_ip());
        $user = $controller->login($_POST);
        Flash::set('success', 'Welcome back, ' . $user['name'] . '!');
        redirect($next);
    } catch (ValidationException $e) {
        $errors = $e->getErrors();
    }
}

$pageTitle = 'Log in';
$pageDescription = 'Log in to CampusCart to sell items, save favorites and contact sellers.';
require __DIR__ . '/views/layouts/header.php';
?>
<main id="main" class="container auth-wrap">
    <div class="surface surface-pad auth-card">
        <h1 class="h3 mb-1">Welcome back</h1>
        <p class="text-muted mb-4">New to CampusCart? <a href="<?= e(url('signup.php')) ?>">Create an account</a></p>

        <?php if (isset($errors['form'])) : ?>
            <div class="alert alert-danger" role="alert" data-testid="login-error"><?= e($errors['form']) ?></div>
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
<?php require __DIR__ . '/views/layouts/footer.php'; ?>
