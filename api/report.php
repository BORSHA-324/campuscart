<?php

/*
 * POST api/report.php  {listing_id, reason}
 * One report per user per listing; the 3rd distinct report hides the listing.
 */

declare(strict_types=1);

require __DIR__ . '/../includes/api.php';

api_require_post();
$user = api_require_login();
$input = api_input();

// Limit report spam: 20 reports per user per hour.
$limiter = RateLimiter::default();
if (!$limiter->attempt('report:' . $user['id'], 20, 3600)) {
    api_rate_limited($limiter->retryAfter('report:' . $user['id'], 3600));
}

$listingId = int_param($input, 'listing_id');
if ($listingId === null) {
    json_error('Invalid request.', 422);
}

try {
    $result = (new Report(Database::connection()))->create($listingId, (int) $user['id'], (string) ($input['reason'] ?? ''));
} catch (ValidationException $e) {
    json_error($e->getMessage(), 422, ['errors' => $e->getErrors()]);
}

json_response([
    'ok'      => true,
    'hidden'  => $result['hidden'],
    'message' => 'Thank you. Your report was sent to the administrators.',
]);
