<?php

declare(strict_types=1);

/** Registration, login, profile and role rules against the real database. */
final class UserTest extends IntegrationTestCase
{
    private User $users;

    protected function setUp(): void
    {
        parent::setUp();
        $this->users = new User($this->pdo);
    }

    public function testRegisterCreatesANormalUserWithABcryptHash(): void
    {
        $id = $this->createUser();
        $row = $this->pdo->query("SELECT role, password_hash FROM users WHERE id = $id")->fetch();

        $this->assertSame('user', $row['role']);
        $this->assertNotSame(self::PASSWORD, $row['password_hash']);
        $this->assertSame('bcrypt', password_get_info($row['password_hash'])['algoName']);
    }

    public function testHashCostIsFixedAndMatchesTheDummyHash(): void
    {
        // PHP 8.2 defaults to cost 10, PHP 8.4+ to 12. The app fixes it at 12 so the
        // dummy hash used for unknown emails is exactly as slow as a real one.
        $id = $this->createUser();
        $hash = $this->pdo->query("SELECT password_hash FROM users WHERE id = $id")->fetchColumn();
        $dummy = (new ReflectionClassConstant(User::class, 'DUMMY_HASH'))->getValue();

        $this->assertSame(12, password_get_info($hash)['options']['cost']);
        $this->assertSame(12, password_get_info($dummy)['options']['cost']);
    }

    public function testOldCost10HashIsUpgradedOnLogin(): void
    {
        $email = $this->uniqueEmail();
        $id = $this->users->register('Rehash Test', $email, self::PASSWORD);
        $this->pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
            ->execute([password_hash(self::PASSWORD, PASSWORD_BCRYPT, ['cost' => 10]), $id]);

        $this->assertNotNull($this->users->authenticate($email, self::PASSWORD));

        $hash = $this->pdo->query("SELECT password_hash FROM users WHERE id = $id")->fetchColumn();
        $this->assertSame(12, password_get_info($hash)['options']['cost']);
    }

    public function testDuplicateEmailIsRejectedEvenWithDifferentCase(): void
    {
        $email = $this->uniqueEmail();
        $this->users->register('First Student', $email, self::PASSWORD);

        $this->assertValidationError('email', fn () => $this->users->register('Second', '  ' . strtoupper($email), self::PASSWORD));
    }

    public function testInvalidRegistrationIsNotSaved(): void
    {
        $before = $this->users->count();
        $this->assertValidationError('password', fn () => $this->users->register('Valid Name', $this->uniqueEmail(), 'short'));
        $this->assertSame($before, $this->users->count());
    }

    public function testAuthenticateWithCorrectPasswordReturnsUserWithoutHash(): void
    {
        $email = $this->uniqueEmail();
        $id = $this->users->register('Login Test', $email, self::PASSWORD);

        $user = $this->users->authenticate(strtoupper($email), self::PASSWORD);

        $this->assertNotNull($user);
        $this->assertSame($id, (int) $user['id']);
        $this->assertArrayNotHasKey('password_hash', $user);
    }

    public function testAuthenticateFailsForWrongPasswordAndUnknownEmail(): void
    {
        $email = $this->uniqueEmail();
        $this->users->register('Login Test', $email, self::PASSWORD);

        $this->assertNull($this->users->authenticate($email, 'wrong-password'));
        $this->assertNull($this->users->authenticate('nobody' . self::TEST_DOMAIN, self::PASSWORD));
    }

    public function testUnknownEmailTakesAboutAsLongAsWrongPassword(): void
    {
        $email = $this->uniqueEmail();
        $this->users->register('Timing Test', $email, self::PASSWORD);

        $measure = function (string $e): float {
            $start = hrtime(true);
            $this->users->authenticate($e, 'wrong-password');
            return (hrtime(true) - $start) / 1e6;
        };
        $wrongPassword = $measure($email);
        $unknownEmail = $measure('ghost' . self::TEST_DOMAIN);

        // Both run password_verify(); without the dummy hash an unknown email would return in ~0 ms.
        $this->assertGreaterThan($wrongPassword * 0.5, $unknownEmail);
    }

    public function testChangePasswordRequiresTheCurrentPassword(): void
    {
        $email = $this->uniqueEmail();
        $id = $this->users->register('Password Test', $email, self::PASSWORD);

        $this->assertValidationError('current_password', fn () => $this->users->changePassword($id, 'wrong', 'new-password-9'));
        $this->assertValidationError('new_password', fn () => $this->users->changePassword($id, self::PASSWORD, 'short'));
        $this->assertValidationError('new_password', fn () => $this->users->changePassword($id, self::PASSWORD, self::PASSWORD));

        $this->users->changePassword($id, self::PASSWORD, 'new-password-9');
        $this->assertNotNull($this->users->authenticate($email, 'new-password-9'));
        $this->assertNull($this->users->authenticate($email, self::PASSWORD));
    }

    public function testUpdateNameValidatesAndSaves(): void
    {
        $id = $this->createUser();
        $this->users->updateName($id, '  Renamed   Student ');
        $this->assertSame('Renamed Student', $this->users->findById($id)['name']);
        $this->assertValidationError('name', fn () => $this->users->updateName($id, ''));
    }

    public function testRoleChangesAndLastAdminProtection(): void
    {
        if ($this->users->countAdmins() > 0) {
            // With a real admin present we can still check promote/demote of a test user.
            $id = $this->createUser();
            $this->users->setRole($id, 'admin');
            $this->assertSame('admin', $this->users->findById($id)['role']);
            $this->users->setRole($id, 'user');
            $this->assertSame('user', $this->users->findById($id)['role']);
            return;
        }
        $id = $this->createUser('admin');
        $this->users->setRole($id, 'admin');
        $this->assertValidationError('role', fn () => $this->users->setRole($id, 'user'));
        $this->assertValidationError('user', fn () => $this->users->delete($id));
        $this->pdo->exec("UPDATE users SET role = 'user' WHERE id = $id");
    }

    public function testUnknownRoleIsRejected(): void
    {
        $id = $this->createUser();
        $this->assertValidationError('role', fn () => $this->users->setRole($id, 'superuser'));
    }

    public function testDeleteReturnsImagePathsAndCascades(): void
    {
        $seller = $this->createUser();
        $listingId = $this->createListing($seller);
        $path = self::randomImagePath();
        (new Listing($this->pdo))->addImage($listingId, $seller, $path);

        $this->assertSame([$path], $this->users->delete($seller));
        $this->assertNull($this->users->findById($seller));
        $this->assertNull((new Listing($this->pdo))->findById($listingId));
    }
}
