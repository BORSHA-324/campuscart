<?php

/*
 * Helper for the concurrency test in classes_test.php.
 * Waits until a shared start time, then files one report, and prints the
 * outcome as JSON. Several of these run at the same moment as separate
 * processes, each with its own database connection.
 *
 * Usage: php report_worker.php <listingId> <reporterId> <startTimeFloat>
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli' || $argc !== 4) {
    exit(2);
}

require_once __DIR__ . '/../../includes/bootstrap.php';

[$listingId, $reporterId, $startAt] = [(int) $argv[1], (int) $argv[2], (float) $argv[3]];

$pdo = Database::connection(); // connect before waiting, so all start together
while (microtime(true) < $startAt) {
    usleep(500);
}

try {
    $result = (new Report($pdo))->create($listingId, $reporterId, 'Concurrent test report');
    echo json_encode(['ok' => true, 'hidden' => $result['hidden']]);
} catch (ValidationException $e) {
    echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
}
