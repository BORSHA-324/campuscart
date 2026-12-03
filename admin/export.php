<?php

declare(strict_types=1);

require __DIR__ . '/../includes/app.php';

(new AdminExportController())->download();
