<?php

/*
 * POST api/suggest-price.php  {title, category_id, item_condition, description, listing_id?}
 * AI feature 1 - Price advisor (falls back to statistics of real listings).
 */

declare(strict_types=1);

require __DIR__ . '/../includes/api.php';

api_require_post();
$user = api_require_login();

$controller = new AIController(Database::connection(), AIService::fromEnv(), RateLimiter::default(), 'user:' . $user['id']);
try {
    $advice = $controller->suggestPrice(api_input());
} catch (ValidationException $e) {
    json_error($e->getMessage(), 422);
} catch (AIException $e) {
    json_error($e->getMessage(), $e->reason === AIException::RATE_LIMITED ? 429 : 503, ['reason' => $e->reason]);
}

json_response(['ok' => true, 'advice' => $advice + ['currency' => Env::get('CURRENCY_SYMBOL', '৳')]]);
