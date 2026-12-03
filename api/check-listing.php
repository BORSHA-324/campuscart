<?php

/*
 * POST api/check-listing.php  {listing_id}
 * AI feature 4 - Suspicious listing detector. Administrators only.
 * Returns hints; it never hides, deletes or bans anything by itself.
 */

declare(strict_types=1);

require __DIR__ . '/../includes/api.php';

api_require_post();
$admin = api_require_admin();
$listingId = int_param(api_input(), 'listing_id');
if ($listingId === null) {
    json_error('Invalid request.', 422);
}

$controller = new AIController(Database::connection(), AIService::fromEnv(), RateLimiter::default(), 'user:' . $admin['id']);
try {
    $check = $controller->checkListing($listingId);
} catch (ValidationException $e) {
    json_error($e->getMessage(), 404);
} catch (AIException $e) {
    json_error($e->getMessage(), $e->reason === AIException::RATE_LIMITED ? 429 : 503, ['reason' => $e->reason]);
}

json_response(['ok' => true, 'check' => $check]);
