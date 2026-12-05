<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Unit tests for the report reason rule (5 to 255 characters). */
final class ReportReasonTest extends TestCase
{
    public function testCollapsesWhitespace(): void
    {
        $this->assertSame('Looks like a scam', Report::cleanReason("  Looks   like\n a scam "));
    }

    public static function reasons(): array
    {
        return [
            '4 characters'   => ['abcd', false],
            '5 characters'   => ['abcde', true],
            '255 characters' => [str_repeat('r', 255), true],
            '256 characters' => [str_repeat('r', 256), false],
            'only spaces'    => ['        ', false],
        ];
    }

    #[DataProvider('reasons')]
    public function testLengthBoundaries(string $reason, bool $valid): void
    {
        if (!$valid) {
            $this->expectException(ValidationException::class);
        }
        $this->assertSame($reason, Report::cleanReason($reason));
    }
}
