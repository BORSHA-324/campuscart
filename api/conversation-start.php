<?php

/*
 * POST api/conversation-start.php  {listing_id}
 * Starts the buyer's private chat with the seller of a listing, or returns the
 * existing one. Requires login and a CSRF token. Answers {ok, conversation_id, url}.
 */

declare(strict_types=1);

require __DIR__ . '/../includes/api.php';

api_require_post();
$user = api_require_login();
$input = api_input();

// 30 new chats per user per hour is plenty for real use and stops spam bots.
$limiter = RateLimiter::default();
if (!$limiter->attempt('chat-start:' . $user['id'], 30, 3600)) {
    api_rate_limited($limiter->retryAfter('chat-start:' . $user['id'], 3600));
}

$listingId = int_param($input, 'listing_id');
if ($listingId === null) {
    json_error('Invalid request.', 422);
}

try {
    $id = (new Conversation(Database::connection()))->start($listingId, (int) $user['id']);
} catch (ValidationException $e) {
    json_error($e->getMessage(), 422, ['errors' => $e->getErrors()]);
}

json_response(['ok' => true, 'conversation_id' => $id, 'url' => url('messages.php', ['c' => $id])]);
