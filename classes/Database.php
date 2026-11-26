<?php

declare(strict_types=1);

/**
 * Creates the single PDO connection used during one request.
 *
 * Usage:  $pdo = Database::connection();
 *         $users = new User($pdo);
 *
 * Model classes receive the PDO object in their constructor instead of
 * connecting themselves, so there is exactly one place that knows how
 * to connect (this class) and one connection per request.
 */
class Database
{
    private static ?PDO $pdo = null;

    public static function connection(): PDO
    {
        if (self::$pdo === null) {
            self::$pdo = self::connect();
        }
        return self::$pdo;
    }

    private static function connect(): PDO
    {
        $config = require APP_ROOT . '/config/database.php';

        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=%s',
            $config['host'],
            $config['port'],
            $config['name'],
            $config['charset']
        );

        $options = [
            // Throw exceptions on SQL errors instead of failing silently
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            // Rows come back as ['column' => value] arrays
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            // Use real server-side prepared statements
            PDO::ATTR_EMULATE_PREPARES   => false,
            // XAMPP's MariaDB is not in strict mode by default, which silently
            // turns invalid ENUM values into '' and truncates long strings.
            // Strict mode makes the database reject bad data instead.
            PDO::MYSQL_ATTR_INIT_COMMAND => "SET SESSION sql_mode = 'STRICT_ALL_TABLES,"
                . "NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'",
        ];

        try {
            return new PDO($dsn, $config['user'], $config['password'], $options);
        } catch (PDOException $e) {
            // The real reason goes to the log; the user sees a friendly message.
            error_log('Database connection failed: ' . $e->getMessage());
            throw new RuntimeException('Could not connect to the database. Is MySQL running in XAMPP?');
        }
    }
}
