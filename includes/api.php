<?php

/*
 * Helpers for JSON endpoints in api/. Each endpoint starts with:
 *     require __DIR__ . '/../includes/api.php';
 */

declare(strict_types=1);

require_once __DIR__ . '/app.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

/** Sends a JSON response and stops. */
function json_response(array $data, int $status = 200): never
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function json_error(string $message, int $status = 400, array $extra = []): never
{
    json_response(['ok' => false, 'error' => $message] + $extra, $status);
}

/** Only POST with a valid CSRF token (X-CSRF-Token header or form field). */
function api_require_post(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        header('Allow: POST');
        json_error('Method not allowed.', 405);
    }
    if (!Csrf::isValid(Csrf::fromRequest())) {
        json_error('Your session expired. Please reload the page.', 403);
    }
}

function api_require_login(): array
{
    $user = Auth::user();
    if ($user === null) {
        json_error('Please log in to continue.', 401, ['login_url' => url('login.php')]);
    }
    return $user;
}

function api_require_admin(): array
{
    $user = api_require_login();
    if ($user['role'] !== 'admin') {
        json_error('Administrators only.', 403);
    }
    return $user;
}

/** Request body: JSON (fetch with JSON.stringify) or regular form fields. */
function api_input(): array
{
    if (str_contains($_SERVER['CONTENT_TYPE'] ?? '', 'application/json')) {
        $data = json_decode((string) file_get_contents('php://input'), true);
        return is_array($data) ? $data : [];
    }
    return $_POST;
}

/** Standard "too many requests" answer. */
function api_rate_limited(int $retryAfter): never
{
    header('Retry-After: ' . $retryAfter);
    json_error('Too many requests. Please wait ' . $retryAfter . ' seconds and try again.', 429);
}
