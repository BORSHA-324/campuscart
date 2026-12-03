<?php

declare(strict_types=1);

require __DIR__ . '/includes/app.php';

// Logout only by POST with a CSRF token, so another site cannot log users out with a link.
if (!is_post()) {
    redirect('index.php');
}
require_csrf();

(new AuthController(Database::connection(), RateLimiter::default(), client_ip()))->logout();

Auth::startSession(); // fresh session so the message below can be shown
Flash::set('info', 'You have been logged out.');
redirect('index.php');
