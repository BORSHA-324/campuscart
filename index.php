<?php

declare(strict_types=1);

require __DIR__ . '/includes/app.php';

$pdo = Database::connection();
$categories = (new Category($pdo))->getAllWithCounts();
$categoryIds = array_column($categories, 'id', 'name');

// Hero artwork: four fixed category tiles. It never uses listings, so new
// uploads can never change the hero's look or push its content down.
$heroTiles = [
    ['Books and Textbooks', 'tile-indigo'],
    ['Calculators', 'tile-mint'],
    ['Electronics and Gadgets', 'tile-violet'],
    ['Lab Equipment', 'tile-amber'],
];

// Homepage shows 8 core categories (the Categories page lists all of them).
// If one was renamed or removed, the next categories fill the free places.
$featuredNames = ['Books and Textbooks', 'Study Notes and Materials', 'Calculators', 'Lab Equipment',
    'Electronics and Gadgets', 'Computer Accessories', 'Stationery and Supplies', 'Furniture and Dorm Essentials'];
$featured = array_values(array_filter($categories, fn ($c) => in_array($c['name'], $featuredNames, true)));
$others = array_values(array_filter($categories, fn ($c) => !in_array($c['name'], $featuredNames, true)));
$homeCategories = array_slice(array_merge($featured, $others), 0, 8);

