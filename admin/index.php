<?php

declare(strict_types=1);

require __DIR__ . '/../includes/app.php';

Auth::requireAdmin();
redirect('admin/dashboard.php');
