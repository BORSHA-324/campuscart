<?php

declare(strict_types=1);

require __DIR__ . '/includes/app.php';

$pdo = Database::connection();
$listings = new Listing($pdo);

$id = int_param($_GET, 'id');
$listing = $id ? $listings->findById($id) : null;
if ($listing === null) {
    not_found();
}

$user = Auth::user();
$isOwner = $user !== null && (int) $user['id'] === (int) $listing['seller_id'];
$isAdmin = $user !== null && $user['role'] === 'admin';

// Hidden listings are only visible to their seller and to administrators.
if ($listing['status'] === 'hidden' && !$isOwner && !$isAdmin) {
    not_found();
}

$images = $listings->getImages($id);
$courses = (new Course($pdo))->getForListing($id);
$related = $listing['status'] === 'available' ? $listings->getRelated($id, (int) $listing['category_id']) : [];
$favorites = new Favorite($pdo);
$isFavorite = $user !== null && $favorites->isFavorite((int) $user['id'], $id);
$favoriteCount = $isOwner ? $favorites->countForListing($id) : 0;
$reports = new Report($pdo);
$hasReported = $user !== null && !$isOwner && $reports->hasReported($id, (int) $user['id']);
$relatedFavoriteIds = $user ? $favorites->favoriteIdsAmong((int) $user['id'], array_column($related, 'id')) : [];

$isAvailable = $listing['status'] === 'available';
$canContact = $isAvailable && $user !== null && !$isOwner;
$mailto = 'mailto:' . rawurlencode($listing['seller_email'])
    . '?subject=' . rawurlencode('CampusCart: ' . $listing['title'])
    . '&body=' . rawurlencode("Hi {$listing['seller_name']},\n\nI saw your listing \"{$listing['title']}\" on CampusCart. Is it still available?\n\n");
// contact_phone only ever holds digits and an optional leading "+" (ListingValidator::normalisePhone).
$phone = $listing['contact_phone'] ?? null;
$telLink = $phone !== null ? 'tel:' . $phone : null;
// A buyer who already wrote to the seller can reopen the chat, even after the item is sold.
$conversationId = ($user !== null && !$isOwner) ? (new Conversation($pdo))->findIdFor($id, (int) $user['id']) : null;

