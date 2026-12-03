<?php

/* Test template: like views/layouts/navbar.php, it defines its own $active helper. */

$active = fn (string $page): string => $page === 'messages' ? 'active' : '';
?>
[nav <?= $active('messages') ?>]
