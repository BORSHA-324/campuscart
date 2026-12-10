<?php

/* Saved listings. Variables: $items, $favoriteIds */

?>
<main id="main" class="container pb-5">
    <div class="page-header">
        <h1>Favorites</h1>
        <p class="text-muted mb-0">Items you saved. Sold items stay here so you know what happened to them.</p>
    </div>

    <div class="surface empty-state mx-auto"<?= $items ? ' hidden' : '' ?> id="favoritesEmpty" data-testid="favorites-empty">
        <div class="empty-state-icon"><i class="bi bi-heart" aria-hidden="true"></i></div>
        <h2 class="h5">No favorites yet</h2>
        <p class="text-muted">Tap the heart on any listing to save it here.</p>
        <a href="<?= e(url('browse.php')) ?>" class="btn btn-primary">Browse products</a>
    </div>

    <?php if ($items) : ?>
        <div class="product-grid" id="favoritesGrid" data-testid="favorites-grid">
            <?php foreach ($items as $item) : ?>
                <?php View::render('partials/listing-card', ['item' => $item, 'favoriteIds' => $favoriteIds, 'loggedIn' => true]); ?>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</main>