$pageDescription = 'CampusCart is a student marketplace for second-hand textbooks, notes, calculators, electronics and dorm essentials.';
require __DIR__ . '/views/layouts/header.php';
?>
<main id="main">
    <section class="hero">
        <div class="container">
            <div class="row align-items-center g-5">
                <div class="col-lg-6">
                    <span class="eyebrow mb-3"><i class="bi bi-mortarboard-fill" aria-hidden="true"></i>The student marketplace</span>
                    <h1 class="mb-3">Find great deals.<br><span class="highlight">Give your old stuff a new life.</span></h1>
                    <p class="hero-lead mb-4">Buy and sell study essentials within your student community. Affordable products, smarter shopping, less waste.</p>
                    <form class="hero-search mb-4" action="<?= e(url('browse.php')) ?>" method="get" role="search">
                        <i class="bi bi-search" aria-hidden="true"></i>
                        <label for="heroSearch" class="visually-hidden">Search listings</label>
                        <input type="search" class="form-control" id="heroSearch" name="q" placeholder="Search textbooks, calculators, notes…" maxlength="100">
                        <button class="btn btn-primary px-4" type="submit">Search</button>
                    </form>
                    <div class="d-flex flex-wrap gap-2">
                        <a href="<?= e(url('browse.php')) ?>" class="btn btn-primary btn-lg px-4">Browse products</a>
                        <a href="<?= e(url('sell.php')) ?>" class="btn btn-light btn-lg px-4"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Sell an item</a>
                    </div>
                </div>
                <div class="col-lg-6">
                    <nav class="hero-visual" aria-label="Popular categories" data-testid="hero-visual">
                        <?php foreach ($heroTiles as [$name, $color]) : ?>
                            <a class="hero-tile" href="<?= e(url('browse.php', ['category' => $categoryIds[$name] ?? null])) ?>">
                                <span class="hero-tile-art <?= $color ?>"><i class="bi bi-<?= category_icon($name) ?>" aria-hidden="true"></i></span>
                                <span class="hero-tile-label"><span><?= e($name) ?></span><i class="bi bi-arrow-right" aria-hidden="true"></i></span>
                            </a>
                        <?php endforeach; ?>
                    </nav>
                </div>
            </div>
        </div>
    </section>

    <section class="section" aria-labelledby="categoriesTitle">
        <div class="container">
            <div class="d-flex justify-content-between align-items-end flex-wrap gap-2 mb-4">
                <div>
                    <span class="eyebrow">Browse by category</span>
                    <h2 class="section-title" id="categoriesTitle">Everything a student needs</h2>
                </div>
                <a href="<?= e(url('categories.php')) ?>" class="btn btn-link text-decoration-none fw-semibold">All categories <i class="bi bi-arrow-right" aria-hidden="true"></i></a>
            </div>
            <div class="category-grid category-grid-home">
                <?php foreach ($homeCategories as $cat) : ?>
                    <a class="category-card" href="<?= e(url('browse.php', ['category' => $cat['id']])) ?>">
                        <span class="category-icon"><i class="bi bi-<?= category_icon($cat['name']) ?>" aria-hidden="true"></i></span>
                        <span>
                            <span class="category-name d-block"><?= e($cat['name']) ?></span>
                            <span class="category-count"><?= (int) $cat['available_count'] ?> available</span>
                        </span>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>
    </section>

    <section class="section section-band" aria-labelledby="howTitle">
        <div class="container">
            <div class="text-center mb-4">
                <span class="eyebrow">How CampusCart works</span>
                <h2 class="section-title" id="howTitle">From your shelf to a classmate in three steps</h2>
            </div>
            <div class="row g-4">
                <div class="col-md-4"><div class="feature"><span class="step-number">1</span><h3>List your item</h3><p>Add a title, price, condition and photos. Link it to a course so the right students find it.</p></div></div>
                <div class="col-md-4"><div class="feature"><span class="step-number">2</span><h3>Get contacted</h3><p>Interested students email you directly from the listing. Your email is only visible to logged-in users.</p></div></div>
                <div class="col-md-4"><div class="feature"><span class="step-number">3</span><h3>Meet and mark sold</h3><p>Meet on campus, hand it over, and mark the listing as sold so nobody else asks.</p></div></div>
            </div>
        </div>
    </section>

    <section class="section" aria-labelledby="whyTitle">
        <div class="container">
            <div class="row g-4 align-items-center">
                <div class="col-lg-4">
                    <span class="eyebrow">Why second-hand?</span>
                    <h2 class="section-title" id="whyTitle">Good for your budget and the planet</h2>
                    <p class="text-muted">Most textbooks and lab tools are only needed for one semester. Passing them on keeps costs down for the next batch.</p>
                </div>
                <div class="col-lg-8">
                    <div class="row g-3">
                        <div class="col-sm-6"><div class="feature"><span class="feature-icon"><i class="bi bi-piggy-bank" aria-hidden="true"></i></span><h3>Save money</h3><p>Pay a fraction of the shop price for books, calculators and gadgets.</p></div></div>
                        <div class="col-sm-6"><div class="feature"><span class="feature-icon"><i class="bi bi-recycle" aria-hidden="true"></i></span><h3>Less waste</h3><p>Useful items get a second life instead of collecting dust or going in the bin.</p></div></div>
                        <div class="col-sm-6"><div class="feature"><span class="feature-icon"><i class="bi bi-people" aria-hidden="true"></i></span><h3>Your community</h3><p>Buy from students on your own campus, so you can meet in person.</p></div></div>
                        <div class="col-sm-6"><div class="feature"><span class="feature-icon"><i class="bi bi-shield-check" aria-hidden="true"></i></span><h3>Moderated</h3><p>Suspicious listings can be reported and are reviewed by administrators.</p></div></div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <section class="section pt-0" aria-labelledby="aiTitle">
        <div class="container">
            <div class="ai-band">
                <div class="row g-4 align-items-center">
                    <div class="col-lg-4">
                        <span class="eyebrow text-white-50"><i class="bi bi-stars" aria-hidden="true"></i>AI-powered</span>
                        <h2 class="section-title mt-2" id="aiTitle">Smarter buying and selling</h2>
                        <p class="mb-3">Optional AI helpers built on Google Gemini. They suggest, you decide.</p>
                        <a href="<?= e(url('ai-search.php')) ?>" class="btn btn-light">Try AI search</a>
                    </div>
                    <div class="col-lg-8">
                        <div class="row g-3">
                            <div class="col-sm-6"><div class="ai-feature"><i class="bi bi-chat-square-text" aria-hidden="true"></i><h3 class="h6 mt-2">Smart search</h3><p>Ask in plain words, like "programming books for first semester CSE", and see real listings.</p></div></div>
                            <div class="col-sm-6"><div class="ai-feature"><i class="bi bi-tags" aria-hidden="true"></i><h3 class="h6 mt-2">Price advisor</h3><p>Get a suggested price range based on similar items already listed on CampusCart.</p></div></div>
                            <div class="col-sm-6"><div class="ai-feature"><i class="bi bi-pencil-square" aria-hidden="true"></i><h3 class="h6 mt-2">Description writer</h3><p>Turn your notes into a clear description, using only the details you provide.</p></div></div>
                            <div class="col-sm-6"><div class="ai-feature"><i class="bi bi-shield-exclamation" aria-hidden="true"></i><h3 class="h6 mt-2">Safety check</h3><p>Helps administrators spot listings that may need a closer look.</p></div></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <section class="section pt-0">
        <div class="container">
            <div class="cta">
                <h2 class="section-title">Have something you no longer need?</h2>
                <p class="text-muted mb-4">Old textbooks, a spare calculator, last year's lab coat. Someone in the next batch is looking for it.</p>
                <a href="<?= e(url('sell.php')) ?>" class="btn btn-primary btn-lg px-4">Sell your unused items</a>
            </div>
        </div>
    </section>
</main>
<?php require __DIR__ . '/views/layouts/footer.php'; ?>
