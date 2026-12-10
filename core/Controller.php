<?php

declare(strict_types=1);

/**
 * The "C" in MVC: base class for every controller.
 *
 * A controller reads the request, asks the models to do the work, and answers
 * with a view, a redirect or JSON. These helpers make every controller behave
 * exactly like the existing pages and API files: the same login checks, CSRF
 * checks, redirects, error pages and JSON format (see includes/functions.php
 * and includes/api.php, which they reuse or mirror).
 *
 *     final class CategoryController extends Controller
 *     {
 *         public function index(): void
 *         {
 *             $categories = (new Category(Database::connection()))->getAllWithCounts();
 *             $this->render('categories/index', ['categories' => $categories]);
 *         }
 *     }
 */
abstract class Controller
{
    /** Same JSON options as includes/api.php, so answers stay byte-for-byte the same. */
    public const JSON_FLAGS = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;

    /* ---------------- Answers ---------------- */

    /** Shows a page template from views/ (with an optional HTTP status, e.g. 404). */
    protected function render(string $template, array $data = [], int $status = 200): void
    {
        if ($status !== 200) {
            http_response_code($status);
        }
        View::render($template, $data);
    }

    /**
     * Shows a full main-site page: the template from views/ inside layouts/main.
     * $page holds the layout settings (pageTitle, pageDescription, pageScripts, bodyClass).
     */
    protected function page(string $template, array $data = [], array $page = [], int $status = 200): void
    {
        if ($status !== 200) {
            http_response_code($status);
        }
        Layout::renderSite(View::fetch($template, $data), $page);
    }

    /** Shows a full admin page: the template inside layouts/admin ($page: pageTitle, adminPage, pageScripts). */
    protected function adminPage(string $template, array $data = [], array $page = []): void
    {
        Layout::renderAdmin(View::fetch($template, $data), $page);
    }

    /** 303 redirect inside the site, e.g. redirect('listing.php', ['id' => 5]). */
    protected function redirect(string $path, array $query = []): never
    {
        redirect($path, $query);
    }

    /** Sends JSON and stops. Same headers and format as json_response() in includes/api.php. */
    protected function json(array $data, int $status = 200): never
    {
        if (!headers_sent()) {
            header('Content-Type: application/json; charset=utf-8');
            header('Cache-Control: no-store');
        }
        http_response_code($status);
        echo static::encodeJson($data);
        exit;
    }

    /** JSON error in the standard shape {ok: false, error: "...", ...extra}. */
    protected function jsonError(string $message, int $status = 400, array $extra = []): never
    {
        $this->json(static::errorPayload($message, $extra), $status);
    }

    /** "Too many requests" answer with a Retry-After header. */
    protected function rateLimited(int $retryAfter): never
    {
        header('Retry-After: ' . $retryAfter);
        $this->jsonError('Too many requests. Please wait ' . $retryAfter . ' seconds and try again.', 429);
    }

    /** Error page with the site layout (404 by default). */
    protected function notFound(?string $message = null): never
    {
        if ($message === null) {
            not_found();
        }
        not_found($message);
    }

    public static function encodeJson(array $data): string
    {
        return (string) json_encode($data, self::JSON_FLAGS);
    }

    public static function errorPayload(string $message, array $extra = []): array
    {
        return ['ok' => false, 'error' => $message] + $extra;
    }

    /* ---------------- Access checks for pages ---------------- */

    /** Logged-in user, or redirect to the login page (then back here). */
    protected function requireLogin(): array
    {
        return Auth::requireLogin();
    }

    /** Admin user; guests go to login, normal users get the 403 page. */
    protected function requireAdmin(): array
    {
        return Auth::requireAdmin();
    }

    /** The logged-in user or null. */
    protected function user(): ?array
    {
        return Auth::user();
    }

    /** Stops a page POST that has no valid CSRF token (403 page). */
    protected function requireCsrf(): void
    {
        require_csrf();
    }

    /* ---------------- Access checks for JSON APIs ---------------- */

    /** Only POST with a valid CSRF token (header or form field). Mirrors api_require_post(). */
    protected function requireApiPost(): void
    {
        if (!$this->isPost()) {
            header('Allow: POST');
            $this->jsonError('Method not allowed.', 405);
        }
        if (!Csrf::isValid(Csrf::fromRequest())) {
            $this->jsonError('Your session expired. Please reload the page.', 403);
        }
    }

    /** Logged-in user, or a 401 JSON answer. Mirrors api_require_login(). */
    protected function requireApiLogin(): array
    {
        $user = Auth::user();
        if ($user === null) {
            $this->jsonError('Please log in to continue.', 401, ['login_url' => url('login.php')]);
        }
        return $user;
    }

    /** Admin user, or a 403 JSON answer. Mirrors api_require_admin(). */
    protected function requireApiAdmin(): array
    {
        $user = $this->requireApiLogin();
        if ($user['role'] !== 'admin') {
            $this->jsonError('Administrators only.', 403);
        }
        return $user;
    }

    /* ---------------- Reading the request ---------------- */

    protected function method(): string
    {
        return strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    }

    protected function isPost(): bool
    {
        return $this->method() === 'POST';
    }

    /** Request body: JSON (fetch with JSON.stringify) or normal form fields. Mirrors api_input(). */
    protected function input(): array
    {
        if (str_contains((string) ($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json')) {
            $data = json_decode($this->rawBody(), true);
            return is_array($data) ? $data : [];
        }
        return $_POST;
    }

    /** A query-string value as a string ('' when missing or not text). */
    protected function query(string $key, string $default = ''): string
    {
        $value = $_GET[$key] ?? $default;
        return is_string($value) ? $value : $default;
    }

    /** A positive whole number from $source (e.g. $_GET), or null. Same rule as int_param(). */
    protected function intParam(array $source, string $key): ?int
    {
        $value = filter_var($source[$key] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        return $value === false ? null : $value;
    }

    /** The raw request body (separate method so tests can supply their own). */
    protected function rawBody(): string
    {
        return (string) file_get_contents('php://input');
    }
}
