<?php

/*
 * GET api/smart-search.php?q=need programming books for first semester CSE&page=1
 * AI feature 3 - Smart search. Results are always real listings from MySQL.
 */

declare(strict_types=1);

require __DIR__ . '/../includes/api.php';

$pdo = Database::connection();
$query = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 200);
$page = int_param($_GET, 'page') ?? 1;
$loggedIn = Auth::check();

$controller = new AIController($pdo, AIService::fromEnv(), RateLimiter::default(), $loggedIn ? 'user:' . Auth::id() : 'ip:' . client_ip());
try {
    $outcome = $controller->searchListings($query, $page);
} catch (ValidationException $e) {
    json_error($e->getMessage(), 422);
}

ob_start();
require __DIR__ . '/../includes/partials/ai-search-results.php';
$html = (string) ob_get_clean();

json_response([
    'ok'             => true,
    'html'           => $html,
    'source'         => $outcome['source'],
    'interpretation' => $outcome['interpretation'],
    'total'          => $outcome['result']['total'],
]);
