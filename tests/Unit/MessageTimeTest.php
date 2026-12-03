<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../includes/functions.php';

/**
 * message_time_ago(): the time shown next to each conversation in the Messages sidebar.
 * "Now" is fixed (Wednesday 3 Dec 2026, 21:50 in Dhaka) so the results never depend on the clock.
 */
final class MessageTimeTest extends TestCase
{
    private const NOW = '2026-12-03 21:50:00';

    private string $previousZone;

    protected function setUp(): void
    {
        $this->previousZone = date_default_timezone_get();
        date_default_timezone_set('Asia/Dhaka');
    }

    protected function tearDown(): void
    {
        date_default_timezone_set($this->previousZone);
    }

    public static function cases(): array
    {
        return [
            'just sent'                    => ['2026-12-03 21:49:30', 'just now'],
            'a moment in the future'       => ['2026-12-03 21:50:20', 'just now'],
            'one minute'                   => ['2026-12-03 21:49:00', '1 minute ago'],
            'five minutes'                 => ['2026-12-03 21:45:00', '5 minutes ago'],
            'about an hour'                => ['2026-12-03 20:45:00', '1 hour ago'],
            'the reported bug (19:53)'     => ['2026-12-03 19:53:00', '2 hours ago'],
            'several hours'                => ['2026-12-03 18:40:00', '3 hours ago'],
            'early this morning'           => ['2026-12-03 00:10:00', '22 hours ago'],
            'yesterday evening'            => ['2026-12-02 23:30:00', 'Yesterday'],
            'yesterday morning'            => ['2026-12-02 08:00:00', 'Yesterday'],
            'three days ago'               => ['2026-11-30 12:00:00', '3 days ago'],
            'six days ago'                 => ['2026-11-27 12:00:00', '6 days ago'],
            'a week ago: date'             => ['2026-11-26 12:00:00', '26 Nov'],
            'last year: date with year'    => ['2025-12-20 12:00:00', '20 Dec 2025'],
        ];
    }

    #[DataProvider('cases')]
    public function testShowsTheAgeOfTheMessage(string $sentAt, string $expected): void
    {
        $this->assertSame($expected, message_time_ago($sentAt, strtotime(self::NOW)));
    }

    public function testJustAfterMidnightAMessageFromLastNightIsYesterday(): void
    {
        // Less than an hour still counts in minutes; older messages from before midnight are "Yesterday".
        $this->assertSame('40 minutes ago', message_time_ago('2026-12-02 23:40:00', strtotime('2026-12-03 00:20:00')));
        $this->assertSame('Yesterday', message_time_ago('2026-12-02 22:00:00', strtotime('2026-12-03 00:20:00')));
    }

    public function testUnreadableValueGivesNoText(): void
    {
        $this->assertSame('', message_time_ago('not a date', strtotime(self::NOW)));
    }
}
