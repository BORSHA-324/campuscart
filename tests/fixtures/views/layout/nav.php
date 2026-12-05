<?php

/* Test template: like includes/navbar.php, it defines its own $active helper. */

$active = fn (string $page): string => $page === 'messages' ? 'active' : '';
?>
[nav <?= $active('messages') ?>]
