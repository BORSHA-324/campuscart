<?php

$navUser = Auth::user();
$current = basename($_SERVER['SCRIPT_NAME'] ?? '');
$active = fn (string ...$pages): string => in_array($current, $pages, true) ? ' active" aria-current="page' : '';
$navUnread = 0;
if ($navUser) {
    try {
        $navUnread = (new Conversation(Database::connection()))->unreadCount((int) $navUser['id']);
    } catch (PDOException $e) {
        // Messaging tables missing (migration not run yet): the rest of the site keeps working.
        error_log('CampusCart: unread count unavailable: ' . $e->getMessage());
    }
}
$navBadge = static fn (int $count): string => '<span class="badge rounded-pill text-bg-danger nav-badge" data-unread-badge'
    . ($count < 1 ? ' hidden' : '') . '>' . ($count > 99 ? '99+' : $count) . '</span>';
?>
<nav class="navbar navbar-expand-xl site-nav sticky-top" aria-label="Main navigation">
    <div class="container">
        <a class="navbar-brand brand" href="<?= e(url()) ?>">
            <img src="<?= e(asset('images/logo.svg')) ?>" alt="" width="32" height="32">
            <span>Campus<strong>Cart</strong></span>
        </a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mainNav"
                aria-controls="mainNav" aria-expanded="false" aria-label="Toggle navigation">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="mainNav">
            <ul class="navbar-nav me-auto mb-2 mb-xl-0">
                <li class="nav-item"><a class="nav-link<?= $active('index.php') ?>" href="<?= e(url()) ?>">Home</a></li>
                <li class="nav-item"><a class="nav-link<?= $active('browse.php', 'listing.php') ?>" href="<?= e(url('browse.php')) ?>">Browse</a></li>
                <li class="nav-item"><a class="nav-link<?= $active('categories.php') ?>" href="<?= e(url('categories.php')) ?>">Categories</a></li>
                <li class="nav-item"><a class="nav-link<?= $active('ai-search.php') ?>" href="<?= e(url('ai-search.php')) ?>"><i class="bi bi-stars me-1" aria-hidden="true"></i>AI Search</a></li>
                <?php if ($navUser) : ?>
                    <li class="nav-item"><a class="nav-link<?= $active('favorites.php') ?>" href="<?= e(url('favorites.php')) ?>">Favorites</a></li>
                    <li class="nav-item">
                        <a class="nav-link<?= $active('messages.php') ?>" href="<?= e(url('messages.php')) ?>" data-testid="nav-messages">
                            Messages <?= $navBadge($navUnread) ?>
                        </a>
                    </li>
                <?php endif; ?>
            </ul>
            <div class="d-flex flex-column flex-xl-row gap-2 align-items-xl-center">
                <a class="btn btn-primary btn-sm px-3" href="<?= e(url('sell.php')) ?>" data-testid="nav-sell">
                    <i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Sell an item
                </a>
                <?php if ($navUser) : ?>
                    <div class="dropdown">
                        <button class="btn btn-light btn-sm dropdown-toggle user-menu" type="button" data-bs-toggle="dropdown"
                                aria-expanded="false" data-testid="user-menu">
                            <span class="avatar avatar-sm" aria-hidden="true"><?= e(initials($navUser['name'])) ?></span>
                            <span class="user-menu-name"><?= e($navUser['name']) ?></span>
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end shadow-sm">
                            <li><a class="dropdown-item" href="<?= e(url('profile.php')) ?>"><i class="bi bi-person me-2" aria-hidden="true"></i>Profile</a></li>
                            <li><a class="dropdown-item" href="<?= e(url('my-listings.php')) ?>"><i class="bi bi-grid me-2" aria-hidden="true"></i>My listings</a></li>
                            <li><a class="dropdown-item" href="<?= e(url('favorites.php')) ?>"><i class="bi bi-heart me-2" aria-hidden="true"></i>Favorites</a></li>
                            <li><a class="dropdown-item" href="<?= e(url('messages.php')) ?>"><i class="bi bi-chat-dots me-2" aria-hidden="true"></i>Messages</a></li>
                            <?php if ($navUser['role'] === 'admin') : ?>
                                <li><hr class="dropdown-divider"></li>
                                <li><a class="dropdown-item" href="<?= e(url('admin/dashboard.php')) ?>" data-testid="nav-admin"><i class="bi bi-speedometer2 me-2" aria-hidden="true"></i>Admin dashboard</a></li>
                            <?php endif; ?>
                            <li><hr class="dropdown-divider"></li>
                            <li>
                                <form method="post" action="<?= e(url('logout.php')) ?>">
                                    <?= csrf_field() ?>
                                    <button type="submit" class="dropdown-item" data-testid="logout"><i class="bi bi-box-arrow-right me-2" aria-hidden="true"></i>Log out</button>
                                </form>
                            </li>
                        </ul>
                    </div>
                <?php else : ?>
                    <a class="btn btn-link btn-sm text-decoration-none" href="<?= e(url('login.php')) ?>">Log in</a>
                    <a class="btn btn-outline-primary btn-sm" href="<?= e(url('signup.php')) ?>">Sign up</a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</nav>
