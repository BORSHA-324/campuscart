<?php

/*
 * PHPUnit bootstrap: loads the same class loader and .env as the application,
 * but without the web error page (PHPUnit reports errors itself).
 */

declare(strict_types=1);

define('PHPUNIT_RUNNING', true);

require __DIR__ . '/../includes/bootstrap.php';

// Expected errors logged by tests (e.g. simulated AI failures) go to a file, not the console.
ini_set('error_log', sys_get_temp_dir() . '/campuscart-phpunit.log');
require __DIR__ . '/Integration/IntegrationTestCase.php';
require __DIR__ . '/Support/FakeGoogle.php';
