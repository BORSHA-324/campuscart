<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/** Unit tests for the .env file parser. */
final class EnvTest extends TestCase
{
    private string $file;

    protected function setUp(): void
    {
        $this->file = tempnam(sys_get_temp_dir(), 'env');
    }

    protected function tearDown(): void
    {
        @unlink($this->file);
    }

    public function testParsesKeysValuesCommentsAndQuotes(): void
    {
        file_put_contents($this->file, implode("\n", [
            '# a comment',
            'APP_NAME=CampusCart',
            '  DB_PASS=  ',
            'QUOTED="hello world"',
            "SINGLE='x=y'",
            'URL=http://localhost/a?b=c',
            'not a setting line',
            '',
        ]));

        $this->assertSame([
            'APP_NAME' => 'CampusCart',
            'DB_PASS'  => '',
            'QUOTED'   => 'hello world',
            'SINGLE'   => 'x=y',
            'URL'      => 'http://localhost/a?b=c',
        ], Env::parse($this->file));
    }

    public function testMissingFileGivesAHelpfulError(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Copy .env.example to .env');
        Env::parse($this->file . '-missing');
    }

    public function testExampleFileContainsNoRealApiKey(): void
    {
        $values = Env::parse(APP_ROOT . '/.env.example');
        $this->assertSame('your-gemini-api-key-here', $values['GEMINI_API_KEY']);
    }
}
