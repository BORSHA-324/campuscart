<?php

declare(strict_types=1);

/**
 * Private messaging against the real database: who may start, read and
 * write a conversation, unread counts, and clean-up when data is deleted.
 */
final class ConversationTest extends IntegrationTestCase
{
    private Conversation $chats;
    private int $seller;
    private int $buyer;
    private int $listing;

    protected function setUp(): void
    {
        parent::setUp();
        $this->chats = new Conversation($this->pdo);
        $this->seller = $this->createUser('seller');
        $this->buyer = $this->createUser('buyer');
        $this->listing = $this->createListing($this->seller);
    }

    private function setStatus(string $status): void
    {
        (new Listing($this->pdo))->adminSetStatus($this->listing, $status);
    }

    public function testBuyerStartsOneConversationPerListing(): void
    {
        $id = $this->chats->start($this->listing, $this->buyer);
        $this->assertSame($id, $this->chats->start($this->listing, $this->buyer), 'Starting again reuses the chat');
        $this->assertSame($id, $this->chats->findIdFor($this->listing, $this->buyer));

        $row = $this->chats->findForUser($id, $this->buyer);
        $this->assertSame($this->seller, (int) $row['seller_id']);
        $this->assertSame($this->seller, (int) $row['other_id']);
        $this->assertFalse($row['is_seller']);
        $this->assertTrue($this->chats->findForUser($id, $this->seller)['is_seller']);
    }

    public function testSellerCannotMessageThemselves(): void
    {
        $this->assertValidationError('listing', fn () => $this->chats->start($this->listing, $this->seller));
        $this->assertNull($this->chats->findIdFor($this->listing, $this->seller));
    }

    public function testMissingOrHiddenListingCannotBeMessaged(): void
    {
        $this->assertValidationError('listing', fn () => $this->chats->start(999999999, $this->buyer));
        $this->setStatus('hidden');
        $this->assertValidationError('listing', fn () => $this->chats->start($this->listing, $this->buyer));
    }

    public function testSoldListingKeepsOldChatsButAllowsNoNewOnes(): void
    {
        $id = $this->chats->start($this->listing, $this->buyer);
        $this->setStatus('sold');

        $this->assertSame($id, $this->chats->start($this->listing, $this->buyer));
        $this->chats->send($id, $this->seller, 'Sorry, it is sold now.');
        $this->assertValidationError('listing', fn () => $this->chats->start($this->listing, $this->createUser('late')));
    }

    public function testBothParticipantsCanSendAndRead(): void
    {
        $id = $this->chats->start($this->listing, $this->buyer);
        $first = $this->chats->send($id, $this->buyer, 'Is it still available?');
        $this->chats->send($id, $this->seller, 'Yes! Meet at the library?');

        foreach ([$this->buyer, $this->seller] as $userId) {
            $messages = $this->chats->messages($id, $userId);
            $this->assertSame(['Is it still available?', 'Yes! Meet at the library?'], array_column($messages, 'body'));
            $this->assertSame([$this->buyer, $this->seller], array_map('intval', array_column($messages, 'sender_id')));
        }
        // Polling only returns messages newer than the last one shown.
        $newer = $this->chats->messages($id, $this->buyer, (int) $first['id']);
        $this->assertSame(['Yes! Meet at the library?'], array_column($newer, 'body'));
    }

    public function testOutsiderCannotReadWriteOrMarkAConversation(): void
    {
        $id = $this->chats->start($this->listing, $this->buyer);
        $this->chats->send($id, $this->buyer, 'Private question');
        $outsider = $this->createUser('outsider');

        $this->assertNull($this->chats->findForUser($id, $outsider));
        $this->assertSame([], $this->chats->listForUser($outsider));
        $this->assertValidationError('conversation', fn () => $this->chats->messages($id, $outsider));
        $this->assertValidationError('conversation', fn () => $this->chats->send($id, $outsider, 'Hi'));
        $this->assertValidationError('conversation', fn () => $this->chats->markRead($id, $outsider));
        $this->assertSame(1, (int) $this->pdo->query("SELECT COUNT(*) FROM messages WHERE conversation_id = $id")->fetchColumn());
    }

