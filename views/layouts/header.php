<?php

/*
 * Page header. Before including, a page may set:
 *   $pageTitle        e.g. 'Browse products'
 *   $pageDescription  meta description for search engines
 *   $pageScripts      ['browse.js'] extra files from assets/js
 *   $bodyClass        extra CSS class for <body>
 */

$pageTitle = isset($pageTitle) ? $pageTitle . ' · CampusCart' : 'CampusCart · Student second-hand marketplace';
$pageDescription ??= 'Buy and sell second-hand textbooks, notes, calculators and student essentials within your campus community.';
$bodyClass ??= '';
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitle) ?></title>
    <meta name="description" content="<?= e($pageDescription) ?>">
    <meta name="theme-color" content="#2B2D31">
    <meta name="csrf-token" content="<?= e(Csrf::token()) ?>">
    <meta name="base-url" content="<?= e(base_path()) ?>">
    <link rel="icon" href="<?= e(asset('images/favicon.svg')) ?>" type="image/svg+xml">
    <link rel="preload" href="<?= e(url('assets/vendor/inter/inter-latin-wght-normal.woff2')) ?>" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="<?= e(asset('vendor/bootstrap/bootstrap.min.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('vendor/bootstrap-icons/bootstrap-icons.min.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
</head>
<body class="<?= e($bodyClass) ?>">
<a class="visually-hidden-focusable skip-link" href="#main">Skip to main content</a>
<?php require __DIR__ . '/navbar.php'; ?>
<div class="toast-container position-fixed top-0 end-0 p-3" id="toastArea" aria-live="polite" aria-atomic="true">
    <?php foreach (Flash::pull() as $flash) : ?>
        <div class="toast app-toast toast-<?= e($flash['type']) ?>" role="status" data-flash="1">
            <div class="d-flex">
                <div class="toast-body"><?= e($flash['message']) ?></div>
                <button type="button" class="btn-close me-2 m-auto" data-bs-dismiss="toast" aria-label="Close"></button>
            </div>
        </div>
    <?php endforeach; ?>
</div>
