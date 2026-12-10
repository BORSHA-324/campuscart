<?php

declare(strict_types=1);

require __DIR__ . '/includes/app.php';

$pdo = Database::connection();
$filters = SearchFilters::fromArray($_GET);
$result = (new Listing($pdo))->search($filters);
$categories = (new Category($pdo))->getAll();
$loggedIn = Auth::check();
$favoriteIds = $loggedIn ? (new Favorite($pdo))->favoriteIdsAmong(Auth::id(), array_column($result['items'], 'id')) : [];
$activeCourse = $filters->course ? (new Course($pdo))->findById($filters->course) : null;
$activeCategory = null;
foreach ($categories as $cat) {
    if ((int) $cat['id'] === $filters->category) {
        $activeCategory = $cat;
    }
}
$pagePath = 'browse.php';

$pageTitle = $activeCategory ? $activeCategory['name'] : ($filters->q !== '' ? 'Search: ' . $filters->q : 'Browse products');
$pageDescription = 'Browse second-hand textbooks, notes, calculators, electronics and more from students on CampusCart.';
$pageScripts = ['browse.js'];
require __DIR__ . '/views/layouts/header.php';
?>
<main id="main" class="container pb-5">
    <div class="page-header">
        <nav aria-label="breadcrumb"><ol class="breadcrumb mb-2"><li class="breadcrumb-item"><a href="<?= e(url()) ?>">Home</a></li><li class="breadcrumb-item active" aria-current="page">Browse</li></ol></nav>
        <h1><?= e($activeCategory['name'] ?? 'Browse products') ?></h1>
        <p class="text-muted mb-0">Only available items are shown. Sold items disappear automatically.</p>
    </div>

    <div class="row g-4">
        <div class="col-lg-3">
            <button class="btn btn-light w-100 d-lg-none mb-2" type="button" data-bs-toggle="collapse" data-bs-target="#filterPanel" aria-expanded="false" aria-controls="filterPanel">
                <i class="bi bi-sliders me-1" aria-hidden="true"></i>Filters
            </button>
            <div class="collapse d-lg-block" id="filterPanel">
                <form class="surface p-3 filter-panel" id="filterForm" action="<?= e(url('browse.php')) ?>" method="get" role="search" data-testid="filter-form">
                    <div class="mb-3">
                        <label for="q" class="form-label">Search</label>
                        <input type="search" class="form-control" id="q" name="q" value="<?= e($filters->q) ?>" maxlength="100" placeholder="Title, description, course…" data-testid="search-input">
                    </div>
                    <div class="mb-3">
                        <label for="category" class="form-label">Category</label>
                        <select class="form-select" id="category" name="category" data-testid="category-filter">
                            <option value="">All categories</option>
                            <?php foreach ($categories as $cat) : ?>
                                <option value="<?= (int) $cat['id'] ?>"<?= $filters->category === (int) $cat['id'] ? ' selected' : '' ?>><?= e($cat['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <fieldset class="mb-3">
                        <legend class="form-label">Price</legend>
                        <div class="d-flex gap-2">
                            <label for="min_price" class="visually-hidden">Minimum price</label>
                            <input type="number" class="form-control" id="min_price" name="min_price" min="0" step="1" placeholder="Min" value="<?= e($filters->minPrice !== null ? (float) $filters->minPrice : '') ?>" data-testid="min-price">
                            <label for="max_price" class="visually-hidden">Maximum price</label>
                            <input type="number" class="form-control" id="max_price" name="max_price" min="0" step="1" placeholder="Max" value="<?= e($filters->maxPrice !== null ? (float) $filters->maxPrice : '') ?>" data-testid="max-price">
                        </div>
                    </fieldset>
                    <div class="mb-3">
                        <label for="condition" class="form-label">Condition</label>
                        <select class="form-select" id="condition" name="condition" data-testid="condition-filter">
                            <option value="">Any condition</option>
                            <?php foreach (Listing::CONDITIONS as $key => $label) : ?>
                                <option value="<?= e($key) ?>"<?= $filters->condition === $key ? ' selected' : '' ?>><?= e($label) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <?php if ($filters->course !== null) :
                        ?><input type="hidden" name="course" value="<?= (int) $filters->course ?>"><?php
                    endif; ?>
                    <?php if ($filters->department !== '') :
                        ?><input type="hidden" name="department" value="<?= e($filters->department) ?>"><?php
                    endif; ?>
                    <?php if ($filters->semester !== '') :
                        ?><input type="hidden" name="semester" value="<?= e($filters->semester) ?>"><?php
                    endif; ?>
                    <div class="d-grid gap-2">
                        <button type="submit" class="btn btn-primary" data-testid="apply-filters">Apply filters</button>
                        <a href="<?= e(url('browse.php')) ?>" class="btn btn-light" id="clearFilters" data-clear-filters data-testid="clear-filters">Clear filters</a>
                    </div>
                </form>
            </div>
        </div>

        <div class="col-lg-9">
            <div class="results-bar">
                <div>
                    <span class="fw-semibold" id="resultCount" aria-live="polite" data-testid="result-count"><?= number_format($result['total']) ?> item<?= $result['total'] === 1 ? '' : 's' ?> found</span>
                    <?php if ($activeCourse) : ?>
                        <span class="filter-chip ms-2"><i class="bi bi-mortarboard" aria-hidden="true"></i><?= e($activeCourse['course_code']) ?> · <?= e($activeCourse['course_name']) ?></span>
                    <?php endif; ?>
                    <?php if ($filters->department !== '' || $filters->semester !== '') : ?>
                        <span class="filter-chip ms-2"><i class="bi bi-mortarboard" aria-hidden="true"></i><?= e(trim($filters->department . ' ' . $filters->semester)) ?></span>
                    <?php endif; ?>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <label for="sort" class="small text-muted text-nowrap">Sort by</label>
                    <select class="form-select form-select-sm" id="sort" name="sort" form="filterForm" data-testid="sort">
                        <?php foreach (SearchFilters::SORTS as $key => $label) : ?>
                            <?php if ($key === 'relevance' && $filters->q === '') {
                                continue;
                            } ?>
                            <option value="<?= e($key) ?>"<?= $filters->sort === $key ? ' selected' : '' ?>><?= e($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div id="results" data-testid="results">
                <?php require __DIR__ . '/includes/partials/search-results.php'; ?>
            </div>
            <div class="alert alert-danger mt-3" id="searchError" role="alert" hidden></div>
        </div>
    </div>
</main>
<?php require __DIR__ . '/views/layouts/footer.php'; ?>
