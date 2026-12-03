<?php

/*
 * Results grid + pagination, or an empty state (browse.php and api/search.php).
 * Variables: $result (from Listing::search), $filters (SearchFilters),
 *          $favoriteIds, $loggedIn, $pagePath
 */
?>
<?php if ($result['total'] === 0) : ?>
    <div class="surface empty-state mx-auto" data-testid="empty-results">
        <div class="empty-state-icon"><i class="bi bi-search" aria-hidden="true"></i></div>
        <h2 class="h5">No listings match your search</h2>
        <p class="text-muted mb-3">Try fewer words, a wider price range, or another category.</p>
        <?php if ($filters->hasFilters()) : ?>
            <a href="<?= e(url($pagePath)) ?>" class="btn btn-outline-primary" data-clear-filters>Clear all filters</a>
        <?php endif; ?>
    </div>
<?php else : ?>
    <div class="product-grid" data-testid="results-grid">
        <?php foreach ($result['items'] as $item) : ?>
            <?php View::render('partials/listing-card', ['item' => $item, 'favoriteIds' => $favoriteIds ?? [], 'loggedIn' => $loggedIn ?? false]); ?>
        <?php endforeach; ?>
    </div>
    <?php
    View::render('partials/pagination', [
        'page'      => $result['page'],
        'pages'     => $result['pages'],
        'baseQuery' => $filters->toQuery(false),
        'pagePath'  => $pagePath,
    ]);
    ?>
<?php endif; ?>
