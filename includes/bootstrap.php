<?php

/*
 * Core setup shared by web pages, API endpoints, CLI scripts and tests:
 * class loading, configuration and safe error handling.
 * Web pages include includes/app.php, which loads this file and adds sessions.
 */

declare(strict_types=1);

if (!defined('APP_ROOT')) {
    define('APP_ROOT', dirname(__DIR__));
}

// Composer packages (Dompdf for PDF export).
if (is_file(APP_ROOT . '/vendor/autoload.php')) {
    require_once APP_ROOT . '/vendor/autoload.php';
}

// Load a class the first time it is used, from core/ClassName.php (framework parts:
// Database, Auth, View, Controller, ...), models/ClassName.php (data and business rules)
// or controllers/ClassName.php (request handlers, added from MVC Phase 2 on).
spl_autoload_register(function (string $class): void {
    if (!preg_match('/^[A-Za-z][A-Za-z0-9]*$/', $class)) {
        return; // only plain class names, never paths
    }
    foreach (['core', 'models', 'controllers'] as $folder) {
        $file = APP_ROOT . '/' . $folder . '/' . $class . '.php';
        if (is_file($file)) {
            require $file;
            return;
        }
    }
});

if (!Env::isLoaded()) {
    Env::load(APP_ROOT . '/.env');
}

// One timezone for the whole application. Without this PHP uses php.ini's zone (XAMPP ships
// Europe/Berlin) while MySQL uses the computer's zone, so times read from the database were
// hours off. Database::connect() gives every MySQL connection this same zone.
$appTimezone = Env::get('APP_TIMEZONE', 'Asia/Dhaka');
try {
    new DateTimeZone($appTimezone);
} catch (Exception $e) {
    error_log("CampusCart: unknown APP_TIMEZONE '$appTimezone', using UTC");
    $appTimezone = 'UTC';
}
date_default_timezone_set($appTimezone);
unset($appTimezone);

// Errors: always log them; only show details when APP_DEBUG=true.
$debug = Env::getBool('APP_DEBUG');
error_reporting(E_ALL);
ini_set('display_errors', $debug ? '1' : '0');
ini_set('log_errors', '1');

// Production: keep PHP errors in storage/logs/ (blocked from the web by .htaccess).
// Not for the command line or PHPUnit, and not when APP_DEBUG=true (local XAMPP).
if (!$debug && PHP_SAPI !== 'cli') {
    $logDir = APP_ROOT . '/storage/logs';
    if (is_dir($logDir) || @mkdir($logDir, 0775, true)) {
        ini_set('error_log', $logDir . '/php-errors.log');
    }
    unset($logDir);
}

if (!defined('PHPUNIT_RUNNING')) {
    set_exception_handler(function (Throwable $e) use ($debug): void {
        error_log('Uncaught ' . get_class($e) . ': ' . $e->getMessage()
            . ' in ' . $e->getFile() . ':' . $e->getLine());

        if (PHP_SAPI === 'cli') {
            fwrite(STDERR, 'Error: ' . $e->getMessage() . PHP_EOL);
            exit(1);
        }

        if (!headers_sent()) {
            http_response_code(500);
        }
        // Never show SQL errors, file paths or stack traces to visitors.
        $message = $debug
            ? get_class($e) . ': ' . $e->getMessage()
            : 'Something went wrong on our side. Please try again in a moment.';

        $wantsJson = str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json')
            || str_contains($_SERVER['SCRIPT_NAME'] ?? '', '/api/');
        if ($wantsJson) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'error' => $message]);
            return;
        }
        echo '<!doctype html><meta charset="utf-8"><title>Error - CampusCart</title>'
            . '<p style="font-family:system-ui;padding:2rem">' . htmlspecialchars($message) . '</p>';
    });
}
