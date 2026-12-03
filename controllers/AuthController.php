<?php

declare(strict_types=1);

/**
 * Handles registration, login and logout requests.
 * Pages call these methods with the submitted form data; the controller
 * applies rate limits, talks to the User model and manages the session.
 */
class AuthController
{
    // Failed logins: 5 per email+IP and 30 per IP in 15 minutes.
    private const LOGIN_WINDOW = 900;
    private const LOGIN_MAX_PER_ACCOUNT = 5;
    private const LOGIN_MAX_PER_IP = 30;
    // New accounts: 10 per IP per hour.
    private const REGISTER_WINDOW = 3600;
    private const REGISTER_MAX_PER_IP = 10;

    private User $users;

    public function __construct(private PDO $pdo, private RateLimiter $limiter, private string $ip)
    {
        $this->users = new User($pdo);
    }

    /** Creates the account and logs the new user in. Returns the user. */
    public function register(array $input): array
    {
        if (!$this->limiter->allows('register:' . $this->ip, self::REGISTER_MAX_PER_IP, self::REGISTER_WINDOW)) {
            throw new ValidationException(['form' => 'Too many accounts were created from your network. Please try again later.']);
        }

        $password = (string) ($input['password'] ?? '');
        $confirm = (string) ($input['password_confirm'] ?? '');
        if ($password !== $confirm) {
            // Run the other checks too, so all errors are shown together.
            try {
                $this->validateOnly($input);
            } catch (ValidationException $e) {
                throw new ValidationException($e->getErrors() + ['password_confirm' => 'The passwords do not match.']);
            }
            throw new ValidationException(['password_confirm' => 'The passwords do not match.']);
        }

        $id = $this->users->register((string) ($input['name'] ?? ''), (string) ($input['email'] ?? ''), $password);
        $this->limiter->hit('register:' . $this->ip, self::REGISTER_WINDOW);

        $user = $this->users->findById($id);
        Auth::login($user);
        return $user;
    }

    /** Logs in or throws ValidationException with a generic message. */
    public function login(array $input): array
    {
        $email = UserValidator::normaliseEmail((string) ($input['email'] ?? ''));
        $password = (string) ($input['password'] ?? '');
        $accountKey = 'login:' . $email . '|' . $this->ip;
        $ipKey = 'login-ip:' . $this->ip;

        if (
            !$this->limiter->allows($accountKey, self::LOGIN_MAX_PER_ACCOUNT, self::LOGIN_WINDOW)
            || !$this->limiter->allows($ipKey, self::LOGIN_MAX_PER_IP, self::LOGIN_WINDOW)
        ) {
            $minutes = (int) ceil($this->limiter->retryAfter($accountKey, self::LOGIN_WINDOW) / 60);
            throw new ValidationException([
                'form' => 'Too many failed login attempts. Please wait ' . max(1, $minutes) . ' minute(s) and try again.',
            ]);
        }

        if ($email === '' || $password === '') {
            throw new ValidationException(['form' => 'Please enter your email and password.']);
        }

        $user = $this->users->authenticate($email, $password);
        if ($user === null) {
            $this->limiter->hit($accountKey, self::LOGIN_WINDOW);
            $this->limiter->hit($ipKey, self::LOGIN_WINDOW);
            // Same message for unknown email and wrong password: do not reveal which accounts exist.
            throw new ValidationException(['form' => 'Incorrect email or password.']);
        }

        $this->limiter->clear($accountKey);
        Auth::login($user);
        return $user;
    }

    public function logout(): void
    {
        Auth::logout();
    }

    private function validateOnly(array $input): void
    {
        $errors = UserValidator::registration(
            (string) ($input['name'] ?? ''),
            (string) ($input['email'] ?? ''),
            (string) ($input['password'] ?? '')
        );
        if ($errors) {
            throw new ValidationException($errors);
        }
    }
}
