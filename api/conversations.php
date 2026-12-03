<?php

/*
 * GET api/conversations.php[?active=5]
 * Your conversation list (rendered and escaped by PHP) and the unread count.
 * The messages page calls this every few seconds to show new chats and badges.
 */

declare(strict_types=1);

require __DIR__ . '/../includes/api.php';

$user = api_require_login();
$viewerId = (int) $user['id'];
$conversations = new Conversation(Database::connection());

$conversationList = $conversations->listForUser($viewerId);
$activeId = int_param($_GET, 'active');

ob_start();
require __DIR__ . '/../includes/partials/conversation-list.php';
$html = (string) ob_get_clean();

json_response([
    'ok'     => true,
    'html'   => $html,
    'unread' => $conversations->unreadCount($viewerId),
]);
