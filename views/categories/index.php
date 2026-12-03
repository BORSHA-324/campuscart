<?php

/* All categories. Variables: $categories (with available_count) */

?>
<main id="main" class="container pb-5">
    <div class="page-header">
        <nav aria-label="breadcrumb"><ol class="breadcrumb mb-2"><li class="breadcrumb-item"><a href="<?= e(url()) ?>">Home</a></li><li class="breadcrumb-item active" aria-current="page">Categories</li></ol></nav>
        <h1>Categories</h1>
        <p class="text-muted mb-0">Pick a category to see what students are selling right now.</p>
    </div>
    <div class="category-grid" data-testid="category-grid">
        <?php foreach ($categories as $cat) : ?>
            <a class="category-card" href="<?= e(url('browse.php', ['category' => $cat['id']])) ?>">
                <span class="category-icon"><i class="bi bi-<?= category_icon($cat['name']) ?>" aria-hidden="true"></i></span>
                <span>
                    <span class="category-name d-block"><?= e($cat['name']) ?></span>
                    <span class="category-count"><?= (int) $cat['available_count'] ?> available</span>
                </span>
            </a>
        <?php endforeach; ?>
    </div>
</main>
