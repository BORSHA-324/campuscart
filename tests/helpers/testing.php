<?php

/*
 * Tiny test helpers shared by the command-line test scripts.
 * (Kept deliberately small instead of installing PHPUnit.)
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../../includes/bootstrap.php';

$GLOBALS['passed'] = 0;
$GLOBALS['failed'] = 0;

function run_test(string $name, callable $body): void
{
    try {
        $body();
        echo "  PASS  $name\n";
        $GLOBALS['passed']++;
    } catch (Throwable $e) {
        echo "  FAIL  $name\n        " . get_class($e) . ': ' . $e->getMessage() . "\n";
        $GLOBALS['failed']++;
    }
}

function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

/** Asserts that $body throws a ValidationException with an error for $field. */
function expect_validation(callable $body, string $field): void
{
    try {
        $body();
    } catch (ValidationException $e) {
        if (array_key_exists($field, $e->getErrors())) {
            return;
        }
        throw new RuntimeException("Expected an error for '$field', got: " . json_encode($e->getErrors()));
    }
    throw new RuntimeException("Expected a ValidationException for '$field', but nothing was thrown");
}

/** Asserts that $body throws a PDOException with this MySQL error number. */
function expect_sql_error(callable $body, int $errorNumber): void
{
    try {
        $body();
    } catch (PDOException $e) {
        $actual = (int) ($e->errorInfo[1] ?? 0);
        if ($actual === $errorNumber) {
            return;
        }
        throw new RuntimeException("Expected SQL error $errorNumber, got $actual: " . $e->getMessage());
    }
    throw new RuntimeException("Expected SQL error $errorNumber, but the statement succeeded");
}

function finish_tests(): never
{
    echo "\nResult: {$GLOBALS['passed']} passed, {$GLOBALS['failed']} failed\n\n";
    exit($GLOBALS['failed'] === 0 ? 0 : 1);
}
