<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../includes/functions.php';

/**
 * core/View: renders templates from views/ with only the data they are given.
 * Uses small test templates in tests/fixtures/views/.
 */
final class ViewTest extends TestCase
{
    protected function setUp(): void
    {
        View::setBasePath(__DIR__ . '/../fixtures/views');
    }

    protected function tearDown(): void
    {
        View::setBasePath(null);
    }

    public function testFetchReturnsTheTemplateWithEscapedData(): void
    {
        $this->assertSame("Hello &lt;b&gt;Asha&lt;/b&gt;!\n", View::fetch('greeting', ['name' => '<b>Asha</b>']));
    }

    public function testRenderPrintsTheSameOutput(): void
    {
        $this->expectOutputString("Hello Rahim!\n");
        View::render('greeting', ['name' => 'Rahim']);
    }

    public function testTemplateOnlySeesItsOwnData(): void
    {
        $secret = 'caller variable';
        $name = 'caller name';
        // (PHP drops the line break right after a closing tag, so there is none at the end.)
        $this->assertSame('secret:clean|name:clean|this:clean', View::fetch('scope/peek'));
        $this->assertSame('caller variable', $secret);
        $this->assertSame('caller name', $name);
    }

    public function testLayoutCannotOverwriteThePagesVariables(): void
    {
        // The bug this prevents: navbar.php's $active helper replaced messages.php's $active chat.
        $html = View::fetch('scope/page', ['active' => 'conversation 7']);
        $this->assertStringContainsString('[nav active]', $html);
        $this->assertStringContainsString('chat=conversation 7', $html);
    }

    public function testDataCannotChangeWhichFileRuns(): void
    {
        $this->assertSame("own-file.php\n", View::fetch('own-file', ['__file' => '/etc/passwd', '__data' => []]));
    }

    public static function invalidNames(): array
    {
        return [
            'parent folder'      => ['../secret'],
            'parent in middle'   => ['pages/../../config'],
            'absolute path'      => ['/etc/passwd'],
            'backslash'          => ['pages\\home'],
            'extension'          => ['greeting.php'],
            'upper case'         => ['Greeting'],
            'empty'              => [''],
            'trailing slash'     => ['pages/'],
            'null byte'          => ["greeting\0"],
        ];
    }

    #[DataProvider('invalidNames')]
    public function testRejectsUnsafeTemplateNames(string $name): void
    {
        $this->assertFalse(View::exists($name));
        $this->expectException(InvalidArgumentException::class);
        View::fetch($name);
    }

    public function testMissingTemplateIsAClearError(): void
    {
        $this->assertTrue(View::exists('scope/peek'));
        $this->assertFalse(View::exists('scope/missing'));
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('View not found: scope/missing');
        View::fetch('scope/missing');
    }

    public function testFailingTemplateLeavesNoHalfPageBehind(): void
    {
        foreach (['broken', 'nested-broken'] as $template) {
            $level = ob_get_level();
            try {
                View::fetch($template);
                $this->fail('Expected the template error');
            } catch (RuntimeException $e) {
                $this->assertSame('Template failed', $e->getMessage());
            }
            $this->assertSame($level, ob_get_level(), "$template: output buffers are closed again");
        }
        $this->expectOutputString(''); // nothing half-rendered reached the page
    }

    public function testDefaultFolderIsViews(): void
    {
        View::setBasePath(null);
        $this->assertSame(APP_ROOT . '/views', View::basePath());
    }
}
