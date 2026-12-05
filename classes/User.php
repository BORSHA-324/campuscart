<?php

declare(strict_types=1);

/**
 * Data access and rules for the users table.
 * Methods that return users never include password_hash, except the
 * private lookup used for login.
 */
class User
{
    private const PUBLIC_COLUMNS = 'id, name, email, role, created_at';

    /**
     * bcrypt cost, fixed on purpose: PHP 8.2 uses 10 by default but PHP 8.4+ uses 12.
     * A fixed value keeps XAMPP, Docker and CI identical, and keeps DUMMY_HASH below
     * exactly as slow to check as a real password (otherwise the timing protection fails).
     */
    private const HASH_OPTIONS = ['cost' => 12];

    /** A real cost-12 bcrypt hash of a random throwaway string; it matches no account. */
    private const DUMMY_HASH = '$2y$12$b9KDkWCkixc4UyLfR6mohOBb0fMCajrceXZ6ZpT5RuSXc8NQh7Chm';

    public function __construct(private PDO $pdo)
    {
    }

    /**
     * Creates an account and returns its id.
     * The role is not a parameter on purpose: every registration is a 'user'.
     */
    public function register(string $name, string $email, string $password): int
    {
        $name   = UserValidator::normaliseName($name);
        $email  = UserValidator::normaliseEmail($email);
        $errors = UserValidator::registration($name, $email, $password);
        if (!$errors && $this->emailExists($email)) {
            $errors['email'] = 'An account with this email already exists.';
        }
        if ($errors) {
            throw new ValidationException($errors);
        }

        try {
            $stmt = $this->pdo->prepare(
                'INSERT INTO users (name, email, password_hash) VALUES (:name, :email, :hash)'
            );
            $stmt->execute([
                'name'  => $name,
                'email' => $email,
                'hash'  => self::hashPassword($password),
            ]);
        } catch (PDOException $e) {
            // Two sign-ups with the same email at the same moment: the UNIQUE key decides.
            if (($e->errorInfo[1] ?? 0) === 1062) {
                throw new ValidationException(['email' => 'An account with this email already exists.']);
            }
            throw $e;
        }

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * Returns the user (without password hash) when email and password match, otherwise null.
     */
    public function authenticate(string $email, string $password): ?array
    {
        $stmt = $this->pdo->prepare('SELECT id, password_hash FROM users WHERE email = :email');
        $stmt->execute(['email' => UserValidator::normaliseEmail($email)]);
        $row = $stmt->fetch();

        if ($row === false) {
            // Verify against a dummy hash anyway so a wrong email takes as long
            // as a wrong password (prevents discovering emails by timing).
            password_verify($password, self::DUMMY_HASH);
            return null;
        }
        if (!password_verify($password, $row['password_hash'])) {
            return null;
        }

        // Upgrade the hash automatically if the algorithm or cost changes
        // (e.g. old cost-10 hashes are upgraded to cost 12 on the next login).
        if (password_needs_rehash($row['password_hash'], PASSWORD_DEFAULT, self::HASH_OPTIONS)) {
            $this->savePasswordHash((int) $row['id'], self::hashPassword($password));
        }

        return $this->findById((int) $row['id']);
    }

    public function findById(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT ' . self::PUBLIC_COLUMNS . ' FROM users WHERE id = :id');
        $stmt->execute(['id' => $id]);
        return $stmt->fetch() ?: null;
    }

    public function emailExists(string $email): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM users WHERE email = :email');
        $stmt->execute(['email' => UserValidator::normaliseEmail($email)]);
        return $stmt->fetchColumn() !== false;
    }

    public function updateName(int $id, string $name): void
    {
        $name = UserValidator::normaliseName($name);
        if ($errors = UserValidator::name($name)) {
            throw new ValidationException($errors);
        }
        $stmt = $this->pdo->prepare('UPDATE users SET name = :name WHERE id = :id');
        $stmt->execute(['name' => $name, 'id' => $id]);
    }

    public function changePassword(int $id, string $currentPassword, string $newPassword): void
    {
        $stmt = $this->pdo->prepare('SELECT password_hash FROM users WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $hash = $stmt->fetchColumn();

        if ($hash === false || !password_verify($currentPassword, $hash)) {
            throw new ValidationException(['current_password' => 'Your current password is incorrect.']);
        }
        if ($errors = UserValidator::password($newPassword, 'new_password')) {
            throw new ValidationException($errors);
        }
        if (password_verify($newPassword, $hash)) {
            throw new ValidationException(['new_password' => 'The new password must be different from the current one.']);
        }

        $this->savePasswordHash($id, self::hashPassword($newPassword));
    }

    /** All users with how many listings each has (admin page). */
    public function getAllWithListingCounts(): array
    {
        return $this->pdo->query(
            'SELECT u.id, u.name, u.email, u.role, u.created_at, COUNT(l.id) AS listing_count
             FROM users u
             LEFT JOIN listings l ON l.seller_id = u.id
             GROUP BY u.id
             ORDER BY u.created_at DESC'
        )->fetchAll();
    }

    public function count(): int
    {
        return (int) $this->pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
    }

    public function countAdmins(): int
    {
        return (int) $this->pdo->query("SELECT COUNT(*) FROM users WHERE role = 'admin'")->fetchColumn();
    }

    /** Changes a user's role. Refuses to remove the last remaining admin. */
    public function setRole(int $id, string $role): void
    {
        if (!in_array($role, ['user', 'admin'], true)) {
            throw new ValidationException(['role' => 'Unknown role.']);
        }
        $user = $this->findById($id);
        if ($user === null) {
            throw new ValidationException(['user' => 'User not found.']);
        }
        if ($user['role'] === 'admin' && $role === 'user' && $this->countAdmins() <= 1) {
            throw new ValidationException(['role' => 'You cannot remove the last administrator.']);
        }
        $this->pdo->prepare('UPDATE users SET role = :role WHERE id = :id')
            ->execute(['role' => $role, 'id' => $id]);
    }

    /**
     * Deletes a user. Their listings, favorites and reports are removed by the
     * database (ON DELETE CASCADE). Returns the image paths of their listings
     * so the caller can delete the files from disk.
     */
    public function delete(int $id): array
    {
        $user = $this->findById($id);
        if ($user === null) {
            throw new ValidationException(['user' => 'User not found.']);
        }
        if ($user['role'] === 'admin' && $this->countAdmins() <= 1) {
            throw new ValidationException(['user' => 'You cannot delete the last administrator.']);
        }

        $stmt = $this->pdo->prepare(
            'SELECT li.file_path FROM listing_images li
             JOIN listings l ON l.id = li.listing_id
             WHERE l.seller_id = :id'
        );
        $stmt->execute(['id' => $id]);
        $paths = $stmt->fetchAll(PDO::FETCH_COLUMN);

        $this->pdo->prepare('DELETE FROM users WHERE id = :id')->execute(['id' => $id]);
        return $paths;
    }

    private function savePasswordHash(int $id, string $hash): void
    {
        $this->pdo->prepare('UPDATE users SET password_hash = :hash WHERE id = :id')
            ->execute(['hash' => $hash, 'id' => $id]);
    }

    private static function hashPassword(string $password): string
    {
        return password_hash($password, PASSWORD_DEFAULT, self::HASH_OPTIONS);
    }
}