$pageTitle = $listing['title'];
$pageDescription = mb_strimwidth(preg_replace('/\s+/', ' ', $listing['description']), 0, 155, '…');
$pageScripts = ['listing.js'];
require __DIR__ . '/views/layouts/header.php';
?>
<main id="main" class="container pb-5">
    <nav aria-label="breadcrumb" class="pt-4">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="<?= e(url()) ?>">Home</a></li>
            <li class="breadcrumb-item"><a href="<?= e(url('browse.php', ['category' => $listing['category_id']])) ?>"><?= e($listing['category_name']) ?></a></li>
            <li class="breadcrumb-item active text-truncate" aria-current="page" style="max-width: 22rem"><?= e($listing['title']) ?></li>
        </ol>
    </nav>

    <?php if ($listing['status'] === 'hidden') : ?>
        <div class="notice notice-warning mb-4" role="status" data-testid="hidden-notice">
            <i class="bi bi-eye-slash" aria-hidden="true"></i>
            <div><strong>This listing is hidden.</strong> It is not shown in the marketplace while an administrator reviews it<?= $isOwner ? '. You will be able to manage it again once the review is finished.' : '.' ?></div>
        </div>
    <?php elseif ($listing['status'] === 'sold') : ?>
        <div class="notice notice-muted mb-4" role="status" data-testid="sold-notice">
            <i class="bi bi-bag-check" aria-hidden="true"></i>
            <div><strong>This item has been sold.</strong> It can no longer be contacted or saved.</div>
        </div>
    <?php endif; ?>

    <div class="row g-4 g-lg-5">
        <div class="col-lg-7">
            <div class="gallery-main" id="galleryMain">
                <img src="<?= e(image_url($images[0]['file_path'] ?? null)) ?>" alt="<?= e($listing['title']) ?>" id="galleryImage" width="800" height="600" data-testid="main-image">
            </div>
            <?php if (count($images) > 1) : ?>
                <div class="gallery-thumbs" role="list" aria-label="All photos">
                    <?php foreach ($images as $i => $img) : ?>
                        <button type="button" class="gallery-thumb<?= $i === 0 ? ' is-active' : '' ?>" role="listitem"
                                data-gallery-src="<?= e(image_url($img['file_path'])) ?>" aria-label="Show photo <?= $i + 1 ?> of <?= count($images) ?>">
                            <img src="<?= e(image_url($img['file_path'])) ?>" alt="" loading="lazy" width="76" height="76">
                        </button>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <div class="surface surface-pad mt-4">
                <h2 class="h5">Description</h2>
                <p class="description-text mb-0" data-testid="listing-description"><?= e($listing['description']) ?></p>
                <?php if ($courses) : ?>
                    <h3 class="h6 mt-4 mb-2">Useful for these courses</h3>
                    <div class="d-flex flex-wrap gap-2">
                        <?php foreach ($courses as $course) : ?>
                            <a class="course-chip" href="<?= e(url('browse.php', ['course' => $course['id']])) ?>">
                                <strong><?= e($course['course_code']) ?></strong> <?= e($course['course_name']) ?>
                                <span class="text-muted">· <?= e($course['department']) ?>, <?= e($course['semester']) ?></span>
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="col-lg-5">
            <div class="surface surface-pad">
                <div class="d-flex justify-content-between gap-2 mb-2">
                    <span class="badge text-bg-light border"><i class="bi bi-<?= category_icon($listing['category_name']) ?> me-1" aria-hidden="true"></i><?= e($listing['category_name']) ?></span>
                    <?= status_badge($listing['status']) ?>
                </div>
                <h1 class="h3 mb-2" data-testid="listing-title"><?= e($listing['title']) ?></h1>
                <div class="detail-price mb-3" data-testid="listing-price"><?= e(format_price($listing['price'])) ?></div>

                <div class="detail-facts mb-4">
                    <div class="detail-fact"><small>Condition</small><strong><?= e(condition_label($listing['item_condition'])) ?></strong></div>
                    <div class="detail-fact"><small>Listed</small><strong><?= e(format_date($listing['created_at'])) ?></strong></div>
                </div>

                <?php if ($isOwner) : ?>
                    <div class="notice notice-info mb-3"><i class="bi bi-person-badge" aria-hidden="true"></i><div>This is your listing<?= $favoriteCount ? ' · saved by ' . $favoriteCount . ' student' . ($favoriteCount === 1 ? '' : 's') : '' ?>.</div></div>
                    <?php if ($isAvailable) : ?>
                        <div class="d-grid gap-2">
                            <a href="<?= e(url('edit-listing.php', ['id' => $id])) ?>" class="btn btn-primary" data-testid="edit-listing"><i class="bi bi-pencil me-1" aria-hidden="true"></i>Edit listing</a>
                            <form method="post" action="<?= e(url('listing-action.php')) ?>" data-confirm="Mark this listing as sold? Buyers will no longer be able to contact you, and you will not be able to edit it." data-confirm-button="Mark as sold">
                                <?= csrf_field() ?>
                                <input type="hidden" name="listing_id" value="<?= $id ?>">
                                <input type="hidden" name="action" value="sold">
                                <input type="hidden" name="return" value="listing">
                                <button type="submit" class="btn btn-light w-100" data-testid="mark-sold"><i class="bi bi-bag-check me-1" aria-hidden="true"></i>Mark as sold</button>
                            </form>
                        </div>
                    <?php endif; ?>
                <?php else : ?>
                    <div class="d-grid gap-2">
                        <?php if ($canContact) : ?>
                            <div class="contact-options" data-testid="contact-options">
                                <?php if ($conversationId !== null) : ?>
                                    <a href="<?= e(url('messages.php', ['c' => $conversationId])) ?>" class="btn btn-primary btn-lg contact-main" data-testid="message-seller">
                                        <i class="bi bi-chat-dots me-2" aria-hidden="true"></i>Message Seller
                                    </a>
                                <?php else : ?>
                                    <button type="button" class="btn btn-primary btn-lg contact-main" data-start-chat="<?= $id ?>" data-testid="message-seller">
                                        <i class="bi bi-chat-dots me-2" aria-hidden="true"></i>Message Seller
                                    </button>
                                <?php endif; ?>
                                <a href="<?= e($mailto) ?>" class="btn btn-outline-primary" data-testid="contact-seller"><i class="bi bi-envelope me-2" aria-hidden="true"></i>Email Seller</a>
                                <?php if ($telLink !== null) : ?>
                                    <a href="<?= e($telLink) ?>" class="btn btn-outline-primary" data-testid="call-seller"><i class="bi bi-telephone me-2" aria-hidden="true"></i>Call Seller</a>
                                <?php endif; ?>
                            </div>
                        <?php elseif ($conversationId !== null) : ?>
                            <a href="<?= e(url('messages.php', ['c' => $conversationId])) ?>" class="btn btn-outline-primary" data-testid="message-seller">
                                <i class="bi bi-chat-dots me-2" aria-hidden="true"></i>Open your conversation
                            </a>
                        <?php elseif ($isAvailable && $user === null) : ?>
                            <a href="<?= e(url('login.php', ['next' => $_SERVER['REQUEST_URI'] ?? ''])) ?>" class="btn btn-primary btn-lg"><i class="bi bi-box-arrow-in-right me-2" aria-hidden="true"></i>Log in to contact the seller</a>
                        <?php endif; ?>
                        <?php if ($isAvailable) : ?>
                            <button type="button" class="btn btn-light<?= $isFavorite ? ' is-active' : '' ?>" data-favorite="<?= $id ?>"
                                    data-logged-in="<?= $user ? '1' : '0' ?>" aria-pressed="<?= $isFavorite ? 'true' : 'false' ?>" data-testid="detail-favorite">
                                <i class="bi bi-heart<?= $isFavorite ? '-fill' : '' ?>" aria-hidden="true"></i>
                                <span data-favorite-text><?= $isFavorite ? 'Saved' : 'Save' ?></span>
                            </button>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>

                <hr class="my-4">
                <div class="seller-card">
                    <span class="avatar" aria-hidden="true"><?= e(initials($listing['seller_name'])) ?></span>
                    <div class="min-w-0">
                        <div class="small text-muted">Seller</div>
                        <div class="fw-semibold" data-testid="seller-name"><?= e($listing['seller_name']) ?></div>
                        <?php if ($user !== null && $canContact) : ?>
                            <div class="small text-truncate"><a href="<?= e($mailto) ?>"><?= e($listing['seller_email']) ?></a></div>
                            <?php if ($telLink !== null) : ?>
                                <div class="small"><a href="<?= e($telLink) ?>" data-testid="seller-phone"><?= e($phone) ?></a></div>
                            <?php endif; ?>
                        <?php elseif ($user === null && $isAvailable) : ?>
                            <div class="small text-muted">Log in to see contact details</div>
                        <?php endif; ?>
                    </div>
                </div>

                <?php if ($user !== null && !$isOwner && $listing['status'] !== 'hidden') : ?>
                    <hr class="my-4">
                    <?php if ($hasReported) : ?>
                        <p class="small text-muted mb-0" data-testid="already-reported"><i class="bi bi-flag-fill me-1" aria-hidden="true"></i>You reported this listing. Thank you, an administrator will review it.</p>
                    <?php else : ?>
                        <button type="button" class="btn btn-link btn-sm text-muted p-0" data-bs-toggle="modal" data-bs-target="#reportModal" data-testid="report-open">
                            <i class="bi bi-flag me-1" aria-hidden="true"></i>Report this listing
                        </button>
                    <?php endif; ?>
                <?php endif; ?>
            </div>

            <div class="notice notice-muted mt-3 small">
                <i class="bi bi-shield-check" aria-hidden="true"></i>
                <div>Meet in a public place on campus and check the item before paying. Never pay in advance to someone you have not met.</div>
            </div>

            <?php if ($isAdmin) : ?>
                <a href="<?= e(url('admin/listings.php', ['q' => $listing['title']])) ?>" class="btn btn-outline-secondary btn-sm mt-3"><i class="bi bi-speedometer2 me-1" aria-hidden="true"></i>Manage in admin</a>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($related) : ?>
        <section class="mt-5" aria-labelledby="relatedTitle">
            <h2 class="section-title mb-3" id="relatedTitle">More in <?= e($listing['category_name']) ?></h2>
            <div class="product-grid">
                <?php
                $favoriteIds = $relatedFavoriteIds;
                $loggedIn = $user !== null;
                foreach ($related as $item) {
                    require __DIR__ . '/includes/partials/listing-card.php';
                }
                ?>
            </div>
        </section>
    <?php endif; ?>
