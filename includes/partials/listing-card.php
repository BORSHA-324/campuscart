<?php

/*
 * One product card. Used by PHP pages and by api/search.php (AJAX), so the
 * markup exists in a single place.
 * Expects: $item (listing row), $favoriteIds (int[]), $loggedIn (bool)
 */

$isSold = $item['status'] === 'sold';
$isFavorite = in_array((int) $item['id'], $favoriteIds ?? [], true);
$detailUrl = url('listing.php', ['id' => $item['id']]);
?>
<article class="product-card<?= $isSold ? ' is-sold' : '' ?>" data-testid="listing-card" data-listing-id="<?= (int) $item['id'] ?>">
    <div class="product-media">
        <img src="<?= e(image_url($item['cover_image'] ?? null)) ?>" alt="<?= e($item['title']) ?>" loading="lazy" decoding="async" width="400" height="300">
        <div class="product-badges">
            <span class="badge badge-condition"><?= e(condition_label($item['item_condition'])) ?></span>
            <?php if ($isSold) :
                ?><span class="badge badge-sold">Sold</span><?php
            endif; ?>
        </div>
    </div>
    <?php if (!$isSold || $isFavorite) : /* sold items can be removed from favorites, never added */ ?>
        <button type="button" class="fav-btn<?= $isFavorite ? ' is-active' : '' ?>" data-favorite="<?= (int) $item['id'] ?>"
                data-logged-in="<?= !empty($loggedIn) ? '1' : '0' ?>" aria-pressed="<?= $isFavorite ? 'true' : 'false' ?>"
                aria-label="<?= $isFavorite ? 'Remove from favorites' : 'Add to favorites' ?>"
                title="<?= $isFavorite ? 'Remove from favorites' : 'Add to favorites' ?>">
            <i class="bi bi-heart<?= $isFavorite ? '-fill' : '' ?>" aria-hidden="true"></i>
        </button>
    <?php endif; ?>
    <div class="product-body">
        <div class="product-category"><?= e($item['category_name']) ?></div>
        <h3 class="product-title"><a href="<?= e($detailUrl) ?>"><?= e($item['title']) ?></a></h3>
        <div class="product-price"><?= e(format_price($item['price'])) ?></div>
        <div class="product-meta">
            <span class="seller"><i class="bi bi-person" aria-hidden="true"></i> <?= e($item['seller_name']) ?></span>
            <span><?= e(time_ago($item['created_at'])) ?></span>
        </div>
    </div>
</article>
