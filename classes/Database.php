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
            self::initCommandAttribute() => "SET SESSION sql_mode = 'STRICT_ALL_TABLES,"
                . "NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION', "
                // MySQL shows TIMESTAMP values (stored in UTC) in PHP's timezone, so a time
                // written by MySQL means the same moment when PHP reads it (e.g. "2 hours ago").
                . "time_zone = '" . self::phpUtcOffset() . "'",
        ];

        try {
            return new PDO($dsn, $config['user'], $config['password'], $options);
        } catch (PDOException $e) {
            // The real reason goes to the log; the user sees a friendly message.
            error_log('Database connection failed: ' . $e->getMessage());
            throw new RuntimeException('Could not connect to the database. Is MySQL running in XAMPP?');
        }
    }

    /**
     * PHP's current UTC offset, e.g. "+06:00". An offset works on every MySQL/MariaDB server
     * (zone names such as "Asia/Dhaka" need time zone tables, which XAMPP does not load).
     */
    private static function phpUtcOffset(): string
    {
        return (new DateTimeImmutable())->format('P');
    }

    /**
     * PHP 8.4 added Pdo\Mysql::ATTR_INIT_COMMAND and PHP 8.5 deprecates the old
     * PDO::MYSQL_ATTR_INIT_COMMAND. Use the new name when it exists, so the same
     * code runs without warnings on PHP 8.2 (Docker, CI) and PHP 8.5 (XAMPP).
     */
    private static function initCommandAttribute(): int
    {
        return defined('Pdo\Mysql::ATTR_INIT_COMMAND')
            ? constant('Pdo\Mysql::ATTR_INIT_COMMAND')
            : constant('PDO::MYSQL_ATTR_INIT_COMMAND');
    }
}
