<?php

/*
 * AI search outcome. Expects: $outcome (from AIAssistant::searchListings),
 * $query, $favoriteIds (optional), $loggedIn
 */

$result = $outcome['result'];
$filters = $outcome['search_filters'];
$favoriteIds = $loggedIn ? (new Favorite(Database::connection()))->favoriteIdsAmong((int) Auth::id(), array_column($result['items'], 'id')) : [];
$pagePath = 'ai-search.php';
?>
<div class="surface p-3 mb-4" data-testid="ai-interpretation">
    <?php if ($outcome['source'] === 'ai') : ?>
        <div class="ai-label mb-2"><i class="bi bi-stars" aria-hidden="true"></i>AI understood</div>
        <div class="d-flex flex-wrap gap-2">
            <?php foreach ($outcome['interpretation'] as $label => $value) : ?>
                <span class="filter-chip"><span class="fw-normal"><?= e($label) ?>:</span> <?= e($value) ?></span>
            <?php endforeach; ?>
        </div>
        <?php if ($outcome['relaxed']) : ?>
            <p class="small text-muted mt-2 mb-0"><i class="bi bi-info-circle me-1" aria-hidden="true"></i>Nothing matched every filter, so some filters were relaxed to show the closest real listings.</p>
        <?php endif; ?>
    <?php else : ?>
        <div class="small text-muted"><i class="bi bi-search me-1" aria-hidden="true"></i><?= e($outcome['notice'] ?? 'Showing a keyword search.') ?></div>
    <?php endif; ?>
</div>
<p class="fw-semibold" data-testid="ai-result-count"><?= number_format($result['total']) ?> real listing<?= $result['total'] === 1 ? '' : 's' ?> found</p>
<?php if ($result['total'] === 0) : ?>
    <div class="surface empty-state mx-auto">
        <div class="empty-state-icon"><i class="bi bi-search" aria-hidden="true"></i></div>
        <h2 class="h5">No listings match yet</h2>
        <p class="text-muted">Nobody is selling this right now. Try different words or browse all products.</p>
        <a href="<?= e(url('browse.php')) ?>" class="btn btn-outline-primary">Browse all products</a>
    </div>
<?php else : ?>
    <div class="product-grid">
        <?php foreach ($result['items'] as $item) : ?>
            <?php View::render('partials/listing-card', ['item' => $item, 'favoriteIds' => $favoriteIds ?? [], 'loggedIn' => $loggedIn ?? false]); ?>
        <?php endforeach; ?>
    </div>
    <?php
    View::render('partials/pagination', [
        'page'      => $result['page'],
        'pages'     => $result['pages'],
        'baseQuery' => ['q' => $query],
        'pagePath'  => $pagePath,
    ]);
    ?>
<?php endif; ?>
