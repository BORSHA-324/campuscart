<?php

declare(strict_types=1);

require __DIR__ . '/../includes/app.php';

$admin = Auth::requireAdmin();
$pdo = Database::connection();

if (is_post()) {
    require_csrf();
    $controller = new Moderation($pdo, ImageUploader::default());
    $userId = int_param($_POST, 'user_id') ?? 0;
    try {
        switch ($_POST['action'] ?? '') {
            case 'make_admin':
                $controller->setUserRole((int) $admin['id'], $userId, 'admin');
                Flash::set('success', 'User promoted to administrator.');
                break;
            case 'make_user':
                $controller->setUserRole((int) $admin['id'], $userId, 'user');
                Flash::set('success', 'Administrator role removed.');
                break;
            case 'delete':
                $controller->deleteUser((int) $admin['id'], $userId);
                Flash::set('success', 'User and their listings were deleted.');
                break;
            default:
                Flash::set('error', 'Unknown action.');
        }
    } catch (ValidationException $e) {
        Flash::set('error', $e->getMessage());
    }
    redirect('admin/users.php', ['q' => $_GET['q'] ?? null]);
}

$q = mb_strtolower(trim((string) ($_GET['q'] ?? '')));
$users = (new User($pdo))->getAllWithListingCounts();
if ($q !== '') {
    $users = array_values(array_filter($users, fn ($u) => str_contains(mb_strtolower($u['name'] . ' ' . $u['email']), $q)));
}

$pageTitle = 'Users';
$adminPage = 'users';
require __DIR__ . '/../views/layouts/admin-header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-4">
    <div><h1 class="h3 mb-1">Users</h1><p class="text-muted mb-0"><?= count($users) ?> account<?= count($users) === 1 ? '' : 's' ?></p></div>
    <form class="d-flex gap-2" method="get" role="search">
        <label for="q" class="visually-hidden">Search users</label>
        <input type="search" class="form-control form-control-sm" id="q" name="q" value="<?= e($_GET['q'] ?? '') ?>" placeholder="Name or email">
        <button class="btn btn-sm btn-primary" type="submit">Search</button>
    </form>
</div>

<div class="surface">
    <div class="table-responsive">
        <table class="table table-app" data-testid="users-table">
            <thead><tr><th scope="col">User</th><th scope="col">Role</th><th scope="col">Listings</th><th scope="col">Joined</th><th scope="col" class="text-end">Actions</th></tr></thead>
            <tbody>
            <?php foreach ($users as $u) :
                $isSelf = (int) $u['id'] === (int) $admin['id']; ?>
                <tr>
                    <td>
                        <div class="d-flex align-items-center gap-2">
                            <span class="avatar avatar-sm" aria-hidden="true"><?= e(initials($u['name'])) ?></span>
                            <div class="min-w-0"><div class="fw-semibold"><?= e($u['name']) ?><?= $isSelf ? ' <span class="text-muted fw-normal">(you)</span>' : '' ?></div><div class="small text-muted"><?= e($u['email']) ?></div></div>
                        </div>
                    </td>
                    <td><span class="badge <?= $u['role'] === 'admin' ? 'text-bg-primary' : 'text-bg-light border' ?>"><?= e(ucfirst($u['role'])) ?></span></td>
                    <td><?= (int) $u['listing_count'] ?></td>
                    <td class="text-muted small"><?= e(format_date($u['created_at'])) ?></td>
                    <td class="text-end">
                        <?php if (!$isSelf) : ?>
                            <div class="d-inline-flex gap-1">
                                <form method="post" data-confirm="<?= $u['role'] === 'admin' ? 'Remove administrator rights from ' . e($u['name']) . '?' : 'Give ' . e($u['name']) . ' full administrator rights?' ?>" data-confirm-button="Confirm">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>">
                                    <input type="hidden" name="action" value="<?= $u['role'] === 'admin' ? 'make_user' : 'make_admin' ?>">
                                    <button class="btn btn-light btn-sm" type="submit"><?= $u['role'] === 'admin' ? 'Make user' : 'Make admin' ?></button>
                                </form>
                                <form method="post" data-confirm="Delete <?= e($u['name']) ?>? Their <?= (int) $u['listing_count'] ?> listing(s), photos, favorites and reports are deleted too. This cannot be undone." data-confirm-button="Delete user">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>">
                                    <input type="hidden" name="action" value="delete">
                                    <button class="btn btn-outline-danger btn-sm" type="submit" aria-label="Delete <?= e($u['name']) ?>"><i class="bi bi-trash" aria-hidden="true"></i></button>
                                </form>
                            </div>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$users) :
                ?><tr><td colspan="5" class="text-center text-muted py-4">No users found.</td></tr><?php
            endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php require __DIR__ . '/../views/layouts/admin-footer.php'; ?>
