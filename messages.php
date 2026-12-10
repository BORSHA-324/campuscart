<?php

declare(strict_types=1);

// Private messages: the conversation list on the left, the open chat on the right.
//   messages.php        -> list only
//   messages.php?c=12   -> list + chat 12 (only for its buyer and seller, otherwise 404)
// Messages are loaded, sent and refreshed with fetch() by assets/js/messages.js.

require __DIR__ . '/includes/app.php';

$user = Auth::requireLogin();
$viewerId = (int) $user['id'];
$conversations = new Conversation(Database::connection());

$activeId = int_param($_GET, 'c');
$chat = null;
if ($activeId !== null) {
    $chat = $conversations->findForUser($activeId, $viewerId);
    if ($chat === null) {
        not_found('This conversation does not exist or you are not part of it.');
    }
    // Opening the chat reads it, so the list and navbar badge are correct straight away.
    $conversations->markRead($activeId, $viewerId);
}
$conversationList = $conversations->listForUser($viewerId);

$pageTitle = $chat ? 'Chat with ' . $chat['other_name'] : 'Messages';
$pageScripts = ['messages.js'];
require __DIR__ . '/views/layouts/header.php';
?>
<main id="main" class="container pb-5">
    <div class="page-header">
        <h1>Messages</h1>
        <p class="text-muted mb-0">Private conversations with buyers and sellers. Only the two of you can read them.</p>
    </div>

    <div class="chat-layout surface<?= $chat ? ' has-active' : '' ?>" data-testid="chat-layout">
        <aside class="chat-sidebar" aria-label="Your conversations">
            <div class="chat-sidebar-head">
                <h2 class="h6 mb-0">Conversations</h2>
                <span class="small text-muted"><?= count($conversationList) ?></span>
            </div>
            <div class="chat-list" id="conversationList" data-active="<?= (int) $activeId ?>">
                <?php require __DIR__ . '/includes/partials/conversation-list.php'; ?>
            </div>
        </aside>

        <section class="chat-pane" aria-label="<?= $chat ? 'Chat with ' . e($chat['other_name']) : 'No conversation selected' ?>">
            <?php if ($chat === null) : ?>
                <div class="chat-placeholder">
                    <div class="empty-state-icon"><i class="bi bi-chat-dots" aria-hidden="true"></i></div>
                    <h2 class="h5">Select a conversation</h2>
                    <p class="text-muted small mb-0">Choose a chat on the left, or message a seller from any listing.</p>
                </div>
            <?php else : ?>
                <header class="chat-header">
                    <a href="<?= e(url('messages.php')) ?>" class="btn btn-light btn-sm chat-back" aria-label="Back to conversations"><i class="bi bi-arrow-left" aria-hidden="true"></i></a>
                    <span class="avatar" aria-hidden="true"><?= e(initials($chat['other_name'])) ?></span>
                    <div class="min-w-0 flex-grow-1">
                        <div class="fw-semibold text-truncate" data-testid="chat-partner"><?= e($chat['other_name']) ?></div>
                        <div class="small text-muted"><?= $chat['is_seller'] ? 'Interested buyer' : 'Seller' ?></div>
                    </div>
                    <a class="chat-listing" href="<?= e(url('listing.php', ['id' => $chat['listing_id']])) ?>" data-testid="chat-listing">
                        <img src="<?= e(image_url($chat['listing_image'])) ?>" alt="" width="40" height="40">
                        <span class="min-w-0">
                            <span class="chat-listing-title"><?= e($chat['listing_title']) ?></span>
                            <span class="chat-listing-meta"><?= e(format_price($chat['listing_price'])) ?><?= $chat['listing_status'] !== 'available' ? ' · ' . e(ucfirst($chat['listing_status'])) : '' ?></span>
                        </span>
                    </a>
                </header>

                <div class="chat-messages" id="chatMessages" data-conversation-id="<?= (int) $chat['id'] ?>"
                     role="log" aria-live="polite" aria-label="Messages" tabindex="0" data-testid="chat-messages">
                    <div class="chat-loading text-muted small" id="chatLoading">
                        <span class="spinner-border spinner-border-sm me-2" aria-hidden="true"></span>Loading messages…
                    </div>
                </div>

                <?php if ($chat['can_reply']) : ?>
                    <form class="chat-compose" id="chatForm" novalidate>
                        <label for="chatInput" class="visually-hidden">Write a message</label>
                        <textarea id="chatInput" class="form-control" rows="1" maxlength="<?= MessageValidator::BODY_MAX ?>"
                                  placeholder="Write a message…" required data-testid="chat-input"></textarea>
                        <button type="submit" class="btn btn-primary chat-send" aria-label="Send message" data-testid="chat-send">
                            <i class="bi bi-send-fill" aria-hidden="true"></i>
                        </button>
                    </form>
                    <div class="chat-hint small text-muted">Enter to send · Shift+Enter for a new line · Never pay before meeting in person.</div>
                <?php else : ?>
                    <div class="notice notice-warning m-3 mb-3" role="status" data-testid="chat-paused">
                        <i class="bi bi-pause-circle" aria-hidden="true"></i>
                        <div>This listing is under review by an administrator, so messages are paused.</div>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
        </section>
    </div>
</main>
<?php require __DIR__ . '/views/layouts/footer.php'; ?>
