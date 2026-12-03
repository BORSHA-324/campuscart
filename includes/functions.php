<?php

/*
 * Small helper functions used by pages and templates.
 */

declare(strict_types=1);

/** Escapes text for safe HTML output (prevents XSS). Use for every dynamic value. */
function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Base path of the app, e.g. "/campuscart/". */
function base_path(): string
{
    $path = parse_url(Env::get('APP_URL', '/'), PHP_URL_PATH) ?: '/';
    return rtrim($path, '/') . '/';
}

/** Builds an internal URL: url('listing.php', ['id' => 5]) => /campuscart/listing.php?id=5 */
function url(string $path = '', array $query = []): string
{
    $query = array_filter($query, fn ($v) => $v !== null && $v !== '' && $v !== []);
    return base_path() . ltrim($path, '/') . ($query ? '?' . http_build_query($query) : '');
}

/** URL of a file in assets/, with a version so browsers reload it after changes. */
function asset(string $path): string
{
    $file = APP_ROOT . '/assets/' . ltrim($path, '/');
    $version = is_file($file) ? filemtime($file) : 0;
    return url('assets/' . ltrim($path, '/')) . '?v=' . $version;
}

/** Public URL of an uploaded listing image, or the placeholder. */
function image_url(?string $filePath): string
{
    if ($filePath === null || $filePath === '' || !preg_match('#^uploads/listings/[a-f0-9]{32}\.(jpg|png|webp|gif)$#', $filePath)) {
        return asset('images/placeholder.svg');
    }
    return url($filePath);
}

function redirect(string $path, array $query = []): never
{
    $target = str_starts_with($path, '/') ? $path : url($path, $query);
    header('Location: ' . $target, true, 303);
    exit;
}

/**
 * Only allows redirects back into this site (prevents "open redirect"
 * attacks such as login.php?next=https://evil.example).
 */
function safe_next(?string $next, string $default = 'index.php'): string
{
    $next = (string) $next;
    $base = base_path();
    // Must be a path inside the app ("/campuscart/..."); never "//host" or "https://host".
    if ($next !== '' && str_starts_with($next, $base) && !preg_match('#[\\\\\r\n]#', $next)) {
        return $next;
    }
    return url($default);
}

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

/** Stops the request if a POST does not carry a valid CSRF token. */
function require_csrf(): void
{
    if (!Csrf::isValid(Csrf::fromRequest())) {
        // 403 Forbidden (Apache does not know the non-standard 419 status and would send 500).
        http_response_code(403);
        render_error_page(403, 'Session expired', 'Your form expired. Please go back, reload the page and try again.');
    }
}

function csrf_field(): string
{
    return Csrf::field();
}

/** Value to put back into a form field after a failed submission. */
function old(array $values, string $key, string $default = ''): string
{
    return e($values[$key] ?? $default);
}

/** Bootstrap "is-invalid" class plus the message element for a field. */
function field_class(array $errors, string $field): string
{
    return isset($errors[$field]) ? ' is-invalid' : '';
}

function field_error(array $errors, string $field): string
{
    if (!isset($errors[$field])) {
        return '';
    }
    return '<div class="invalid-feedback" id="' . e($field) . '-error">' . e($errors[$field]) . '</div>';
}

function format_price(string|float|int $price): string
{
    $symbol = Env::get('CURRENCY_SYMBOL', '৳');
    $value = (float) $price;
    if ($value == 0.0) {
        return 'Free';
    }
    $decimals = floor($value) == $value ? 0 : 2;
    return $symbol . number_format($value, $decimals);
}

function condition_label(string $condition): string
{
    return Listing::CONDITIONS[$condition] ?? ucfirst($condition);
}

function status_badge(string $status): string
{
    $map = [
        'available' => ['success', 'Available'],
        'sold'      => ['secondary', 'Sold'],
        'hidden'    => ['warning', 'Hidden'],
        'pending'   => ['warning', 'Pending'],
        'reviewed'  => ['info', 'Reviewed'],
        'dismissed' => ['secondary', 'Dismissed'],
    ];
    [$color, $label] = $map[$status] ?? ['secondary', ucfirst($status)];
    return '<span class="badge status-badge text-bg-' . $color . '">' . e($label) . '</span>';
}

/** "3 days ago" style dates. */
function time_ago(string $datetime): string
{
    $seconds = time() - strtotime($datetime);
    if ($seconds < 60) {
        return 'just now';
    }
    $units = [31536000 => 'year', 2592000 => 'month', 604800 => 'week', 86400 => 'day', 3600 => 'hour', 60 => 'minute'];
    foreach ($units as $size => $name) {
        if ($seconds >= $size) {
            $n = intdiv($seconds, $size);
            return $n . ' ' . $name . ($n === 1 ? '' : 's') . ' ago';
        }
    }
    return 'just now';
}

