<?php $pageScripts ??= []; ?>
<footer class="site-footer mt-auto">
    <div class="container">
        <div class="row g-4">
            <div class="col-lg-5">
                <a class="brand mb-2 d-inline-flex" href="<?= e(url()) ?>">
                    <img src="<?= e(asset('images/logo.svg')) ?>" alt="" width="28" height="28">
                    <span>Campus<strong>Cart</strong></span>
                </a>
                <p class="text-muted small mb-0">A second-hand marketplace for students. Buy affordable study essentials,
                    sell what you no longer need, and keep useful things out of the bin.</p>
            </div>
            <div class="col-6 col-lg-2">
                <h2 class="footer-heading">Marketplace</h2>
                <ul class="list-unstyled small">
                    <li><a href="<?= e(url('browse.php')) ?>">Browse products</a></li>
                    <li><a href="<?= e(url('categories.php')) ?>">Categories</a></li>
                    <li><a href="<?= e(url('ai-search.php')) ?>">AI search</a></li>
                </ul>
            </div>
            <div class="col-6 col-lg-2">
                <h2 class="footer-heading">Selling</h2>
                <ul class="list-unstyled small">
                    <li><a href="<?= e(url('sell.php')) ?>">Sell an item</a></li>
                    <li><a href="<?= e(url('my-listings.php')) ?>">My listings</a></li>
                    <li><a href="<?= e(url('favorites.php')) ?>">Favorites</a></li>
                </ul>
            </div>
            <div class="col-lg-3">
                <h2 class="footer-heading">Stay safe</h2>
                <p class="small text-muted mb-0">Meet in a public place on campus, check the item before paying,
                    and report listings that look wrong.</p>
            </div>
        </div>
        <div class="footer-bottom small text-muted">
            <span>&copy; <?= date('Y') ?> CampusCart.</span>
        </div>
    </div>
</footer>
<div class="modal fade" id="confirmModal" tabindex="-1" aria-labelledby="confirmModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header border-0 pb-0">
                <h2 class="modal-title h5" id="confirmModalTitle">Are you sure?</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body text-muted" data-confirm-message></div>
            <div class="modal-footer border-0 pt-0">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-danger" data-confirm-ok data-testid="confirm-ok">Confirm</button>
            </div>
        </div>
    </div>
</div>
<script src="<?= e(asset('vendor/bootstrap/bootstrap.bundle.min.js')) ?>"></script>
<script src="<?= e(asset('js/app.js')) ?>"></script>
<?php foreach ($pageScripts as $script) : ?>
    <script src="<?= e(asset('js/' . $script)) ?>"></script>
<?php endforeach; ?>
</body>
</html>