    public function testMessageTextIsStoredExactlyAndSqlInjectionIsHarmless(): void
    {
        $id = $this->chats->start($this->listing, $this->buyer);
        $attack = "Robert'); DROP TABLE messages; -- <img src=x onerror=alert(1)>";
        $saved = $this->chats->send($id, $this->buyer, $attack);

        $this->assertSame($attack, $saved['body']);
        $this->assertSame(1, (int) $this->pdo->query("SELECT COUNT(*) FROM messages WHERE conversation_id = $id")->fetchColumn());
    }

    public function testInvalidMessageIsNotSaved(): void
    {
        $id = $this->chats->start($this->listing, $this->buyer);
        $this->assertValidationError('body', fn () => $this->chats->send($id, $this->buyer, '   '));
        $this->assertValidationError('body', fn () => $this->chats->send($id, $this->buyer, str_repeat('x', MessageValidator::BODY_MAX + 1)));
        $this->assertSame([], $this->chats->messages($id, $this->buyer));
    }

    public function testRepliesArePausedWhileTheListingIsHidden(): void
    {
        $id = $this->chats->start($this->listing, $this->buyer);
        $this->chats->send($id, $this->buyer, 'Hello');
        $this->setStatus('hidden');

        $this->assertFalse($this->chats->findForUser($id, $this->buyer)['can_reply']);
        $this->assertValidationError('body', fn () => $this->chats->send($id, $this->seller, 'Reply'));
        $this->assertCount(1, $this->chats->messages($id, $this->seller), 'History stays readable');
    }

    public function testUnreadCountsAndMarkRead(): void
    {
        $id = $this->chats->start($this->listing, $this->buyer);
        $this->chats->send($id, $this->buyer, 'One');
        $this->chats->send($id, $this->buyer, 'Two');

        $this->assertSame(2, $this->chats->unreadCount($this->seller));
        $this->assertSame(0, $this->chats->unreadCount($this->buyer), 'Own messages are never unread');
        $this->assertSame(2, $this->chats->listForUser($this->seller)[0]['unread']);

        $this->assertSame(0, $this->chats->markRead($id, $this->buyer), 'Opening your own messages marks nothing');
        $this->assertSame(2, $this->chats->markRead($id, $this->seller));
        $this->assertSame(0, $this->chats->unreadCount($this->seller));
    }

    public function testListShowsNewestConversationFirstWithLastMessage(): void
    {
        $older = $this->chats->start($this->listing, $this->buyer);
        $this->chats->send($older, $this->buyer, 'First chat');
        $this->pdo->exec("UPDATE conversations SET last_message_at = NOW() - INTERVAL 1 HOUR WHERE id = $older");

        $otherListing = $this->createListing($this->seller, ['title' => 'Physics lab coat size M']);
        $newer = $this->chats->start($otherListing, $this->buyer);
        $this->chats->send($newer, $this->seller, 'Latest message');

        $list = $this->chats->listForUser($this->buyer);
        $this->assertSame([$newer, $older], array_map('intval', array_column($list, 'id')));
        $this->assertSame('Latest message', $list[0]['last_body']);
        $this->assertSame('Physics lab coat size M', $list[0]['listing_title']);
        $this->assertStringStartsWith('Test seller', $list[0]['other_name']);
    }

    public function testPresentMarksOwnMessagesAndKeepsTextRaw(): void
    {
        $id = $this->chats->start($this->listing, $this->buyer);
        $saved = $this->chats->send($id, $this->buyer, '<b>hi</b>');

        $mine = Conversation::present($saved, $this->buyer);
        $theirs = Conversation::present($saved, $this->seller);
        $this->assertTrue($mine['mine']);
        $this->assertSame('You', $mine['sender']);
        $this->assertFalse($theirs['mine']);
        $this->assertStringStartsWith('Test buyer', $theirs['sender']);
        $this->assertSame('<b>hi</b>', $theirs['body'], 'Escaping happens when it is displayed');
        $this->assertSame('Today', $mine['day']);
    }

