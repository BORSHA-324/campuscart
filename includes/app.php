<?php

/*
 * Included at the top of every web page and API endpoint:
 *     require __DIR__ . '/includes/app.php';
 * Loads the core bootstrap, helper functions, the session and security headers.
 */

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/functions.php';

// Security headers sent with every response.
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
// Content Security Policy: scripts, styles and fonts only from this site
// (Bootstrap, icons, Chart.js and the Inter font are served from assets/vendor).
// No inline <script> is used anywhere, so injected scripts would not run.
header("Content-Security-Policy: default-src 'self'; script-src 'self'; "
    . "style-src 'self' 'unsafe-inline'; font-src 'self'; img-src 'self' data:; "
    . "connect-src 'self'; frame-ancestors 'none'; base-uri 'self'; form-action 'self'");

Auth::startSession();
