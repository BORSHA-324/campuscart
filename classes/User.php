<?php

declare(strict_types=1);

/**
 * Data access and rules for the users table.
 * Methods that return users never include password_hash, except the
 * private lookup used for login.
 */
class User
{
    public const MIN_PASSWORD_LENGTH = 8;
    private const PUBLIC_COLUMNS = 'id, name, email, role, created_at';

    public function __construct(private PDO $pdo)
    {
    }

    /**
     * Creates an account and returns its id.
     * The role is not a parameter on purpose: every registration is a 'user'.
     */
    public function register(string $name, string $email, string $password): int
    {
        $name  = trim($name);
        $email = self::normaliseEmail($email);

        $errors = array_merge(
            self::validateName($name),
            self::validateEmail($email),
            self::validatePassword($password)
        );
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
                'hash'  => password_hash($password, PASSWORD_DEFAULT),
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
        $stmt->execute(['email' => self::normaliseEmail($email)]);
        $row = $stmt->fetch();

        if ($row === false) {
            // Verify against a dummy hash anyway so a wrong email takes as long
            // as a wrong password (prevents discovering emails by timing).
            // (A real bcrypt hash of a throwaway string; it matches no account.)
            password_verify($password, '$2y$10$oXfj9qoXXMymzCoBu1GP7.HvMpfd6LYCZQcDkoYcWnq9JDlL0K.va');
            return null;
        }
        if (!password_verify($password, $row['password_hash'])) {
            return null;
        }

        // Upgrade the hash automatically if PHP's default algorithm changes.
        if (password_needs_rehash($row['password_hash'], PASSWORD_DEFAULT)) {
            $this->savePasswordHash((int) $row['id'], password_hash($password, PASSWORD_DEFAULT));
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
        $stmt->execute(['email' => self::normaliseEmail($email)]);
        return $stmt->fetchColumn() !== false;
    }

    public function updateName(int $id, string $name): void
    {
        $name = trim($name);
        if ($errors = self::validateName($name)) {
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
        if ($errors = self::validatePassword($newPassword, 'new_password')) {
            throw new ValidationException($errors);
        }
        if (password_verify($newPassword, $hash)) {
            throw new ValidationException(['new_password' => 'The new password must be different from the current one.']);
        }

        $this->savePasswordHash($id, password_hash($newPassword, PASSWORD_DEFAULT));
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

    // --- Validation helpers (return field => message, empty array when valid) ---

    private static function normaliseEmail(string $email): string
    {
        return strtolower(trim($email));
    }

    private static function validateName(string $name): array
    {
        $length = mb_strlen($name);
        if ($length < 2 || $length > 100) {
            return ['name' => 'Name must be between 2 and 100 characters.'];
        }
        return [];
    }

    private static function validateEmail(string $email): array
    {
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 150) {
            return ['email' => 'Please enter a valid email address.'];
        }
        return [];
    }

    private static function validatePassword(string $password, string $field = 'password'): array
    {
        if (strlen($password) < self::MIN_PASSWORD_LENGTH) {
            return [$field => 'Password must be at least ' . self::MIN_PASSWORD_LENGTH . ' characters.'];
        }
        // bcrypt only uses the first 72 bytes; longer input would be silently cut.
        if (strlen($password) > 72) {
            return [$field => 'Password must be 72 characters or fewer.'];
        }
        return [];
    }
}
