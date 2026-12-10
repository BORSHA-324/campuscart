<?php

/*
 * Pagination links. Variables: $page, $pages, $baseQuery (array), $pagePath (e.g. 'browse.php')
 * Links work without JavaScript; browse.js intercepts them for AJAX.
 */

if ($pages <= 1) {
    return;
}
$link = fn (int $p): string => url($pagePath, $baseQuery + ['page' => $p > 1 ? $p : null]);
$start = max(1, $page - 2);
$end = min($pages, $page + 2);
?>
<nav aria-label="Pagination" class="mt-4">
    <ul class="pagination justify-content-center flex-wrap" data-testid="pagination">
        <li class="page-item<?= $page <= 1 ? ' disabled' : '' ?>">
            <a class="page-link" href="<?= e($link(max(1, $page - 1))) ?>" data-page="<?= max(1, $page - 1) ?>" aria-label="Previous page">&lsaquo;</a>
        </li>
        <?php if ($start > 1) : ?>
            <li class="page-item"><a class="page-link" href="<?= e($link(1)) ?>" data-page="1">1</a></li>
            <?php if ($start > 2) :
                ?><li class="page-item disabled"><span class="page-link">…</span></li><?php
            endif; ?>
        <?php endif; ?>
        <?php for ($p = $start; $p <= $end; $p++) : ?>
            <li class="page-item<?= $p === $page ? ' active' : '' ?>">
                <a class="page-link" href="<?= e($link($p)) ?>" data-page="<?= $p ?>"<?= $p === $page ? ' aria-current="page"' : '' ?>><?= $p ?></a>
            </li>
        <?php endfor; ?>
        <?php if ($end < $pages) : ?>
            <?php if ($end < $pages - 1) :
                ?><li class="page-item disabled"><span class="page-link">…</span></li><?php
            endif; ?>
            <li class="page-item"><a class="page-link" href="<?= e($link($pages)) ?>" data-page="<?= $pages ?>"><?= $pages ?></a></li>
        <?php endif; ?>
        <li class="page-item<?= $page >= $pages ? ' disabled' : '' ?>">
            <a class="page-link" href="<?= e($link(min($pages, $page + 1))) ?>" data-page="<?= min($pages, $page + 1) ?>" aria-label="Next page">&rsaquo;</a>
        </li>
    </ul>
</nav>
