<?php

declare(strict_types=1);

/**
 * profile.php: the logged-in user's profile, with two forms (change name, change password).
 * The rules live in ProfileService; the page data comes from the Listing and Favorite models.
 */
final class ProfileController extends Controller
{
    public function index(): void
    {
        $user = $this->requireLogin();
        $pdo = Database::connection();
        $nameErrors = [];
        $passwordErrors = [];

        if ($this->isPost()) {
            $this->requireCsrf();
            $form = $_POST['form'] ?? '';
            try {
                if ($form === 'name') {
                    $this->updateName($pdo, $user);
                } elseif ($form === 'password') {
                    $this->changePassword($pdo, $user);
                }
                $this->redirect('profile.php');
            } catch (ValidationException $e) {
                if ($form === 'name') {
                    $nameErrors = $e->getErrors();
                } else {
                    $passwordErrors = $e->getErrors();
                }
            }
        }

        $myListings = (new Listing($pdo))->getBySeller((int) $user['id']);

        $this->page('account/profile', [
            'user'           => $user,
            'nameValue'      => $_POST['name'] ?? $user['name'],
            'nameErrors'     => $nameErrors,
            'passwordErrors' => $passwordErrors,
            'statusCounts'   => array_count_values(array_column($myListings, 'status')),
            'favoriteCount'  => count((new Favorite($pdo))->getForUser((int) $user['id'])),
            'recentListings' => array_slice($myListings, 0, 5),
        ], ['pageTitle' => 'Your profile']);
    }

    private function updateName(PDO $pdo, array $user): void
    {
        (new ProfileService($pdo))->updateName((int) $user['id'], $_POST);
        Flash::set('success', 'Your name was updated.');
    }

    private function changePassword(PDO $pdo, array $user): void
    {
        (new ProfileService($pdo))->changePassword((int) $user['id'], $_POST);
        Flash::set('success', 'Your password was changed.');
    }
}
