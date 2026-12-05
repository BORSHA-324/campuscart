<?php

declare(strict_types=1);

// Database settings come from .env so no credentials are stored in code.
return [
    'host'     => Env::get('DB_HOST', '127.0.0.1'),
    'port'     => Env::getInt('DB_PORT', 3306),
    'name'     => Env::get('DB_NAME', 'campuscart'),
    'user'     => Env::get('DB_USER', 'root'),
    'password' => Env::get('DB_PASS', ''),
    'charset'  => Env::get('DB_CHARSET', 'utf8mb4'),
];
