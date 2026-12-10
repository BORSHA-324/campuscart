<?php

declare(strict_types=1);

/**
 * Prepares the data the two page layouts need, so the layout templates
 * (views/layouts/main.php and views/layouts/admin.php) never query the
 * database or change the session themselves.
 *
 *     Layout::renderSite($html, ['pageTitle' => 'Log in']);
 *
 * Page settings a controller may pass:
 *   pageTitle        e.g. 'Browse products'
 *   pageDescription  meta description for search engines (main site)
 *   pageScripts      extra JavaScript files (main site: 'browse.js'; admin: 'vendor/chartjs/chart.umd.js')
 *   bodyClass        extra CSS class for <body> (main site)
 *   adminPage        active sidebar entry (admin), e.g. 'users'
 */
final class Layout
{
    public const SITE_TITLE = 'CampusCart · Student second-hand marketplace';
    public const SITE_DESCRIPTION = 'Buy and sell second-hand textbooks, notes, calculators and student essentials within your campus community.';

    /** The page settings that pages and controllers may pass. */
    public const PAGE_KEYS = ['pageTitle', 'pageDescription', 'pageScripts', 'bodyClass', 'adminPage'];

    /** Prints a main-site page: header, navbar, the page's HTML, footer. */
    public static function renderSite(string $content, array $page = []): void
    {
        View::render('layouts/main', self::site($page) + ['content' => $content]);
    }

    /** Prints an admin page: sidebar, top bar, the page's HTML. */
    public static function renderAdmin(string $content, array $page = []): void
    {
        View::render('layouts/admin', self::admin($page) + ['content' => $content]);
    }

    public static function site(array $page = []): array
    {
        $user = Auth::user();
        return [
            'pageTitle'       => isset($page['pageTitle']) ? $page['pageTitle'] . ' · CampusCart' : self::SITE_TITLE,
            'pageDescription' => $page['pageDescription'] ?? self::SITE_DESCRIPTION,
            'bodyClass'       => $page['bodyClass'] ?? '',
            'pageScripts'     => $page['pageScripts'] ?? [],
            'flashes'         => Flash::pull(),
            'navUser'         => $user,
            'navUnread'       => self::unreadCount($user),
            'currentPage'     => basename((string) ($_SERVER['SCRIPT_NAME'] ?? '')),
        ];
    }

    public static function admin(array $page = []): array
    {
        return [
            'pageTitle'      => ($page['pageTitle'] ?? 'Admin') . ' · CampusCart Admin',
            'adminPage'      => $page['adminPage'] ?? '',
            'pageScripts'    => $page['pageScripts'] ?? [],
            'flashes'        => Flash::pull(),
            'adminUser'      => Auth::user(),
            'pendingReports' => (new Report(Database::connection()))->countPending(),
        ];
    }

    /** Unread messages for the navbar badge (0 for guests). */
    private static function unreadCount(?array $user): int
    {
        if ($user === null) {
            return 0;
        }
        try {
            return (new Conversation(Database::connection()))->unreadCount((int) $user['id']);
        } catch (PDOException $e) {
            // Messaging tables missing (migration not run yet): the rest of the site keeps working.
            error_log('CampusCart: unread count unavailable: ' . $e->getMessage());
            return 0;
        }
    }
}