</main>

<?php if ($user !== null && !$isOwner && !$hasReported && $listing['status'] !== 'hidden') : ?>
<div class="modal fade" id="reportModal" tabindex="-1" aria-labelledby="reportModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" id="reportForm" data-listing-id="<?= $id ?>" novalidate>
            <div class="modal-header">
                <h2 class="modal-title h5" id="reportModalTitle">Report this listing</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="text-muted small">Reports are private. An administrator reviews every report. Listings reported by three different students are hidden until reviewed.</p>
                <fieldset class="mb-3">
                    <legend class="form-label">What is wrong?</legend>
                    <?php foreach (['Looks like a scam or fake item', 'Prohibited or unsafe item', 'Wrong category or misleading information', 'Offensive or inappropriate content'] as $i => $reason) : ?>
                        <div class="form-check">
                            <input class="form-check-input" type="radio" name="reason_choice" id="reason<?= $i ?>" value="<?= e($reason) ?>">
                            <label class="form-check-label" for="reason<?= $i ?>"><?= e($reason) ?></label>
                        </div>
                    <?php endforeach; ?>
                </fieldset>
                <label for="reportDetails" class="form-label">Details <span class="text-muted fw-normal">(optional)</span></label>
                <textarea class="form-control" id="reportDetails" rows="3" maxlength="180" placeholder="Add anything that helps the administrator"></textarea>
                <div class="invalid-feedback d-block" id="reportError" role="alert"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-danger" data-testid="report-submit">Send report</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>
<?php require __DIR__ . '/views/layouts/footer.php'; ?>