    public function testDeletingListingOrUserRemovesTheirConversations(): void
    {
        $id = $this->chats->start($this->listing, $this->buyer);
        $this->chats->send($id, $this->buyer, 'Hello');
        (new Listing($this->pdo))->adminDelete($this->listing);
        $this->assertSame(0, (int) $this->pdo->query("SELECT COUNT(*) FROM messages WHERE conversation_id = $id")->fetchColumn());
        $this->assertNull($this->chats->findIdFor($this->listing, $this->buyer));

        $listing2 = $this->createListing($this->seller);
        $id2 = $this->chats->start($listing2, $this->buyer);
        $this->chats->send($id2, $this->buyer, 'Hi again');
        (new User($this->pdo))->delete($this->buyer);
        $this->assertSame(0, (int) $this->pdo->query("SELECT COUNT(*) FROM conversations WHERE id = $id2")->fetchColumn());
    }

    /**
     * Regression: the Messages sidebar said "just now" for a message sent two hours earlier,
     * because PHP (php.ini: Europe/Berlin) read MySQL's local time (Asia/Dhaka) in another zone.
     */
    public function testSidebarTimeIsTheRealAgeOfTheLatestMessage(): void
    {
        $id = $this->chats->start($this->listing, $this->buyer);
        $this->chats->send($id, $this->buyer, 'Sent two hours ago');
        $this->pdo->exec("UPDATE messages SET created_at = NOW() - INTERVAL 2 HOUR WHERE conversation_id = $id");
        $this->pdo->exec("UPDATE conversations SET last_message_at = NOW() - INTERVAL 2 HOUR WHERE id = $id");

        // Opening, reading and polling the chat must not move the time.
        $this->chats->start($this->listing, $this->buyer);
        $this->chats->findForUser($id, $this->seller);
        $this->chats->messages($id, $this->seller);
        $this->chats->markRead($id, $this->seller);

        foreach ([$this->buyer, $this->seller] as $viewer) {
            $row = $this->listFor($viewer, $id);
            $age = time() - strtotime($row['last_message_at']);
            $this->assertEqualsWithDelta(7200, $age, 10, 'PHP and MySQL agree on when the message was sent');
            $this->assertSame(
                message_time_ago($row['last_message_at']),
                message_time_ago(date('Y-m-d H:i:s', time() - 7200)),
            );
            $this->assertNotSame('just now', message_time_ago($row['last_message_at']));
        }

        // A new message moves the conversation to "just now" again.
        $this->chats->send($id, $this->seller, 'Reply right now');
        $this->assertSame('just now', message_time_ago($this->listFor($this->buyer, $id)['last_message_at']));
    }

    private function listFor(int $userId, int $conversationId): array
    {
        foreach ($this->chats->listForUser($userId) as $row) {
            if ((int) $row['id'] === $conversationId) {
                return $row;
            }
        }
        $this->fail("Conversation $conversationId is not in the list");
    }

    public function testListingStoresNormalisedPhoneAndSellFormReusesIt(): void
    {
        $listings = new Listing($this->pdo);
        $this->assertNull($listings->latestPhoneForSeller($this->seller), 'First listing had no phone');

        $id = $this->createListing($this->seller, ['contact_phone' => '+880 1712-345678']);
        $this->assertSame('+8801712345678', $listings->findById($id)['contact_phone']);
        $this->assertSame('+8801712345678', $listings->latestPhoneForSeller($this->seller));

        $listings->update($id, $this->seller, self::listingInput(['contact_phone' => '']));
        $this->assertNull($listings->findById($id)['contact_phone'], 'Clearing the field removes the number');
    }
}
