<?php

declare(strict_types=1);

/** admin/users.php: list and search users; promote, demote or delete (rules in Moderation). */
final class AdminUserController extends Controller
{
    public function index(): void
    {
        $admin = $this->requireAdmin();
        $pdo = Database::connection();

        if ($this->isPost()) {
            $this->requireCsrf();
            $this->handleAction($pdo, $admin);
            $this->redirect('admin/users.php', ['q' => $_GET['q'] ?? null]);
        }

        $q = mb_strtolower(trim((string) ($_GET['q'] ?? '')));
        $users = (new User($pdo))->getAllWithListingCounts();
        if ($q !== '') {
            $users = array_values(array_filter($users, fn ($u) => str_contains(mb_strtolower($u['name'] . ' ' . $u['email']), $q)));
        }

        $this->adminPage('admin/users', [
            'admin'       => $admin,
            'users'       => $users,
            'searchValue' => $_GET['q'] ?? '',
        ], ['pageTitle' => 'Users', 'adminPage' => 'users']);
    }

    private function handleAction(PDO $pdo, array $admin): void
    {
        $moderation = new Moderation($pdo, ImageUploader::default());
        $userId = $this->intParam($_POST, 'user_id') ?? 0;
        try {
            switch ($_POST['action'] ?? '') {
                case 'make_admin':
                    $moderation->setUserRole((int) $admin['id'], $userId, 'admin');
                    Flash::set('success', 'User promoted to administrator.');
                    break;
                case 'make_user':
                    $moderation->setUserRole((int) $admin['id'], $userId, 'user');
                    Flash::set('success', 'Administrator role removed.');
                    break;
                case 'delete':
                    $moderation->deleteUser((int) $admin['id'], $userId);
                    Flash::set('success', 'User and their listings were deleted.');
                    break;
                default:
                    Flash::set('error', 'Unknown action.');
            }
        } catch (ValidationException $e) {
            Flash::set('error', $e->getMessage());
        }
    }
}
