<?php

declare(strict_types=1);

/**
 * Login, sign-up and logout requests (login.php, signup.php, logout.php).
 * The rules (rate limits, password checks, session handling) live in AuthService.
 */
final class AuthController extends Controller
{
    /** login.php: shows the form (GET) or logs the user in (POST). */
    public function login(): void
    {
        $next = safe_next($_GET['next'] ?? $_POST['next'] ?? null);
        if (Auth::check()) {
            $this->redirect($next);
        }

        $errors = [];
        $email = '';
        if ($this->isPost()) {
            $this->requireCsrf();
            $email = (string) ($_POST['email'] ?? '');
            try {
                $user = $this->service()->login($_POST);
                Flash::set('success', 'Welcome back, ' . $user['name'] . '!');
                $this->redirect($next);
            } catch (ValidationException $e) {
                $errors = $e->getErrors();
            }
        }

        $this->page('auth/login', ['errors' => $errors, 'email' => $email, 'next' => $next], [
            'pageTitle'       => 'Log in',
            'pageDescription' => 'Log in to CampusCart to sell items, save favorites and contact sellers.',
        ]);
    }

    /** signup.php: shows the form (GET) or creates the account (POST). */
    public function signup(): void
    {
        if (Auth::check()) {
            $this->redirect('index.php');
        }

        $errors = [];
        $values = ['name' => '', 'email' => ''];
        if ($this->isPost()) {
            $this->requireCsrf();
            $values = ['name' => (string) ($_POST['name'] ?? ''), 'email' => (string) ($_POST['email'] ?? '')];
            try {
                $user = $this->service()->register($_POST);
                Flash::set('success', 'Welcome to CampusCart, ' . $user['name'] . '! Your account is ready.');
                $this->redirect('index.php');
            } catch (ValidationException $e) {
                $errors = $e->getErrors();
            }
        }

        $this->page('auth/signup', ['errors' => $errors, 'values' => $values], [
            'pageTitle'       => 'Create an account',
            'pageDescription' => 'Create a free CampusCart account to buy and sell second-hand study essentials.',
        ]);
    }

    /** logout.php: POST with a CSRF token only, so another site cannot log users out with a link. */
    public function logout(): void
    {
        if (!$this->isPost()) {
            $this->redirect('index.php');
        }
        $this->requireCsrf();

        $this->service()->logout();

        Auth::startSession(); // fresh session so the message below can be shown
        Flash::set('info', 'You have been logged out.');
        $this->redirect('index.php');
    }

    private function service(): AuthService
    {
        return new AuthService(Database::connection(), RateLimiter::default(), client_ip());
    }
}
