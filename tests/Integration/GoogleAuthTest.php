<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;

/**
 * "Continue with Google" with the real database and a fake Google (FakeGoogle):
 * new accounts, existing accounts, duplicate emails, linking and unlinking,
 * nonces (replay protection), administrators and the session.
 */
final class GoogleAuthTest extends IntegrationTestCase
{
    private array $session;
    private string $limiterDir;
    /** @var list<array> users passed to the login step */
    private array $loggedIn = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->session = $_SESSION ?? [];
        $_SESSION = [];
        $this->limiterDir = sys_get_temp_dir() . '/cc-google-rl-' . bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        $_SESSION = $this->session;
        foreach (glob($this->limiterDir . '/*') ?: [] as $file) {
            unlink($file);
        }
        @rmdir($this->limiterDir);
        parent::tearDown();
    }

    private function service(?GoogleTokenVerifier $verifier = null): GoogleAuthService
    {
        return new GoogleAuthService(
            $this->pdo,
            $verifier ?? FakeGoogle::verifier(),
            new RateLimiter($this->limiterDir),
            '203.0.113.7',
            function (array $user): void {
                $this->loggedIn[] = $user;
            }
        );
    }

    /** A valid token for this session (with a freshly issued nonce). */
    private function token(array $claims = []): string
    {
        return FakeGoogle::token($claims + ['nonce' => GoogleAuthService::issueNonce()]);
    }

    private function googleClaims(string $label = 'google'): array
    {
        return ['sub' => (string) random_int(10 ** 17, 10 ** 18 - 1), 'email' => $this->uniqueEmail($label)];
    }

    private function row(int $id): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM users WHERE id = ?');
        $stmt->execute([$id]);
        return $stmt->fetch();
    }

    private function countEmail(string $email): int
    {
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM users WHERE email = ?');
        $stmt->execute([$email]);
        return (int) $stmt->fetchColumn();
    }

    private function assertFails(string $reason, callable $action): GoogleAuthException
    {
        try {
            $action();
        } catch (GoogleAuthException $e) {
            $this->assertSame($reason, $e->reason, $e->getMessage());
            return $e;
        }
        $this->fail("Expected Google sign-in to fail ($reason).");
    }

    // ---- New and existing Google accounts --------------------------------------

    public function testNewGoogleAccountIsCreatedAndLoggedIn(): void
    {
        $claims = $this->googleClaims() + ['name' => '  Nusrat   Jahan '];

        $result = $this->service()->login($this->token($claims));

        $this->assertTrue($result['created']);
        $row = $this->row((int) $result['user']['id']);
        $this->assertSame('Nusrat Jahan', $row['name']);
        $this->assertSame($claims['email'], $row['email']);
        $this->assertSame($claims['sub'], $row['google_id']);
        $this->assertNull($row['password_hash'], 'no password until the student sets one');
        $this->assertSame('user', $row['role']);
        $this->assertSame('https://lh3.googleusercontent.com/a/test-photo=s96-c', $row['profile_picture']);
        $this->assertCount(1, $this->loggedIn);
        $this->assertSame((int) $row['id'], (int) $this->loggedIn[0]['id']);
        $this->assertArrayNotHasKey('google_id', $result['user'], 'the Google id is never handed to views');
        $this->assertArrayNotHasKey('password_hash', $result['user']);
    }

    public function testConnectedGoogleAccountLogsInToTheSameUser(): void
    {
        $claims = $this->googleClaims();
        $first = $this->service()->login($this->token($claims));

        // Later sign-in: Google may report a changed name, but the account stays the same.
        $second = $this->service()->login($this->token($claims + ['name' => 'Renamed At Google']));

        $this->assertFalse($second['created']);
        $this->assertSame($first['user']['id'], $second['user']['id']);
        $this->assertSame(1, $this->countEmail($claims['email']), 'no duplicate user');
        $this->assertCount(2, $this->loggedIn);
    }

    public function testGoogleSignInNeverCreatesAdministrators(): void
    {
        // Extra claims in a token cannot choose a role.
        $result = $this->service()->login($this->token($this->googleClaims() + ['role' => 'admin', 'hd' => 'admin']));
        $this->assertSame('user', $this->row((int) $result['user']['id'])['role']);
    }

    public function testUnusableGoogleNamesGetASafeDisplayName(): void
    {
        $this->assertSame('ayesha khan', User::nameForGoogleAccount('', 'ayesha.khan@example.test'));
        $this->assertSame('ab', User::nameForGoogleAccount('A', 'ab@example.test'));
        $this->assertSame('CampusCart student', User::nameForGoogleAccount('', 'x@example.test'));
        $this->assertSame(100, mb_strlen(User::nameForGoogleAccount(str_repeat('ন', 150), 'a@example.test')));
    }

    // ---- Existing accounts with the same email ---------------------------------------

    public function testExistingEmailIsNotConnectedSilently(): void
    {
        $id = $this->createUser('password');
        $email = $this->row($id)['email'];

        $e = $this->assertFails(GoogleAuthException::ACCOUNT_EXISTS, fn () => $this->service()->login($this->token(['email' => $email])));

        $this->assertSame(409, $e->status);
        $this->assertNull($this->row($id)['google_id'], 'Google is not connected yet');
        $this->assertSame(1, $this->countEmail($email), 'no duplicate user');
        $this->assertSame([], $this->loggedIn, 'nobody is logged in');
        $this->assertSame($email, GoogleAuthService::pendingLinkEmail());
    }

    public function testPasswordLoginConnectsTheWaitingGoogleAccount(): void
    {
        $id = $this->createUser('password');
        $email = $this->row($id)['email'];
        $claims = ['sub' => '777' . random_int(10 ** 14, 10 ** 15 - 1), 'email' => $email];
        $this->assertFails(GoogleAuthException::ACCOUNT_EXISTS, fn () => $this->service()->login($this->token($claims)));

        // The student logs in with the password (proves they own the account)...
        $user = (new User($this->pdo))->authenticate($email, self::PASSWORD);
        $this->assertTrue($this->service()->completePendingLink($user));

        // ...so Google is connected, and the next Google sign-in logs in directly.
        $this->assertSame($claims['sub'], $this->row($id)['google_id']);
        $this->assertNull(GoogleAuthService::pendingLinkEmail());
        $result = $this->service()->login($this->token($claims));
        $this->assertSame($id, (int) $result['user']['id']);
        $this->assertNotNull($this->row($id)['password_hash'], 'the password still works');
    }

    public function testWaitingGoogleAccountIsNotConnectedToAnotherAccount(): void
    {
        $owner = $this->createUser('owner');
        $other = $this->createUser('other');
        $this->assertFails(GoogleAuthException::ACCOUNT_EXISTS, fn () => $this->service()->login($this->token(['email' => $this->row($owner)['email']])));

        $this->assertFalse($this->service()->completePendingLink((new User($this->pdo))->findById($other)));

        $this->assertNull($this->row($owner)['google_id']);
        $this->assertNull($this->row($other)['google_id']);
        $this->assertNull(GoogleAuthService::pendingLinkEmail(), 'the waiting link is discarded');
    }

    public function testWaitingGoogleAccountExpires(): void
    {
        $id = $this->createUser('slow');
        $this->assertFails(GoogleAuthException::ACCOUNT_EXISTS, fn () => $this->service()->login($this->token(['email' => $this->row($id)['email']])));
        $_SESSION['google_pending_link']['expires'] = time() - 1;

        $this->assertNull(GoogleAuthService::pendingLinkEmail());
        $this->assertFalse($this->service()->completePendingLink((new User($this->pdo))->findById($id)));
        $this->assertNull($this->row($id)['google_id']);
    }

    public function testEmailConnectedToAnotherGoogleAccountIsAConflict(): void
    {
        $claims = $this->googleClaims();
        $this->service()->login($this->token($claims));

        // Same email, but a different Google account id.
        $this->assertFails(GoogleAuthException::CONFLICT, fn () => $this->service()->login($this->token(['sub' => '42' . $claims['sub'], 'email' => $claims['email']])));
        $this->assertSame(1, $this->countEmail($claims['email']));
        $this->assertNull(GoogleAuthService::pendingLinkEmail());
    }

    // ---- Administrators ------------------------------------------------------------------

    public function testAdministratorCannotSignInWithGoogle(): void
    {
        $claims = $this->googleClaims('admin');
        $id = (int) $this->service()->login($this->token($claims))['user']['id'];
        (new User($this->pdo))->setRole($id, 'admin'); // promoted later by another admin
        $this->loggedIn = [];

        $e = $this->assertFails(GoogleAuthException::ADMIN, fn () => $this->service()->login($this->token($claims)));
        $this->assertSame(403, $e->status);
        $this->assertSame([], $this->loggedIn);
    }

    public function testGoogleCannotBeConnectedToAnAdministratorAccount(): void
    {
        $id = $this->createUser('admin');
        $users = new User($this->pdo);
        $users->setRole($id, 'admin');
        $email = $this->row($id)['email'];

        $this->assertFails(GoogleAuthException::ADMIN, fn () => $this->service()->login($this->token(['email' => $email])));
        $this->assertNull(GoogleAuthService::pendingLinkEmail(), 'no "log in to connect" offer for admins');

        $this->assertFails(GoogleAuthException::CONFLICT, fn () => $this->service()->link($id, $this->token($this->googleClaims())));
        $this->assertNull($this->row($id)['google_id']);
        $this->assertSame('admin', $this->row($id)['role']);
    }

    // ---- Connect and disconnect on the profile page -------------------------------------------

    public function testConnectAndDisconnectGoogleFromTheProfile(): void
    {
        $id = $this->createUser('profile');
        $claims = $this->googleClaims(); // the Google email may differ from the CampusCart email

        $this->service()->link($id, $this->token($claims));
        $user = (new User($this->pdo))->findById($id);
        $this->assertSame(1, (int) $user['google_linked']);
        $this->assertSame($id, (int) $this->service()->login($this->token($claims))['user']['id']);

        $this->service()->unlink($id);
        $row = $this->row($id);
        $this->assertNull($row['google_id']);
        $this->assertNull($row['profile_picture']);
        $this->assertNotNull($row['password_hash']);

        // After disconnecting, that Google account is just a new sign-up.
        $this->assertTrue($this->service()->login($this->token($claims))['created']);
    }

    public function testGoogleAccountCannotBeConnectedToTwoUsers(): void
    {
        $claims = $this->googleClaims();
        $first = $this->createUser('first');
        $second = $this->createUser('second');
        $this->service()->link($first, $this->token($claims));

        $this->assertFails(GoogleAuthException::CONFLICT, fn () => $this->service()->link($second, $this->token($claims)));
        $this->assertNull($this->row($second)['google_id']);
    }

    public function testGoogleOnlyAccountMustSetAPasswordBeforeDisconnecting(): void
    {
        $claims = $this->googleClaims();
        $id = (int) $this->service()->login($this->token($claims))['user']['id'];
        $users = new User($this->pdo);

        $this->assertValidationError('google', fn () => $this->service()->unlink($id));
        $this->assertSame($claims['sub'], $this->row($id)['google_id']);

        $users->setFirstPassword($id, 'first-password-1');
        $this->assertValidationError('new_password', fn () => $users->setFirstPassword($id, 'second-password-1'));
        $this->service()->unlink($id);

        $this->assertNull($this->row($id)['google_id']);
        $this->assertNotNull($users->authenticate($claims['email'], 'first-password-1'));
    }

    public function testGoogleOnlyAccountCannotLogInWithAPassword(): void
    {
        $claims = $this->googleClaims();
        $id = (int) $this->service()->login($this->token($claims))['user']['id'];
        $users = new User($this->pdo);

        $this->assertNull($users->authenticate($claims['email'], ''));
        $this->assertNull($users->authenticate($claims['email'], 'any-password-1'));
        $this->assertValidationError('current_password', fn () => $users->changePassword($id, '', 'new-password-1'));
    }

    public function testDisconnectWithoutGoogleIsRefused(): void
    {
        $this->assertValidationError('google', fn () => $this->service()->unlink($this->createUser('plain')));
    }

    // ---- Token, nonce and rate-limit checks -------------------------------------------------------

    public function testNonceIsRequiredAndWorksOnlyOnce(): void
    {
        $claims = $this->googleClaims();
        $this->assertFails(GoogleAuthException::NONCE, fn () => $this->service()->login(FakeGoogle::token($claims)));
        $this->assertFails(GoogleAuthException::NONCE, fn () => $this->service()->login(FakeGoogle::token($claims + ['nonce' => 'made-up'])));

        $token = $this->token($claims);
        $this->service()->login($token);
        $this->assertCount(1, $this->loggedIn);

        // The same token sent again (a replay) is refused.
        $this->assertFails(GoogleAuthException::NONCE, fn () => $this->service()->login($token));
        $this->assertCount(1, $this->loggedIn);
    }

    public function testExpiredNonceIsRefused(): void
    {
        $token = $this->token($this->googleClaims());
        foreach ($_SESSION['google_nonces'] as $nonce => $expires) {
            $_SESSION['google_nonces'][$nonce] = time() - 1;
        }
        $this->assertFails(GoogleAuthException::NONCE, fn () => $this->service()->login($token));
    }

    public function testOnlyTheLastFewNoncesAreKept(): void
    {
        for ($i = 0; $i < 8; $i++) {
            GoogleAuthService::issueNonce();
        }
        $this->assertCount(5, $_SESSION['google_nonces']);
    }

    public function testRejectedTokensChangeNothing(): void
    {
        $before = (int) $this->pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
        $claims = $this->googleClaims();

        $this->assertFails(GoogleAuthException::INVALID_TOKEN, fn () => $this->service()->login('not.a.token'));
        $this->assertFails(GoogleAuthException::EXPIRED, fn () => $this->service()->login($this->token($claims + ['iat' => time() - 7200, 'exp' => time() - 3600])));
        $this->assertFails(GoogleAuthException::WRONG_AUDIENCE, fn () => $this->service()->login($this->token($claims + ['aud' => '1-other.apps.googleusercontent.com'])));
        $this->assertFails(GoogleAuthException::UNVERIFIED_EMAIL, fn () => $this->service()->login($this->token(['email_verified' => false] + $claims)));
        $this->assertFails(GoogleAuthException::WRONG_AUDIENCE, fn () => $this->service(FakeGoogle::verifier('9-ours.apps.googleusercontent.com'))->login($this->token($claims)));

        $this->assertSame($before, (int) $this->pdo->query('SELECT COUNT(*) FROM users')->fetchColumn());
        $this->assertSame([], $this->loggedIn);
    }

    public function testFailedGoogleSignInsAreRateLimited(): void
    {
        for ($i = 0; $i < 30; $i++) {
            try {
                $this->service()->login('bad.token.' . $i);
            } catch (GoogleAuthException) {
            }
        }
        $e = $this->assertFails(GoogleAuthException::RATE_LIMITED, fn () => $this->service()->login($this->token($this->googleClaims())));
        $this->assertSame(429, $e->status);
        $this->assertSame([], $this->loggedIn);
    }

    public function testNotConfiguredGoogleSignInIsRefused(): void
    {
        $this->assertFails(GoogleAuthException::NOT_CONFIGURED, fn () => $this->service(FakeGoogle::verifier(''))->login($this->token()));
    }

    public function testButtonIsHiddenWhenGoogleIsNotSetUp(): void
    {
        $previous = getenv('GOOGLE_CLIENT_ID');
        try {
            putenv('GOOGLE_CLIENT_ID=');
            $this->assertNull(GoogleAuthService::buttonData('api/google-login.php', 'continue_with'));

            putenv('GOOGLE_CLIENT_ID=' . FakeGoogle::CLIENT_ID);
            $data = GoogleAuthService::buttonData('api/google-login.php', 'signup_with', '/campuscart/sell.php');
            $this->assertSame(FakeGoogle::CLIENT_ID, $data['clientId']);
            $this->assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $data['nonce']);
            $this->assertArrayHasKey($data['nonce'], $_SESSION['google_nonces']);
            $this->assertStringEndsWith('api/google-login.php', $data['endpoint']);
        } finally {
            putenv($previous === false ? 'GOOGLE_CLIENT_ID' : 'GOOGLE_CLIENT_ID=' . $previous);
        }
    }

    // ---- The real session (separate PHP process: a session needs a fresh process) ------------

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testGoogleLoginRegeneratesTheSessionId(): void
    {
        self::startTestSession();
        $_SESSION['user_id'] = 0;
        $oldId = session_id();
        $oldCsrf = Csrf::token();

        $service = new GoogleAuthService($this->pdo, FakeGoogle::verifier(), new RateLimiter($this->limiterDir), '203.0.113.8');
        $result = $service->login($this->token($this->googleClaims()));

        $this->assertNotSame($oldId, session_id(), 'new session id after login (stops session fixation)');
        $this->assertNotSame($oldCsrf, Csrf::token(), 'new CSRF token after login');
        $this->assertSame((int) $result['user']['id'], $_SESSION['user_id']);
        $this->assertSame((int) $result['user']['id'], Auth::id());
        $this->assertFalse(Auth::isAdmin());
        session_destroy();
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testPasswordRegistrationAndLoginStillWork(): void
    {
        self::startTestSession();
        $auth = new AuthService($this->pdo, new RateLimiter($this->limiterDir), '203.0.113.9');
        $email = $this->uniqueEmail('classic');

        $before = session_id();
        $user = $auth->register(['name' => 'Classic Student', 'email' => $email, 'password' => self::PASSWORD, 'password_confirm' => self::PASSWORD]);
        $this->assertNotSame($before, session_id());
        $this->assertSame('user', $user['role']);
        $this->assertSame(1, (int) $user['has_password']);
        $this->assertSame(0, (int) $user['google_linked']);

        Auth::logout();
        self::startTestSession();
        $before = session_id();
        $again = $auth->login(['email' => $email, 'password' => self::PASSWORD]);
        $this->assertSame($user['id'], $again['id']);
        $this->assertNotSame($before, session_id());

        $this->assertValidationError('form', fn () => $auth->login(['email' => $email, 'password' => 'wrong-password']));
        session_destroy();
    }

    /** A cookie-less session for the command line (the web uses Auth::startSession()). */
    private static function startTestSession(): void
    {
        ini_set('session.use_cookies', '0');
        ini_set('session.cache_limiter', '');
        session_save_path(sys_get_temp_dir());
        session_start();
    }
}
