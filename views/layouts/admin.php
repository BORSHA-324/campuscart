<?php

/*
 * Admin layout with sidebar. Rendered by Layout::renderAdmin(), which supplies:
 *   $pageTitle, $adminPage, $pageScripts, $flashes, $adminUser, $pendingReports,
 *   $content (the page's HTML)
 * Every admin controller checks the admin role BEFORE rendering.
 */

$nav = [
    'dashboard'  => ['Dashboard', 'speedometer2', 'admin/dashboard.php'],
    'users'      => ['Users', 'people', 'admin/users.php'],
    'listings'   => ['Listings', 'grid', 'admin/listings.php'],
    'categories' => ['Categories', 'tags', 'admin/categories.php'],
    'reports'    => ['Reports', 'flag', 'admin/reports.php'],
    'exports'    => ['Exports', 'download', 'admin/exports.php'],
];
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title><?= e($pageTitle) ?></title>
    <meta name="csrf-token" content="<?= e(Csrf::token()) ?>">
    <meta name="base-url" content="<?= e(base_path()) ?>">
    <link rel="icon" href="<?= e(asset('images/favicon.svg')) ?>" type="image/svg+xml">
    <link rel="stylesheet" href="<?= e(asset('vendor/bootstrap/bootstrap.min.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('vendor/bootstrap-icons/bootstrap-icons.min.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
</head>
<body class="admin-body">
<a class="visually-hidden-focusable skip-link" href="#main">Skip to main content</a>
<div class="admin-shell">
    <aside class="admin-sidebar" id="adminSidebar" aria-label="Admin navigation">
        <a class="brand" href="<?= e(url('admin/dashboard.php')) ?>">
            <img src="<?= e(asset('images/logo.svg')) ?>" alt="" width="30" height="30">
            <span>Campus<strong>Cart</strong></span>
        </a>
        <div class="admin-nav-label">Manage</div>
        <ul class="nav flex-column admin-nav">
            <?php foreach ($nav as $key => [$label, $icon, $path]) : ?>
                <li class="nav-item">
                    <a class="nav-link<?= $adminPage === $key ? ' active' : '' ?>" href="<?= e(url($path)) ?>"<?= $adminPage === $key ? ' aria-current="page"' : '' ?>>
                        <i class="bi bi-<?= $icon ?>" aria-hidden="true"></i><?= e($label) ?>
                        <?php if ($key === 'reports' && $pendingReports > 0) :
                            ?><span class="badge rounded-pill text-bg-danger"><?= $pendingReports ?></span><?php
                        endif; ?>
                    </a>
                </li>
            <?php endforeach; ?>
        </ul>
        <div class="admin-nav-label">Site</div>
        <ul class="nav flex-column admin-nav">
            <li class="nav-item"><a class="nav-link" href="<?= e(url()) ?>"><i class="bi bi-shop" aria-hidden="true"></i>View marketplace</a></li>
            <li class="nav-item"><a class="nav-link" href="<?= e(url('profile.php')) ?>"><i class="bi bi-person-circle" aria-hidden="true"></i>My profile</a></li>
            <li class="nav-item">
                <form method="post" action="<?= e(url('logout.php')) ?>">
                    <?= csrf_field() ?>
                    <button class="nav-link w-100 border-0 bg-transparent" type="submit"><i class="bi bi-box-arrow-right" aria-hidden="true"></i>Log out</button>
                </form>
            </li>
        </ul>
    </aside>
    <div class="admin-main">
        <header class="admin-topbar">
            <div class="d-flex align-items-center gap-2">
                <button class="btn btn-light btn-sm d-lg-none" type="button" id="sidebarToggle" aria-controls="adminSidebar" aria-expanded="false" aria-label="Open navigation">
                    <i class="bi bi-list" aria-hidden="true"></i>
                </button>
                <span class="fw-semibold"><?= e(preg_replace('/ · CampusCart Admin$/', '', $pageTitle)) ?></span>
            </div>
            <div class="d-flex align-items-center gap-2 small">
                <span class="avatar avatar-sm" aria-hidden="true"><?= e(initials($adminUser['name'])) ?></span>
                <span class="d-none d-sm-inline"><?= e($adminUser['name']) ?></span>
            </div>
        </header>
        <div class="toast-container position-fixed top-0 end-0 p-3" id="toastArea" aria-live="polite" aria-atomic="true">
            <?php foreach ($flashes as $flash) : ?>
                <div class="toast app-toast toast-<?= e($flash['type']) ?>" role="status" data-flash="1">
                    <div class="d-flex"><div class="toast-body"><?= e($flash['message']) ?></div><button type="button" class="btn-close me-2 m-auto" data-bs-dismiss="toast" aria-label="Close"></button></div>
                </div>
            <?php endforeach; ?>
        </div>
        <main id="main" class="admin-content">
<?= $content ?>
        </main>
    </div>
</div>
<div class="modal fade" id="confirmModal" tabindex="-1" aria-labelledby="confirmModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header border-0 pb-0">
                <h2 class="modal-title h5" id="confirmModalTitle">Are you sure?</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body text-muted" data-confirm-message></div>
            <div class="modal-footer border-0 pt-0">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-danger" data-confirm-ok data-testid="confirm-ok">Confirm</button>
            </div>
        </div>
    </div>
</div>
<script src="<?= e(asset('vendor/bootstrap/bootstrap.bundle.min.js')) ?>"></script>
<script src="<?= e(asset('js/app.js')) ?>"></script>
<?php foreach ($pageScripts as $script) : ?>
    <script src="<?= e(asset($script)) ?>"></script>
<?php endforeach; ?>
<script src="<?= e(asset('js/admin.js')) ?>"></script>
</body>
</html>
