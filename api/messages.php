<?php

/*
 * GET  api/messages.php?conversation_id=5[&after=120]
 *      Messages of one of your conversations (only newer than "after" if given).
 *      Also marks the other person's messages as read.
 * POST api/messages.php  {conversation_id, body}   (CSRF token required)
 *      Sends a message.
 *
 * Only the buyer and the seller of a conversation get an answer; for anyone
 * else it does not exist (404).
 */

declare(strict_types=1);

require __DIR__ . '/../includes/api.php';

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($method === 'POST') {
    api_require_post();
} elseif ($method !== 'GET') {
    header('Allow: GET, POST');
    json_error('Method not allowed.', 405);
}
$user = api_require_login();
$userId = (int) $user['id'];
$conversations = new Conversation(Database::connection());

if ($method === 'GET') {
    $conversationId = int_param($_GET, 'conversation_id');
    $conversation = $conversationId ? $conversations->findForUser($conversationId, $userId) : null;
    if ($conversation === null) {
        json_error(Conversation::NOT_FOUND, 404);
    }
    $after = int_param($_GET, 'after') ?? 0;
    $messages = $conversations->messages($conversationId, $userId, $after);
    $conversations->markRead($conversationId, $userId);

    json_response([
        'ok'        => true,
        'messages'  => array_map(fn (array $m) => Conversation::present($m, $userId), $messages),
        'can_reply' => $conversation['can_reply'],
        'unread'    => $conversations->unreadCount($userId),
    ]);
}

// POST: send a message. 30 per minute per user stops flooding.
$limiter = RateLimiter::default();
if (!$limiter->attempt('chat-send:' . $userId, 30, 60)) {
    api_rate_limited($limiter->retryAfter('chat-send:' . $userId, 60));
}

$input = api_input();
$conversationId = int_param($input, 'conversation_id');
if ($conversationId === null) {
    json_error('Invalid request.', 422);
}

try {
    $message = $conversations->send($conversationId, $userId, $input['body'] ?? null);
} catch (ValidationException $e) {
    $notFound = isset($e->getErrors()['conversation']);
    json_error($e->getMessage(), $notFound ? 404 : 422, ['errors' => $e->getErrors()]);
}

json_response(['ok' => true, 'message' => Conversation::present($message, $userId)], 201);
