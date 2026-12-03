<?php

/* Error page body (404, 403, ...). Variables: $code, $title, $message */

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
