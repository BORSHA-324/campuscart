<?php

declare(strict_types=1);

require_once __DIR__ . '/../../includes/functions.php';

/**
 * core/Layout and the layout templates: the layouts get all their data from
 * Layout (user, unread count, pending reports, flash messages) and wrap the
 * page's HTML without changing it.
 */
final class LayoutTest extends IntegrationTestCase
{
    private array $session;
    private array $server;

    protected function setUp(): void
    {
        parent::setUp();
        $this->session = $_SESSION ?? [];
        $this->server = $_SERVER;
        $_SESSION = [];
        $_SERVER['SCRIPT_NAME'] = '/campuscart/browse.php';
        $this->loginAs(null);
    }

    protected function tearDown(): void
    {
        $this->loginAs(null);
        $_SESSION = $this->session;
        $_SERVER = $this->server;
        parent::tearDown();
    }

    /** Sets the user Auth::user() returns, without a real session. */
    private function loginAs(?int $userId): void
    {
        $auth = new ReflectionClass(Auth::class);
        $auth->setStaticPropertyValue('user', $userId === null ? null : (new User(Database::connection()))->findById($userId));
        $auth->setStaticPropertyValue('loaded', true);
    }

    public function testGuestSiteLayoutUsesTheDefaults(): void
    {
        $data = Layout::site();

        $this->assertSame(Layout::SITE_TITLE, $data['pageTitle']);
        $this->assertSame(Layout::SITE_DESCRIPTION, $data['pageDescription']);
        $this->assertNull($data['navUser']);
        $this->assertSame(0, $data['navUnread']);
        $this->assertSame('browse.php', $data['currentPage']);
        $this->assertSame([], $data['pageScripts']);
    }

    public function testPageSettingsArePassedThrough(): void
    {
        $data = Layout::site(['pageTitle' => 'Log in', 'pageScripts' => ['browse.js'], 'bodyClass' => 'x']);

        $this->assertSame('Log in · CampusCart', $data['pageTitle']);
        $this->assertSame(['browse.js'], $data['pageScripts']);
        $this->assertSame('x', $data['bodyClass']);
    }

    public function testFlashMessagesAreShownOnce(): void
    {
        Flash::set('success', 'Saved.');

        $this->assertSame([['type' => 'success', 'message' => 'Saved.']], Layout::site()['flashes']);
        $this->assertSame([], Layout::site()['flashes']);
    }

    public function testLoggedInUserGetsTheUnreadCountFromTheDatabase(): void
    {
        $userId = $this->createUser('buyer');
        $this->loginAs($userId);

        $data = Layout::site();

        $this->assertSame($userId, (int) $data['navUser']['id']);
        $this->assertSame((new Conversation($this->pdo))->unreadCount($userId), $data['navUnread']);
    }

    public function testAdminLayoutCountsPendingReports(): void
    {
        $this->loginAs($this->createUser('admin'));

        $data = Layout::admin(['pageTitle' => 'Users', 'adminPage' => 'users']);

        $this->assertSame('Users · CampusCart Admin', $data['pageTitle']);
        $this->assertSame('users', $data['adminPage']);
        $this->assertSame((new Report($this->pdo))->countPending(), $data['pendingReports']);
    }

    public function testSiteLayoutWrapsThePageUnchanged(): void
    {
        $html = $this->capture(fn () => Layout::renderSite("<main id=\"main\">PAGE</main>\n", ['pageTitle' => 'T']));

        $this->assertStringStartsWith('<!doctype html>', $html);
        $this->assertStringContainsString("</div>\n<main id=\"main\">PAGE</main>\n<footer", $html);
        $this->assertStringContainsString('<title>T · CampusCart</title>', $html);
        $this->assertStringContainsString('href="' . url('login.php') . '"', $html, 'Guests see the login link');
        $this->assertStringContainsString('nav-link active" aria-current="page" href="' . url('browse.php') . '"', $html);
    }

    public function testAdminLayoutWrapsThePageUnchanged(): void
    {
        $this->loginAs($this->createUser('admin'));

        $html = $this->capture(fn () => Layout::renderAdmin("<p>ADMIN</p>\n", ['pageTitle' => 'Users', 'adminPage' => 'users']));

        $this->assertStringContainsString("<main id=\"main\" class=\"admin-content\">\n<p>ADMIN</p>\n        </main>", $html);
        $this->assertStringContainsString('<title>Users · CampusCart Admin</title>', $html);
    }

    private function capture(callable $render): string
    {
        ob_start();
        try {
            $render();
        } finally {
            $html = (string) ob_get_clean();
        }
        return $html;
    }
}
