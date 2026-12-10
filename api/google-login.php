<?php

declare(strict_types=1);

require __DIR__ . '/../includes/api.php';

(new AuthController())->googleLogin();
