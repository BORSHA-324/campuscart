<?php

declare(strict_types=1);

/**
 * Private messages between a buyer and a seller.
 *   messages.php                  index()          list + open chat
 *   api/conversation-start.php    start()          start or reopen a chat (POST)
 *   api/conversations.php         conversations()  the list as HTML + unread count
 *   api/messages.php              messages()       read (GET) or send (POST) messages
 * Only the buyer and the seller of a conversation can see it; the rules live in
 * the Conversation model and MessageValidator. assets/js/messages.js does the live updates.
 */
final class MessageController extends Controller
{
    // Rate limits: 30 new chats per user per hour; 30 messages per user per minute.
    private const START_MAX = 30;
    private const START_WINDOW = 3600;
    private const SEND_MAX = 30;
    private const SEND_WINDOW = 60;

    /**
     * messages.php        -> list only
     * messages.php?c=12   -> list + chat 12 (only for its buyer and seller, otherwise 404)
     */
    public function index(): void
    {
        $user = $this->requireLogin();
        $viewerId = (int) $user['id'];
        $conversations = new Conversation(Database::connection());

        $activeId = $this->intParam($_GET, 'c');
        $chat = null;
        if ($activeId !== null) {
            $chat = $conversations->findForUser($activeId, $viewerId);
            if ($chat === null) {
                $this->notFound('This conversation does not exist or you are not part of it.');
            }
            // Opening the chat reads it, so the list and navbar badge are correct straight away.
            $conversations->markRead($activeId, $viewerId);
        }

        $this->page('messages/index', [
            'conversationList' => $conversations->listForUser($viewerId),
            'activeId'         => $activeId,
            'viewerId'         => $viewerId,
            'chat'             => $chat,
        ], [
            'pageTitle'   => $chat ? 'Chat with ' . $chat['other_name'] : 'Messages',
            'pageScripts' => ['messages.js'],
        ]);
    }

    /** POST api/conversation-start.php {listing_id}: answers {ok, conversation_id, url}. */
    public function start(): void
    {
        $this->requireApiPost();
        $user = $this->requireApiLogin();
        $input = $this->input();

        $limiter = RateLimiter::default();
        $key = 'chat-start:' . $user['id'];
        if (!$limiter->attempt($key, self::START_MAX, self::START_WINDOW)) {
            $this->rateLimited($limiter->retryAfter($key, self::START_WINDOW));
        }

        $listingId = $this->intParam($input, 'listing_id');
        if ($listingId === null) {
            $this->jsonError('Invalid request.', 422);
        }

        try {
            $id = (new Conversation(Database::connection()))->start($listingId, (int) $user['id']);
        } catch (ValidationException $e) {
            $this->jsonError($e->getMessage(), 422, ['errors' => $e->getErrors()]);
        }

        $this->json(['ok' => true, 'conversation_id' => $id, 'url' => url('messages.php', ['c' => $id])]);
    }

    /**
     * GET api/conversations.php[?active=5]
     * The conversation list (rendered and escaped by PHP) and the unread count;
     * the messages page calls this every few seconds.
     */
    public function conversations(): void
    {
        $user = $this->requireApiLogin();
        $viewerId = (int) $user['id'];
        $conversations = new Conversation(Database::connection());

        $html = View::fetch('partials/conversation-list', [
            'conversationList' => $conversations->listForUser($viewerId),
            'activeId'         => $this->intParam($_GET, 'active'),
            'viewerId'         => $viewerId,
        ]);

        $this->json(['ok' => true, 'html' => $html, 'unread' => $conversations->unreadCount($viewerId)]);
    }

    /**
     * GET  api/messages.php?conversation_id=5[&after=120]  messages (newer than "after"), marks them read
     * POST api/messages.php {conversation_id, body}         sends a message (CSRF token required)
     * For anyone but the buyer and the seller the conversation does not exist (404).
     */
    public function messages(): void
    {
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        if ($method === 'POST') {
            $this->requireApiPost();
        } elseif ($method !== 'GET') {
            header('Allow: GET, POST');
            $this->jsonError('Method not allowed.', 405);
        }
        $user = $this->requireApiLogin();
        $userId = (int) $user['id'];
        $conversations = new Conversation(Database::connection());

        if ($method === 'GET') {
            $this->readMessages($conversations, $userId);
        }
        $this->sendMessage($conversations, $userId);
    }

    private function readMessages(Conversation $conversations, int $userId): never
    {
        $conversationId = $this->intParam($_GET, 'conversation_id');
        $conversation = $conversationId ? $conversations->findForUser($conversationId, $userId) : null;
        if ($conversation === null) {
            $this->jsonError(Conversation::NOT_FOUND, 404);
        }
        $after = $this->intParam($_GET, 'after') ?? 0;
        $messages = $conversations->messages($conversationId, $userId, $after);
        $conversations->markRead($conversationId, $userId);

        $this->json([
            'ok'        => true,
            'messages'  => array_map(fn (array $m) => Conversation::present($m, $userId), $messages),
            'can_reply' => $conversation['can_reply'],
            'unread'    => $conversations->unreadCount($userId),
        ]);
    }

    private function sendMessage(Conversation $conversations, int $userId): never
    {
        $limiter = RateLimiter::default();
        $key = 'chat-send:' . $userId;
        if (!$limiter->attempt($key, self::SEND_MAX, self::SEND_WINDOW)) {
            $this->rateLimited($limiter->retryAfter($key, self::SEND_WINDOW));
        }

        $input = $this->input();
        $conversationId = $this->intParam($input, 'conversation_id');
        if ($conversationId === null) {
            $this->jsonError('Invalid request.', 422);
        }

        try {
            $message = $conversations->send($conversationId, $userId, $input['body'] ?? null);
        } catch (ValidationException $e) {
            $notFound = isset($e->getErrors()['conversation']);
            $this->jsonError($e->getMessage(), $notFound ? 404 : 422, ['errors' => $e->getErrors()]);
        }

        $this->json(['ok' => true, 'message' => Conversation::present($message, $userId)], 201);
    }
}