/**
 * Age of a conversation's latest message in the Messages sidebar:
 * "just now", "5 minutes ago", "2 hours ago" (today), "Yesterday", "3 days ago",
 * then the date ("26 Nov", or "20 Dec 2025" in another year).
 * $now is only passed by tests.
 */
function message_time_ago(string $datetime, ?int $now = null): string
{
    $now ??= time();
    $time = strtotime($datetime);
    if ($time === false) {
        return '';
    }
    $seconds = $now - $time;
    if ($seconds < 60) {
        return 'just now'; // also covers a few seconds of clock difference
    }
    if ($seconds < 3600) {
        $minutes = intdiv($seconds, 60);
        return $minutes . ' minute' . ($minutes === 1 ? '' : 's') . ' ago';
    }
    $day = date('Y-m-d', $time);
    $today = date('Y-m-d', $now);
    if ($day === $today) {
        $hours = min(23, max(1, (int) round($seconds / 3600)));
        return $hours . ' hour' . ($hours === 1 ? '' : 's') . ' ago';
    }
    if ($day === date('Y-m-d', strtotime('-1 day', $now))) {
        return 'Yesterday';
    }
    $days = (new DateTimeImmutable($day))->diff(new DateTimeImmutable($today))->days;
    if ($days < 7) {
        return $days . ' days ago';
    }
    return date(date('Y', $time) === date('Y', $now) ? 'j M' : 'j M Y', $time);
}

function format_date(string $datetime): string
{
    return date('j M Y', strtotime($datetime));
}

/** Bootstrap Icons name for each category (falls back to a tag icon). */
function category_icon(string $name): string
{
    $icons = [
        'Books and Textbooks'             => 'book',
        'Reference and Programming Books' => 'code-square',
        'Study Notes and Materials'       => 'journal-text',
        'Stationery and Supplies'         => 'pencil',
        'Calculators'                     => 'calculator',
        'Electronics and Gadgets'         => 'cpu',
        'Computer Accessories'            => 'keyboard',
        'Lab Equipment'                   => 'eyedropper',
        'Drawing and Art Supplies'        => 'palette',
        'Bags and Backpacks'              => 'backpack',
        'Furniture and Dorm Essentials'   => 'lamp',
        'Clothing and Accessories'        => 'handbag',
        'Sports and Fitness'              => 'bicycle',
        'Musical Instruments'             => 'music-note-beamed',
        'Mobile Accessories'              => 'phone',
        'Other Student Essentials'        => 'box-seam',
    ];
    return $icons[$name] ?? 'tag';
}

function initials(string $name): string
{
    $parts = preg_split('/\s+/u', trim($name)) ?: [];
    $letters = '';
    foreach (array_slice($parts, 0, 2) as $part) {
        $letters .= mb_strtoupper(mb_substr($part, 0, 1));
    }
    return $letters !== '' ? $letters : '?';
}

/** Client IP for rate limiting (REMOTE_ADDR only: forwarded headers can be faked). */
function client_ip(): string
{
    return $_SERVER['REMOTE_ADDR'] ?? 'cli';
}

/** Renders a full error page with the site layout and stops. */
function render_error_page(int $code, string $title, string $message): never
{
    http_response_code($code);
    $pageTitle = $title;
    require APP_ROOT . '/views/layouts/header.php';
    ?>
    <main id="main" class="container py-5">
        <div class="empty-state mx-auto my-5">
            <div class="empty-state-icon"><i class="bi bi-<?= $code === 404 ? 'signpost-split' : 'shield-lock' ?>" aria-hidden="true"></i></div>
            <p class="text-muted small mb-1">Error <?= (int) $code ?></p>
            <h1 class="h3"><?= e($title) ?></h1>
            <p class="text-muted"><?= e($message) ?></p>
            <a href="<?= e(url()) ?>" class="btn btn-primary">Back to home</a>
        </div>
    </main>
    <?php
    require APP_ROOT . '/views/layouts/footer.php';
    exit;
}

function not_found(string $message = 'The page or listing you are looking for does not exist or is no longer available.'): never
{
    render_error_page(404, 'Not found', $message);
}

/** Reads a positive integer from GET/POST, or null. */
function int_param(array $source, string $key): ?int
{
    $value = filter_var($source[$key] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    return $value === false ? null : $value;
}
