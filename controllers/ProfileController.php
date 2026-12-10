<?php

declare(strict_types=1);

/**
 * profile.php: the logged-in user's profile, with forms to change the name,
 * change (or set) the password and connect or disconnect Google.
 * api/google-link.php: connects Google from this page.
 * The rules live in ProfileService and GoogleAuthService; the page data comes
 * from the Listing and Favorite models.
 */
final class ProfileController extends Controller
{
    public function index(): void
    {
        $user = $this->requireLogin();
        $pdo = Database::connection();
        $nameErrors = [];
        $passwordErrors = [];
        $googleErrors = [];

        if ($this->isPost()) {
            $this->requireCsrf();
            $form = $_POST['form'] ?? '';
            try {
                if ($form === 'name') {
                    $this->updateName($pdo, $user);
                } elseif ($form === 'password') {
                    $this->changePassword($pdo, $user);
                } elseif ($form === 'set-password') {
                    $this->setPassword($pdo, $user);
                } elseif ($form === 'google-unlink') {
                    GoogleAuthService::default()->unlink((int) $user['id']);
                    Flash::set('success', 'Google was disconnected. Log in with your email and password from now on.');
                }
                $this->redirect('profile.php');
            } catch (ValidationException $e) {
                if ($form === 'name') {
                    $nameErrors = $e->getErrors();
                } elseif ($form === 'google-unlink') {
                    $googleErrors = $e->getErrors();
                } else {
                    $passwordErrors = $e->getErrors();
                }
            }
        }

        $myListings = (new Listing($pdo))->getBySeller((int) $user['id']);
        // Administrators never use Google sign-in, so they get no button.
        $google = !$user['google_linked'] && $user['role'] !== 'admin'
            ? GoogleAuthService::buttonData('api/google-link.php', 'continue_with')
            : null;

        $this->page('account/profile', [
            'user'           => $user,
            'nameValue'      => $_POST['name'] ?? $user['name'],
            'nameErrors'     => $nameErrors,
            'passwordErrors' => $passwordErrors,
            'googleErrors'   => $googleErrors,
            'google'         => $google,
            'googleEnabled'  => GoogleTokenVerifier::configuredClientId() !== '',
            'statusCounts'   => array_count_values(array_column($myListings, 'status')),
            'favoriteCount'  => count((new Favorite($pdo))->getForUser((int) $user['id'])),
            'recentListings' => array_slice($myListings, 0, 5),
        ], ['pageTitle' => 'Your profile', 'pageScripts' => $google !== null ? ['google-auth.js'] : []]);
    }

    /** api/google-link.php: connects the Google account from the ID token to the logged-in user. */
    public function linkGoogle(): void
    {
        $this->requireApiPost();
        $user = $this->requireApiLogin();
        $input = $this->input();

        try {
            GoogleAuthService::default()->link((int) $user['id'], is_string($input['credential'] ?? null) ? $input['credential'] : '');
        } catch (GoogleAuthException $e) {
            $this->jsonError($e->getMessage(), $e->status);
        }

        Flash::set('success', 'Your Google account is now connected.');
        $this->json(['ok' => true, 'redirect' => url('profile.php')]);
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

    private function setPassword(PDO $pdo, array $user): void
    {
        (new ProfileService($pdo))->setFirstPassword((int) $user['id'], $_POST);
        Flash::set('success', 'Your password was set. You can now also log in with your email and password.');
    }
}
