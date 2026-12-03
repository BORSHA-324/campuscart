<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for chat message rules (no database needed).
 */
final class MessageValidatorTest extends TestCase
{
    private function assertRejected(mixed $body): void
    {
        try {
            MessageValidator::validate($body);
            $this->fail('Expected a ValidationException');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('body', $e->getErrors());
        }
    }

    public function testNormalMessageIsTrimmed(): void
    {
        $this->assertSame('Is it still available?', MessageValidator::validate("  Is it still available?\n "));
    }

    public function testKeepsLineBreaksButNotLongEmptyRuns(): void
    {
        $this->assertSame("Hi!\n\nCan we meet at 3?", MessageValidator::validate("Hi!\r\n\r\n\r\n\r\nCan we meet at 3?"));
    }

    public function testHtmlIsKeptAsPlainTextNotRemovedOrRun(): void
    {
        // Stored exactly as typed; the page shows it with textContent / e(), so it never runs.
        $this->assertSame('<script>alert(1)</script>', MessageValidator::validate('<script>alert(1)</script>'));
    }

    public function testRemovesInvisibleControlCharactersButKeepsEmoji(): void
    {
        $this->assertSame('Hello', MessageValidator::validate("Hel\u{0000}lo\u{202E}"));
        $family = "\u{1F468}\u{200D}\u{1F469}\u{200D}\u{1F467}"; // emoji joined with zero-width joiners
        $this->assertSame("Thanks $family", MessageValidator::validate("Thanks $family"));
        $this->assertSame('Price ৳500?', MessageValidator::validate('Price ৳500?'));
    }

    public static function emptyBodies(): array
    {
        return [
            'empty'             => [''],
            'spaces'            => ['    '],
            'new lines'         => ["\n\n\n"],
            'only control char' => ["\u{0007}"],
            'not a string'      => [['array']],
            'null'              => [null],
        ];
    }

    #[DataProvider('emptyBodies')]
    public function testRejectsEmptyMessages(mixed $body): void
    {
        $this->assertRejected($body);
    }

    public function testLengthLimitCountsCharactersNotBytes(): void
    {
        $this->assertSame(MessageValidator::BODY_MAX, mb_strlen(MessageValidator::validate(str_repeat('ব', MessageValidator::BODY_MAX))));
        $this->assertRejected(str_repeat('a', MessageValidator::BODY_MAX + 1));
    }

    public function testRejectsInvalidUtf8(): void
    {
        $this->assertRejected("abc\xC3\x28");
    }
}
