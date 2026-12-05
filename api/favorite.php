<?php

/*
 * POST api/favorite.php  {listing_id, action: "add" | "remove"}
 * Requires login and a CSRF token.
 */

declare(strict_types=1);

require __DIR__ . '/../includes/api.php';

api_require_post();
$user = api_require_login();
$input = api_input();

$listingId = int_param($input, 'listing_id');
$action = (string) ($input['action'] ?? '');
if ($listingId === null || !in_array($action, ['add', 'remove'], true)) {
    json_error('Invalid request.', 422);
}

$favorites = new Favorite(Database::connection());

if ($action === 'remove') {
    $favorites->remove((int) $user['id'], $listingId);
    json_response(['ok' => true, 'favorited' => false, 'message' => 'Removed from favorites.']);
}

$result = $favorites->add((int) $user['id'], $listingId);
if ($result === Favorite::UNAVAILABLE) {
    json_error('This item is no longer available, so it cannot be saved.', 409);
}
json_response([
    'ok'        => true,
    'favorited' => true,
    'message'   => $result === Favorite::ADDED ? 'Saved to your favorites.' : 'Already in your favorites.',
]);
