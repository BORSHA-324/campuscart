<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Guards the MVC structure:
 *  - every page and API file (the URLs) only loads the app and calls one controller action;
 *  - templates in views/ only display data: no request data, no database, no models;
 *  - controllers never print HTML themselves.
 */
final class ArchitectureTest extends TestCase
{
    private const ROOT = __DIR__ . '/../..';

    /** @return array<string, array{string}> */
    public static function entryFiles(): array
    {
        $files = array_merge(glob(self::ROOT . '/*.php'), glob(self::ROOT . '/admin/*.php'), glob(self::ROOT . '/api/*.php'));
        $cases = [];
        foreach ($files as $file) {
            $cases[substr(realpath($file), strlen(realpath(self::ROOT)) + 1)] = [$file];
        }
        return $cases;
    }

    /** @return array<string, array{string}> */
    public static function viewFiles(): array
    {
        $cases = [];
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(self::ROOT . '/views', FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            if ($file->getExtension() === 'php') {
                $cases[str_replace('\\', '/', substr($file->getRealPath(), strlen(realpath(self::ROOT)) + 1))] = [$file->getRealPath()];
            }
        }
        return $cases;
    }

    #[DataProvider('entryFiles')]
    public function testEntryFileOnlyCallsOneControllerAction(string $file): void
    {
        $code = (string) preg_replace('#/\*.*?\*/#s', '', (string) file_get_contents($file));
        $lines = array_values(array_filter(array_map('trim', explode("\n", $code)), fn ($l) => $l !== ''));

        $this->assertSame(['<?php', 'declare(strict_types=1);'], array_slice($lines, 0, 2));
        $this->assertMatchesRegularExpression("#^require __DIR__ \. '(/\.\.)?/includes/(app|api)\.php';$#", $lines[2]);
        $this->assertCount(4, $lines, 'Only: <?php, declare, require, one controller call');
        $this->assertMatchesRegularExpression('#^\(new ([A-Za-z]+Controller)\(\)\)->([a-zA-Z]+)\(\);$#', $lines[3]);

        preg_match('#^\(new ([A-Za-z]+Controller)\(\)\)->([a-zA-Z]+)\(\);$#', $lines[3], $m);
        $this->assertTrue(method_exists($m[1], $m[2]), "$m[1]::$m[2]() exists");
        $this->assertTrue((new ReflectionMethod($m[1], $m[2]))->isPublic(), "$m[1]::$m[2]() is public");
    }

    public function testApiFilesUseTheJsonBootstrap(): void
    {
        foreach (glob(self::ROOT . '/api/*.php') as $file) {
            $this->assertStringContainsString("require __DIR__ . '/../includes/api.php';", (string) file_get_contents($file), basename($file));
        }
    }

    #[DataProvider('viewFiles')]
    public function testTemplateOnlyDisplaysData(string $file): void
    {
        $code = (string) file_get_contents($file);

        foreach (['$_GET', '$_POST', '$_REQUEST', '$_SESSION', '$_FILES', 'Database::', 'PDO', '->query(', '->prepare(', 'Auth::', 'Flash::'] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $code, "Templates get data from their controller, not from $forbidden");
        }
        $this->assertDoesNotMatchRegularExpression('#\bnew\s+[A-Z]#', $code, 'Templates do not create models');
        $this->assertDoesNotMatchRegularExpression('#\b(require|include)(_once)?\b\s*[(_A-Z\'"]#', $code, 'Templates use View::render() for other templates');
    }

    public function testControllersDoNotPrintHtml(): void
    {
        foreach (glob(self::ROOT . '/controllers/*.php') as $file) {
            $code = (string) file_get_contents($file);
            $this->assertStringNotContainsString('?>', $code, basename($file) . ' has no inline HTML');
            $this->assertDoesNotMatchRegularExpression('#\becho\s+[\'"]<#', $code, basename($file) . ' does not echo HTML');
        }
    }
}
