<?php

/*
 * Loaded at the top of every page, API endpoint and CLI script.
 * Sets up class loading, configuration and safe error handling.
 */

declare(strict_types=1);

define('APP_ROOT', dirname(__DIR__));

// Load classes/ClassName.php automatically the first time a class is used.
spl_autoload_register(function (string $class): void {
    if (!preg_match('/^[A-Za-z][A-Za-z0-9]*$/', $class)) {
        return; // only plain class names, never paths
    }
    $file = APP_ROOT . '/classes/' . $class . '.php';
    if (is_file($file)) {
        require $file;
    }
});

Env::load(APP_ROOT . '/.env');

// Errors: always log them; only show details when APP_DEBUG=true.
$debug = Env::getBool('APP_DEBUG');
error_reporting(E_ALL);
ini_set('display_errors', $debug ? '1' : '0');
ini_set('log_errors', '1');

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
    echo '<!doctype html><meta charset="utf-8"><title>Error</title>'
        . '<p style="font-family:system-ui;padding:2rem">' . htmlspecialchars($message) . '</p>';
});
