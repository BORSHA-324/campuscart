<?php

/*
 * GET api/search.php?q=&category=&min_price=&max_price=&condition=&sort=&page=
 * Returns real available listings as rendered card HTML + counts (used by browse.js).
 */

declare(strict_types=1);

require __DIR__ . '/../includes/api.php';

$pdo = Database::connection();
$filters = SearchFilters::fromArray($_GET);
$result = (new Listing($pdo))->search($filters);
$loggedIn = Auth::check();
$favoriteIds = $loggedIn ? (new Favorite($pdo))->favoriteIdsAmong(Auth::id(), array_column($result['items'], 'id')) : [];
$pagePath = 'browse.php';

// Render the same partial the page uses, so the markup exists in one place only.
ob_start();
require __DIR__ . '/../includes/partials/search-results.php';
$html = (string) ob_get_clean();

json_response([
    'ok'    => true,
    'html'  => $html,
    'total' => $result['total'],
    'page'  => $result['page'],
    'pages' => $result['pages'],
    'query' => $filters->toQuery(),
]);
