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
// HTTPS only: browsers then refuse plain http:// for this site for one year.
// Never sent on http://localhost. (No includeSubDomains: other subdomains are not affected.)
if (Https::isCurrentRequest()) {
    header('Strict-Transport-Security: max-age=31536000');
}
// Content Security Policy: scripts, styles and fonts only from this site
// (Bootstrap, icons, Chart.js and the Inter font are served from assets/vendor).
// No inline <script> is used anywhere, so injected scripts would not run.
// Only when "Continue with Google" is set up (GOOGLE_CLIENT_ID in .env) are Google's
// sign-in script, button frame and styles allowed, plus Google profile photos
// (*.googleusercontent.com); otherwise the policy is exactly as before.
if (GoogleTokenVerifier::configuredClientId() === '') {
    header("Content-Security-Policy: default-src 'self'; script-src 'self'; "
        . "style-src 'self' 'unsafe-inline'; font-src 'self'; img-src 'self' data:; "
        . "connect-src 'self'; frame-ancestors 'none'; base-uri 'self'; form-action 'self'");
} else {
    header("Content-Security-Policy: default-src 'self'; script-src 'self' https://accounts.google.com/gsi/client; "
        . "style-src 'self' 'unsafe-inline' https://accounts.google.com/gsi/style; font-src 'self'; "
        . "img-src 'self' data: https://*.googleusercontent.com; "
        . "connect-src 'self' https://accounts.google.com/gsi/; frame-src 'self' https://accounts.google.com/gsi/; "
        . "frame-ancestors 'none'; base-uri 'self'; form-action 'self'");
}

Auth::startSession();
