<?php

/* Edit a listing. Variables: $id, $listing, $form (the data for partials/listing-form) */

?>
<main id="main" class="container pb-5">
    <div class="page-header">
        <nav aria-label="breadcrumb"><ol class="breadcrumb mb-2">
            <li class="breadcrumb-item"><a href="<?= e(url('my-listings.php')) ?>">My listings</a></li>
            <li class="breadcrumb-item"><a href="<?= e(url('listing.php', ['id' => $id])) ?>"><?= e(mb_strimwidth($listing['title'], 0, 40, '…')) ?></a></li>
            <li class="breadcrumb-item active" aria-current="page">Edit</li>
        </ol></nav>
        <h1>Edit listing</h1>
    </div>
    <?php View::render('partials/listing-form', $form); ?>
</main>
