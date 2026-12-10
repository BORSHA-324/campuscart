<?php

declare(strict_types=1);

/**
 * "Continue with Google": logs in, creates or connects accounts from a
 * verified Google ID token.
 *
 * Rules:
 * - Every token is verified on the server (GoogleTokenVerifier) and must carry
 *   a one-time nonce that this session issued (stops replayed tokens).
 * - A Google account that is already connected logs in to that user.
 * - A new email creates a normal 'user' account (never an administrator).
 * - An email that already has a CampusCart account is NOT connected silently:
 *   the student must first log in with their password (completePendingLink()).
 * - Administrator accounts can never log in with or connect Google.
 */
class GoogleAuthService
{
    private const NONCE_LIFETIME = 900;      // a sign-in button works for 15 minutes
    private const MAX_NONCES = 5;            // a few open tabs at the same time
    private const PENDING_LIFETIME = 600;    // 10 minutes to log in and connect Google
    // Failed Google sign-ins: 30 per IP in 15 minutes (same window as password logins).
    private const FAIL_WINDOW = 900;
    private const FAIL_MAX_PER_IP = 30;
    // New accounts share the sign-up limit with AuthService: 10 per IP per hour.
    private const REGISTER_WINDOW = 3600;
    private const REGISTER_MAX_PER_IP = 10;

    private User $users;

    /** @var Closure(array): void */
    private Closure $login;

    /**
     * @param Closure(array): void|null $login logs the user in; Auth::login() by default
     *                                         (tests replace it, the CLI has no session cookie)
     */
    public function __construct(
        PDO $pdo,
        private GoogleTokenVerifier $verifier,
        private RateLimiter $limiter,
        private string $ip,
        ?Closure $login = null
    ) {
        $this->users = new User($pdo);
        $this->login = $login ?? Auth::login(...);
    }

    public static function default(): self
    {
        return new self(Database::connection(), GoogleTokenVerifier::default(), RateLimiter::default(), client_ip());
    }

    /**
     * Data for the "Continue with Google" button, or null when Google sign-in
     * is not set up (then the button is simply not shown).
     * Each call issues a new one-time nonce for this session.
     */
    public static function buttonData(string $endpoint, string $text, string $next = ''): ?array
    {
        $clientId = GoogleTokenVerifier::configuredClientId();
        if ($clientId === '') {
            return null;
        }
        return [
            'clientId' => $clientId,
            'nonce'    => self::issueNonce(),
            'endpoint' => url($endpoint),
            'text'     => $text, // Google's button text: continue_with, signup_with or signin_with
            'next'     => $next,
        ];
    }

    /** Creates a random one-time value that Google signs into the ID token. */
    public static function issueNonce(): string
    {
        $now = time();
        $nonces = array_filter(
            is_array($_SESSION['google_nonces'] ?? null) ? $_SESSION['google_nonces'] : [],
            fn ($expires) => is_int($expires) && $expires > $now
        );
        $nonce = bin2hex(random_bytes(16));
        $nonces[$nonce] = $now + self::NONCE_LIFETIME;
        $_SESSION['google_nonces'] = array_slice($nonces, -self::MAX_NONCES, null, true);
        return $nonce;
    }

    /**
     * Logs in with Google, creating the account if the email is new.
     *
     * @return array{user: array, created: bool}
     */
    public function login(string $credential): array
    {
        $identity = $this->verifyRequest($credential);

        $user = $this->users->findByGoogleId($identity['sub']);
        if ($user !== null) {
            $this->refuseAdmin($user);
            $this->finishLogin($user);
            return ['user' => $user, 'created' => false];
        }

        $existing = $this->users->findByEmail($identity['email']);
        if ($existing !== null) {
            $this->refuseAdmin($existing);
            if ($existing['google_linked']) {
                throw new GoogleAuthException(
                    'This email belongs to a CampusCart account that is connected to a different Google account. Log in with your password instead.',
                    GoogleAuthException::CONFLICT,
                    409
                );
            }
            // Never connect silently: remember the Google account and ask for the password first.
            $_SESSION['google_pending_link'] = [
                'sub'     => $identity['sub'],
                'email'   => $identity['email'],
                'picture' => $identity['picture'],
                'expires' => time() + self::PENDING_LIFETIME,
            ];
            throw new GoogleAuthException(
                'An account with this email already exists. Log in with your CampusCart password to connect your Google account.',
                GoogleAuthException::ACCOUNT_EXISTS,
                409
            );
        }

        $registerKey = 'register:' . $this->ip;
        if (!$this->limiter->allows($registerKey, self::REGISTER_MAX_PER_IP, self::REGISTER_WINDOW)) {
            throw new GoogleAuthException(
                'Too many accounts were created from your network. Please try again later.',
                GoogleAuthException::RATE_LIMITED,
                429
            );
        }
        try {
            $id = $this->users->registerWithGoogle($identity['name'], $identity['email'], $identity['sub'], $identity['picture']);
        } catch (ValidationException) {
            // Someone registered the same email or Google account a moment ago.
            throw new GoogleAuthException('An account with this email already exists. Please log in.', GoogleAuthException::CONFLICT, 409);
        }
        $this->limiter->hit($registerKey, self::REGISTER_WINDOW);

        $user = $this->users->findById($id);
        $this->finishLogin($user);
        return ['user' => $user, 'created' => true];
    }

