<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../includes/functions.php';

/**
 * core/Controller: the request helpers every controller will use. Answers that
 * end the request (json, redirect) are checked through the parts they are built from.
 */
final class ControllerTest extends TestCase
{
    private array $server;
    private array $get;
    private array $post;

    protected function setUp(): void
    {
        [$this->server, $this->get, $this->post] = [$_SERVER, $_GET, $_POST];
        View::setBasePath(__DIR__ . '/../fixtures/views');
    }

    protected function tearDown(): void
    {
        [$_SERVER, $_GET, $_POST] = [$this->server, $this->get, $this->post];
        View::setBasePath(null);
    }

    /** A controller whose protected helpers can be called from the test, with a fake request body. */
    private function probe(string $body = ''): object
    {
        return new class ($body) extends Controller {
            public function __construct(public string $body)
            {
            }

            public function __call(string $name, array $arguments): mixed
            {
                return $this->$name(...$arguments);
            }

            protected function rawBody(): string
            {
                return $this->body;
            }
        };
    }

    public function testJsonIsEncodedExactlyLikeTheExistingApi(): void
    {
        $data = ['ok' => true, 'price' => '৳1,200', 'url' => '/campuscart/listing.php?id=5', 'html' => '<p>"x"</p>'];
        $this->assertSame(json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), Controller::encodeJson($data));
        $this->assertStringContainsString('৳1,200', Controller::encodeJson($data), 'Unicode stays readable');
        $this->assertStringContainsString('/campuscart/listing.php', Controller::encodeJson($data), 'Slashes are not escaped');
    }

    public function testErrorPayloadHasTheStandardShape(): void
    {
        $this->assertSame(['ok' => false, 'error' => 'Invalid request.'], Controller::errorPayload('Invalid request.'));
        $this->assertSame(
            ['ok' => false, 'error' => 'Please log in.', 'login_url' => '/campuscart/login.php'],
            Controller::errorPayload('Please log in.', ['login_url' => '/campuscart/login.php'])
        );
        // Extra keys can never replace "ok" or "error".
        $this->assertSame(['ok' => false, 'error' => 'Real'], Controller::errorPayload('Real', ['ok' => true, 'error' => 'Fake']));
    }

    public function testInputReadsJsonBodies(): void
    {
        $controller = $this->probe();
        $_SERVER['CONTENT_TYPE'] = 'application/json; charset=utf-8';
        $controller->body = '{"listing_id": 5, "body": "Hi"}';
        $this->assertSame(['listing_id' => 5, 'body' => 'Hi'], $controller->input());

        $controller->body = '{broken json';
        $this->assertSame([], $controller->input(), 'Invalid JSON gives no input');
        $controller->body = '"just a string"';
        $this->assertSame([], $controller->input(), 'JSON that is not an object gives no input');
    }

    public function testInputReadsFormFields(): void
    {
        $_SERVER['CONTENT_TYPE'] = 'application/x-www-form-urlencoded';
        $_POST = ['title' => 'Casio calculator'];
        $this->assertSame(['title' => 'Casio calculator'], $this->probe()->input());
    }

    public static function intParams(): array
    {
        return [
            'number'         => ['5', 5],
            'int'            => [12, 12],
            'zero'           => ['0', null],
            'negative'       => ['-3', null],
            'decimal'        => ['1.5', null],
            'text'           => ['abc', null],
            'sql injection'  => ['5 OR 1=1', null],
            'array'          => [['5'], null],
            'missing'        => [null, null],
        ];
    }

    #[DataProvider('intParams')]
    public function testIntParamOnlyAcceptsPositiveWholeNumbers(mixed $value, ?int $expected): void
    {
        $source = $value === null ? [] : ['id' => $value];
        $this->assertSame($expected, $this->probe()->intParam($source, 'id'));
        $this->assertSame(int_param($source, 'id'), $this->probe()->intParam($source, 'id'), 'Same rule as int_param()');
    }

    public function testQueryReturnsOnlyText(): void
    {
        $_GET = ['q' => 'calculator', 'status' => ['pending'], 'empty' => ''];
        $controller = $this->probe();
        $this->assertSame('calculator', $controller->query('q'));
        $this->assertSame('all', $controller->query('status', 'all'), 'Arrays from ?status[]= are ignored');
        $this->assertSame('', $controller->query('empty', 'x'));
        $this->assertSame('newest', $controller->query('missing', 'newest'));
    }

    public function testMethodAndIsPost(): void
    {
        $controller = $this->probe();
        $_SERVER['REQUEST_METHOD'] = 'post';
        $this->assertSame('POST', $controller->method());
        $this->assertTrue($controller->isPost());
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $this->assertFalse($controller->isPost());
        unset($_SERVER['REQUEST_METHOD']);
        $this->assertSame('GET', $controller->method());
    }

    public function testRenderShowsAViewWithItsData(): void
    {
        $this->expectOutputString("Hello Nadia!\n");
        $this->probe()->render('greeting', ['name' => 'Nadia']);
    }
}
