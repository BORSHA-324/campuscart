<?php

declare(strict_types=1);

/**
 * Private buyer <-> seller conversations about one listing, and their messages.
 *
 * Privacy rule: every method that reads or writes a conversation takes the
 * current user's id and puts "buyer_id = user OR seller_id = user" in the SQL.
 * Someone else's conversation is reported as "not found", exactly like a
 * missing one, so changing an id in the URL reveals nothing.
 *
 * Other rules:
 *   - a seller cannot message themselves about their own listing;
 *   - a new conversation can only start while the listing is available;
 *   - existing conversations stay readable after the item is sold, but
 *     replies are paused while an administrator has the listing hidden.
 */
class Conversation
{
    public const NOT_FOUND = 'Conversation not found.';
    private const PAGE_SIZE = 200;

    public function __construct(private PDO $pdo)
    {
    }

    /**
     * Starts the buyer's conversation about a listing, or returns the one that
     * already exists (one per buyer and listing). Returns the conversation id.
     */
    public function start(int $listingId, int $buyerId): int
    {
        $stmt = $this->pdo->prepare('SELECT seller_id, status FROM listings WHERE id = :id');
        $stmt->execute(['id' => $listingId]);
        $listing = $stmt->fetch();
        if ($listing === false || $listing['status'] === 'hidden') {
            throw new ValidationException(['listing' => 'Listing not found.']);
        }
        if ((int) $listing['seller_id'] === $buyerId) {
            throw new ValidationException(['listing' => 'This is your own listing, so you cannot message yourself.']);
        }

        $existing = $this->findIdFor($listingId, $buyerId);
        if ($existing !== null) {
            return $existing;
        }
        if ($listing['status'] !== 'available') {
            throw new ValidationException(['listing' => 'This item has been sold, so new conversations are closed.']);
        }

        // The unique key (listing_id, buyer_id) makes a double click safe:
        // the second insert just returns the id of the first one.
        $this->pdo->prepare(
            'INSERT INTO conversations (listing_id, buyer_id, seller_id)
             VALUES (:listing, :buyer, :seller)
             ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id)'
        )->execute(['listing' => $listingId, 'buyer' => $buyerId, 'seller' => (int) $listing['seller_id']]);
        return (int) $this->pdo->lastInsertId();
    }

    /** Id of this buyer's conversation about the listing, or null. */
    public function findIdFor(int $listingId, int $buyerId): ?int
    {
        $stmt = $this->pdo->prepare('SELECT id FROM conversations WHERE listing_id = :listing AND buyer_id = :buyer');
        $stmt->execute(['listing' => $listingId, 'buyer' => $buyerId]);
        $id = $stmt->fetchColumn();
        return $id === false ? null : (int) $id;
    }

    /**
     * One conversation with its listing and the other person, or null if it
     * does not exist or the user is not part of it.
     */
    public function findForUser(int $conversationId, int $userId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT c.id, c.listing_id, c.buyer_id, c.seller_id, c.created_at, c.last_message_at,
                    l.title AS listing_title, l.price AS listing_price, l.status AS listing_status,
                    (SELECT li.file_path FROM listing_images li
                      WHERE li.listing_id = l.id ORDER BY li.id LIMIT 1) AS listing_image,
                    other.id AS other_id, other.name AS other_name
             FROM conversations c
             JOIN listings l   ON l.id = c.listing_id
             JOIN users other  ON other.id = IF(c.buyer_id = :me1, c.seller_id, c.buyer_id)
             WHERE c.id = :id AND (c.buyer_id = :me2 OR c.seller_id = :me3)'
        );
        $stmt->execute(['id' => $conversationId, 'me1' => $userId, 'me2' => $userId, 'me3' => $userId]);
        $row = $stmt->fetch();
        if ($row === false) {
            return null;
        }
        $row['is_seller'] = (int) $row['seller_id'] === $userId;
        $row['can_reply'] = $row['listing_status'] !== 'hidden';
        return $row;
    }

    /** All conversations of a user (as buyer or seller), most recent first. */
    public function listForUser(int $userId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT c.id, c.listing_id, c.seller_id, c.last_message_at,
                    l.title AS listing_title, l.status AS listing_status,
                    (SELECT li.file_path FROM listing_images li
                      WHERE li.listing_id = l.id ORDER BY li.id LIMIT 1) AS listing_image,
                    other.name AS other_name,
                    last.body AS last_body, last.sender_id AS last_sender_id,
                    (SELECT COUNT(*) FROM messages u
                      WHERE u.conversation_id = c.id AND u.sender_id <> :me1 AND u.read_at IS NULL) AS unread
             FROM conversations c
             JOIN listings l  ON l.id = c.listing_id
             JOIN users other ON other.id = IF(c.buyer_id = :me2, c.seller_id, c.buyer_id)
             LEFT JOIN messages last ON last.id = (SELECT MAX(m.id) FROM messages m WHERE m.conversation_id = c.id)
             WHERE c.buyer_id = :me3 OR c.seller_id = :me4
             ORDER BY c.last_message_at DESC, c.id DESC'
        );
        $stmt->execute(['me1' => $userId, 'me2' => $userId, 'me3' => $userId, 'me4' => $userId]);
        $rows = $stmt->fetchAll();
        foreach ($rows as &$row) {
            $row['unread'] = (int) $row['unread'];
            $row['is_seller'] = (int) $row['seller_id'] === $userId;
        }
        return $rows;
    }

    /**
     * Messages of a conversation, oldest first. With $afterId only newer
     * messages are returned (used when the chat checks for new messages).
     * Throws if the user is not part of the conversation.
     */
    public function messages(int $conversationId, int $userId, int $afterId = 0): array
    {
        $this->requireAccess($conversationId, $userId);

        $sql = 'SELECT m.id, m.sender_id, u.name AS sender_name, m.body, m.created_at, m.read_at
                FROM messages m JOIN users u ON u.id = m.sender_id
                WHERE m.conversation_id = :c';
        if ($afterId > 0) {
            $stmt = $this->pdo->prepare($sql . ' AND m.id > :after ORDER BY m.id LIMIT ' . self::PAGE_SIZE);
            $stmt->execute(['c' => $conversationId, 'after' => $afterId]);
            return $stmt->fetchAll();
        }
        // First load: the newest messages, returned in reading order.
        $stmt = $this->pdo->prepare($sql . ' ORDER BY m.id DESC LIMIT ' . self::PAGE_SIZE);
        $stmt->execute(['c' => $conversationId]);
        return array_reverse($stmt->fetchAll());
    }

    /** Saves a message from one of the two participants and returns it. */
    public function send(int $conversationId, int $senderId, mixed $body): array
    {
        $conversation = $this->findForUser($conversationId, $senderId);
        if ($conversation === null) {
            throw new ValidationException(['conversation' => self::NOT_FOUND]);
        }
        if (!$conversation['can_reply']) {
            throw new ValidationException(['body' => 'This listing is under review by an administrator, so messages are paused.']);
        }
        $text = MessageValidator::validate($body);

        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare('INSERT INTO messages (conversation_id, sender_id, body) VALUES (:c, :sender, :body)')
                ->execute(['c' => $conversationId, 'sender' => $senderId, 'body' => $text]);
            $id = (int) $this->pdo->lastInsertId();
            $this->pdo->prepare('UPDATE conversations SET last_message_at = CURRENT_TIMESTAMP WHERE id = :c')
                ->execute(['c' => $conversationId]);
            $this->pdo->commit();
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }

        $stmt = $this->pdo->prepare(
            'SELECT m.id, m.sender_id, u.name AS sender_name, m.body, m.created_at, m.read_at
             FROM messages m JOIN users u ON u.id = m.sender_id WHERE m.id = :id'
        );
        $stmt->execute(['id' => $id]);
        return $stmt->fetch();
    }

    /** Marks the other person's messages as read. Returns how many changed. */
    public function markRead(int $conversationId, int $userId): int
    {
        $this->requireAccess($conversationId, $userId);
        $stmt = $this->pdo->prepare(
            'UPDATE messages SET read_at = CURRENT_TIMESTAMP
             WHERE conversation_id = :c AND sender_id <> :me AND read_at IS NULL'
        );
        $stmt->execute(['c' => $conversationId, 'me' => $userId]);
        return $stmt->rowCount();
    }

    /** Number of unread messages for the user across all conversations (navbar badge). */
    public function unreadCount(int $userId): int
    {
        $stmt = $this->pdo->prepare(
            'SELECT COUNT(*) FROM messages m
             JOIN conversations c ON c.id = m.conversation_id
             WHERE (c.buyer_id = :me1 OR c.seller_id = :me2) AND m.sender_id <> :me3 AND m.read_at IS NULL'
        );
        $stmt->execute(['me1' => $userId, 'me2' => $userId, 'me3' => $userId]);
        return (int) $stmt->fetchColumn();
    }

    /**
     * Shapes a message row for the browser. The body stays plain text; the
     * page inserts it with textContent, never as HTML.
     */
    public static function present(array $message, int $viewerId): array
    {
        $time = strtotime((string) $message['created_at']);
        $isToday = date('Y-m-d', $time) === date('Y-m-d');
        $isYesterday = date('Y-m-d', $time) === date('Y-m-d', strtotime('-1 day'));
        return [
            'id'       => (int) $message['id'],
            'mine'     => (int) $message['sender_id'] === $viewerId,
            'sender'   => (int) $message['sender_id'] === $viewerId ? 'You' : (string) $message['sender_name'],
            'body'     => (string) $message['body'],
            'time'     => date('H:i', $time),
            'day'      => $isToday ? 'Today' : ($isYesterday ? 'Yesterday' : date('j M Y', $time)),
            'datetime' => date('c', $time),
            'read'     => $message['read_at'] !== null,
        ];
    }

    private function requireAccess(int $conversationId, int $userId): void
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM conversations WHERE id = :id AND (buyer_id = :me1 OR seller_id = :me2)');
        $stmt->execute(['id' => $conversationId, 'me1' => $userId, 'me2' => $userId]);
        if ($stmt->fetchColumn() === false) {
            throw new ValidationException(['conversation' => self::NOT_FOUND]);
        }
    }
}