    /** Connects Google to the logged-in user (profile page). */
    public function link(int $userId, string $credential): void
    {
        $identity = $this->verifyRequest($credential);
        try {
            $this->users->linkGoogle($userId, $identity['sub'], $identity['picture']);
        } catch (ValidationException $e) {
            throw new GoogleAuthException($e->getErrors()['google'] ?? 'Google could not be connected.', GoogleAuthException::CONFLICT, 409);
        }
        unset($_SESSION['google_pending_link']);
    }

    /** Disconnects Google from the logged-in user (profile page). */
    public function unlink(int $userId): void
    {
        $this->users->unlinkGoogle($userId);
    }

    /**
     * Called after a successful PASSWORD login. If this session tried to sign in
     * with a Google account that has the same email, connect it now: the student
     * has proved they own the CampusCart account. Returns true when connected.
     */
    public function completePendingLink(array $user): bool
    {
        $pending = self::pendingLink();
        unset($_SESSION['google_pending_link']);
        if ($pending === null || !hash_equals($pending['email'], UserValidator::normaliseEmail($user['email']))) {
            return false;
        }
        try {
            $this->users->linkGoogle((int) $user['id'], $pending['sub'], $pending['picture']);
            return true;
        } catch (ValidationException) {
            return false; // e.g. administrator account
        }
    }

    /** The email of a Google account waiting to be connected, for the login page. */
    public static function pendingLinkEmail(): ?string
    {
        return self::pendingLink()['email'] ?? null;
    }

    public static function cancelPendingLink(): void
    {
        unset($_SESSION['google_pending_link']);
    }

    /** @return array{sub: string, email: string, picture: ?string, expires: int}|null */
    private static function pendingLink(): ?array
    {
        $pending = $_SESSION['google_pending_link'] ?? null;
        if (
            !is_array($pending) || !is_string($pending['sub'] ?? null) || !is_string($pending['email'] ?? null)
            || ($pending['expires'] ?? 0) < time()
        ) {
            return null;
        }
        return $pending;
    }

    /** Rate limit + token verification + one-time nonce. Failures count towards the limit. */
    private function verifyRequest(string $credential): array
    {
        $ipKey = 'google-ip:' . $this->ip;
        if (!$this->limiter->allows($ipKey, self::FAIL_MAX_PER_IP, self::FAIL_WINDOW)) {
            $minutes = (int) ceil($this->limiter->retryAfter($ipKey, self::FAIL_WINDOW) / 60);
            throw new GoogleAuthException(
                'Too many failed Google sign-ins. Please wait ' . max(1, $minutes) . ' minute(s) and try again.',
                GoogleAuthException::RATE_LIMITED,
                429
            );
        }

        try {
            $identity = $this->verifier->verify($credential);
            $this->consumeNonce($identity['nonce']);
        } catch (GoogleAuthException $e) {
            if ($e->reason !== GoogleAuthException::NOT_CONFIGURED && $e->reason !== GoogleAuthException::UNAVAILABLE) {
                $this->limiter->hit($ipKey, self::FAIL_WINDOW);
            }
            throw $e;
        }
        return $identity;
    }

    /** The token must carry a nonce this session issued; each nonce works once. */
    private function consumeNonce(string $nonce): void
    {
        $nonces = is_array($_SESSION['google_nonces'] ?? null) ? $_SESSION['google_nonces'] : [];
        $expires = $nonce !== '' ? ($nonces[$nonce] ?? null) : null;
        if (!is_int($expires) || $expires < time()) {
            throw new GoogleAuthException(
                'This sign-in request has expired or was already used. Please reload the page and try again.',
                GoogleAuthException::NONCE,
                401
            );
        }
        unset($nonces[$nonce]);
        $_SESSION['google_nonces'] = $nonces;
    }

    private function refuseAdmin(array $user): void
    {
        if ($user['role'] === 'admin') {
            throw new GoogleAuthException(
                'Administrators must log in with their email and password.',
                GoogleAuthException::ADMIN,
                403
            );
        }
    }

    private function finishLogin(array $user): void
    {
        // The per-IP failure counter is NOT cleared (like password logins), so one
        // successful sign-in cannot reset the limit for someone guessing tokens.
        unset($_SESSION['google_pending_link']);
        ($this->login)($user); // new session id + new CSRF token (Auth::login)
    }
}
