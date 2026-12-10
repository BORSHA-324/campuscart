<?php

/* Sell an item. Variables: $form (the data for partials/listing-form) */

?>
<main id="main" class="container pb-5">
    <div class="page-header">
        <nav aria-label="breadcrumb"><ol class="breadcrumb mb-2"><li class="breadcrumb-item"><a href="<?= e(url()) ?>">Home</a></li><li class="breadcrumb-item active" aria-current="page">Sell an item</li></ol></nav>
        <h1>Sell an item</h1>
        <p class="text-muted mb-0">Give your unused things a second life. Listing is free.</p>
    </div>
    <?php View::render('partials/listing-form', $form); ?>
</main>
