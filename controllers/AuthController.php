<?php

declare(strict_types=1);

/**
 * Login, sign-up and logout requests (login.php, signup.php, logout.php)
 * and "Continue with Google" (api/google-login.php).
 * The rules (rate limits, password checks, session handling) live in
 * AuthService and GoogleAuthService.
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
            if (isset($_POST['google_cancel'])) {
                GoogleAuthService::cancelPendingLink();
                $this->redirect('login.php');
            }
            $email = (string) ($_POST['email'] ?? '');
            try {
                $user = $this->service()->login($_POST);
                // Proved with the password: now the waiting Google account (same email) may be connected.
                if (GoogleAuthService::default()->completePendingLink($user)) {
                    Flash::set('success', 'Your Google account is now connected. Next time you can continue with Google.');
                }
                Flash::set('success', 'Welcome back, ' . $user['name'] . '!');
                $this->redirect($next);
            } catch (ValidationException $e) {
                $errors = $e->getErrors();
            }
        }

        $pendingGoogleEmail = GoogleAuthService::pendingLinkEmail();
        $google = $pendingGoogleEmail === null
            ? GoogleAuthService::buttonData('api/google-login.php', 'continue_with', $next)
            : null;
        $this->page('auth/login', [
            'errors'             => $errors,
            'email'              => $email !== '' ? $email : (string) $pendingGoogleEmail,
            'next'               => $next,
            'pendingGoogleEmail' => $pendingGoogleEmail,
            'google'             => $google,
        ], [
            'pageTitle'       => 'Log in',
            'pageScripts'     => $google !== null ? ['google-auth.js'] : [],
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

        $google = GoogleAuthService::buttonData('api/google-login.php', 'continue_with');
        $this->page('auth/signup', ['errors' => $errors, 'values' => $values, 'google' => $google], [
            'pageTitle'       => 'Create an account',
            'pageScripts'     => $google !== null ? ['google-auth.js'] : [],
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

    /**
     * api/google-login.php: receives the ID token from Google's button (JSON, CSRF header)
     * and logs the student in. Answers {ok, redirect} or {ok: false, error}.
     */
    public function googleLogin(): void
    {
        $this->requireApiPost();
        $input = $this->input();
        $next = safe_next(is_string($input['next'] ?? null) ? $input['next'] : null);
        if (Auth::check()) {
            $this->json(['ok' => true, 'redirect' => $next]);
        }

        try {
            $result = GoogleAuthService::default()->login(is_string($input['credential'] ?? null) ? $input['credential'] : '');
        } catch (GoogleAuthException $e) {
            if ($e->reason === GoogleAuthException::ACCOUNT_EXISTS) {
                // The login page explains the next step (log in with the password to connect Google).
                Flash::set('info', $e->getMessage());
                $this->json(['ok' => false, 'error' => $e->getMessage(), 'redirect' => url('login.php', ['next' => $next])], $e->status);
            }
            if ($e->reason === GoogleAuthException::RATE_LIMITED) {
                header('Retry-After: 900');
            }
            $this->jsonError($e->getMessage(), $e->status);
        }

        $user = $result['user'];
        Flash::set('success', $result['created']
            ? 'Welcome to CampusCart, ' . $user['name'] . '! Your account is ready.'
            : 'Welcome back, ' . $user['name'] . '!');
        $this->json(['ok' => true, 'redirect' => $result['created'] ? url('index.php') : $next]);
    }

    private function service(): AuthService
    {
        return new AuthService(Database::connection(), RateLimiter::default(), client_ip());
    }
}
