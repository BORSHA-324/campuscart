<?php

declare(strict_types=1);

require __DIR__ . '/includes/app.php';

if (Auth::check()) {
    redirect('index.php');
}

$errors = [];
$values = ['name' => '', 'email' => ''];

if (is_post()) {
    require_csrf();
    $values = ['name' => (string) ($_POST['name'] ?? ''), 'email' => (string) ($_POST['email'] ?? '')];
    try {
        $controller = new AuthService(Database::connection(), RateLimiter::default(), client_ip());
        $user = $controller->register($_POST);
        Flash::set('success', 'Welcome to CampusCart, ' . $user['name'] . '! Your account is ready.');
        redirect('index.php');
    } catch (ValidationException $e) {
        $errors = $e->getErrors();
    }
}

$pageTitle = 'Create an account';
$pageDescription = 'Create a free CampusCart account to buy and sell second-hand study essentials.';
require __DIR__ . '/views/layouts/header.php';
?>
<main id="main" class="container auth-wrap">
    <div class="row g-4 w-100 align-items-stretch justify-content-center mx-0">
        <div class="col-lg-5 d-none d-lg-block">
            <div class="auth-side">
                <span class="eyebrow text-white-50"><i class="bi bi-mortarboard" aria-hidden="true"></i>For students</span>
                <h2 class="h3 mt-2">Join your campus marketplace</h2>
                <ul class="list-unstyled mt-4 d-grid gap-3">
                    <li class="d-flex gap-2"><i class="bi bi-check-circle-fill text-white" aria-hidden="true"></i>List an item in a minute, with up to 6 photos.</li>
                    <li class="d-flex gap-2"><i class="bi bi-check-circle-fill text-white" aria-hidden="true"></i>Find books and notes matched to your courses.</li>
                    <li class="d-flex gap-2"><i class="bi bi-check-circle-fill text-white" aria-hidden="true"></i>Save favorites and contact sellers by email.</li>
                </ul>
            </div>
        </div>
        <div class="col-lg-5">
            <div class="surface surface-pad auth-card">
                <h1 class="h3 mb-1">Create your account</h1>
                <p class="text-muted mb-4">Already have one? <a href="<?= e(url('login.php')) ?>">Log in</a></p>

                <?php if (isset($errors['form'])) : ?>
                    <div class="alert alert-danger" role="alert"><?= e($errors['form']) ?></div>
                <?php endif; ?>

                <form method="post" action="<?= e(url('signup.php')) ?>" novalidate data-testid="signup-form">
                    <?= csrf_field() ?>
                    <div class="mb-3">
                        <label for="name" class="form-label required">Full name</label>
                        <input type="text" class="form-control<?= field_class($errors, 'name') ?>" id="name" name="name"
                               value="<?= old($values, 'name') ?>" required minlength="2" maxlength="100" autocomplete="name"
                               <?= isset($errors['name']) ? 'aria-describedby="name-error" aria-invalid="true"' : '' ?>>
                        <?= field_error($errors, 'name') ?>
                    </div>
                    <div class="mb-3">
                        <label for="email" class="form-label required">Email</label>
                        <input type="email" class="form-control<?= field_class($errors, 'email') ?>" id="email" name="email"
                               value="<?= old($values, 'email') ?>" required maxlength="150" autocomplete="email"
                               <?= isset($errors['email']) ? 'aria-describedby="email-error" aria-invalid="true"' : '' ?>>
                        <?= field_error($errors, 'email') ?>
                        <div class="form-text">Buyers contact you at this email. It is only shown to logged-in students.</div>
                    </div>
                    <div class="mb-3">
                        <label for="password" class="form-label required">Password</label>
                        <div class="input-group has-validation">
                            <input type="password" class="form-control<?= field_class($errors, 'password') ?>" id="password" name="password"
                                   required minlength="8" maxlength="72" autocomplete="new-password" aria-describedby="password-help">
                            <button class="btn btn-light password-toggle" type="button" data-toggle-password="password" aria-label="Show password"><i class="bi bi-eye" aria-hidden="true"></i></button>
                            <?= field_error($errors, 'password') ?>
                        </div>
                        <div class="form-text" id="password-help">At least 8 characters.</div>
                    </div>
                    <div class="mb-4">
                        <label for="password_confirm" class="form-label required">Confirm password</label>
                        <input type="password" class="form-control<?= field_class($errors, 'password_confirm') ?>" id="password_confirm"
                               name="password_confirm" required autocomplete="new-password">
                        <?= field_error($errors, 'password_confirm') ?>
                    </div>
                    <button type="submit" class="btn btn-primary w-100 py-2" data-loading-text="Creating account…">Create account</button>
                </form>
            </div>
        </div>
    </div>
</main>
<?php require __DIR__ . '/views/layouts/footer.php'; ?>
