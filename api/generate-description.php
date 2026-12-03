<?php

/*
 * POST api/generate-description.php  {title, category_id, item_condition, details}
 * AI feature 2 - Description generator. The text is only a suggestion: the
 * seller reviews and edits it before anything is saved.
 */

declare(strict_types=1);

require __DIR__ . '/../includes/api.php';

api_require_post();
$user = api_require_login();

$controller = new AIController(Database::connection(), AIService::fromEnv(), RateLimiter::default(), 'user:' . $user['id']);
try {
    $description = $controller->generateDescription(api_input());
} catch (ValidationException $e) {
    json_error($e->getMessage(), 422);
} catch (AIException $e) {
    json_error($e->getMessage(), $e->reason === AIException::RATE_LIMITED ? 429 : 503, ['reason' => $e->reason]);
}

json_response(['ok' => true, 'description' => $description]);
