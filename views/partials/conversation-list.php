<?php

/*
 * Conversation list for messages.php and api/conversations.php (MessageController).
 * Variables: $conversationList (Conversation::listForUser), $activeId (?int), $viewerId (int)
 * Every value is escaped with e().
 */

?>
<?php if (!$conversationList) : ?>
    <div class="chat-list-empty" data-testid="no-conversations">
        <i class="bi bi-chat-square-text" aria-hidden="true"></i>
        <p class="mb-1 fw-semibold">No conversations yet</p>
        <p class="small text-muted mb-0">Open a listing and choose <strong>Message Seller</strong> to start one.</p>
    </div>
<?php else : ?>
    <ul class="chat-list-items" data-testid="conversation-list">
        <?php foreach ($conversationList as $conv) :
            $isActive = (int) $conv['id'] === $activeId;
            $preview = $conv['last_body'] === null
                ? 'No messages yet'
                : ((int) $conv['last_sender_id'] === $viewerId ? 'You: ' : '') . $conv['last_body'];
            ?>
            <li>
                <a class="chat-list-item<?= $isActive ? ' is-active' : '' ?><?= $conv['unread'] > 0 ? ' is-unread' : '' ?>"
                   href="<?= e(url('messages.php', ['c' => $conv['id']])) ?>" data-conversation-id="<?= (int) $conv['id'] ?>"
                   <?= $isActive ? 'aria-current="true"' : '' ?> data-testid="conversation-item">
                    <img class="chat-thumb" src="<?= e(image_url($conv['listing_image'])) ?>" alt="" width="48" height="48" loading="lazy">
                    <span class="chat-list-text">
                        <span class="chat-list-top">
                            <span class="chat-list-name"><?= e($conv['other_name']) ?></span>
                            <span class="chat-list-time"><?= e(message_time_ago($conv['last_message_at'])) ?></span>
                        </span>
                        <span class="chat-list-listing"><?= $conv['is_seller'] ? 'Buyer · ' : 'Seller · ' ?><?= e($conv['listing_title']) ?></span>
                        <span class="chat-list-bottom">
                            <span class="chat-list-preview"><?= e(mb_strimwidth(preg_replace('/\s+/u', ' ', $preview), 0, 70, '…')) ?></span>
                            <?php if ($conv['unread'] > 0) : ?>
                                <span class="badge rounded-pill text-bg-primary" data-testid="conversation-unread"><?= (int) $conv['unread'] ?><span class="visually-hidden"> unread</span></span>
                            <?php endif; ?>
                        </span>
                    </span>
                </a>
            </li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>
