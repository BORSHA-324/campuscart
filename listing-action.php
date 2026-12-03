<?php

/*
 * Seller actions from the listing page and "My listings": mark sold, delete.
 * POST only, CSRF-protected, and ownership is checked by the model.
 */

declare(strict_types=1);

require __DIR__ . '/includes/app.php';

if (!is_post()) {
    redirect('my-listings.php');
}
require_csrf();
$user = Auth::requireLogin();

$listingId = int_param($_POST, 'listing_id') ?? 0;
$action = (string) ($_POST['action'] ?? '');
$controller = new ListingController(Database::connection(), ImageUploader::default());

try {
    match ($action) {
        'sold'   => $controller->markSold($listingId, (int) $user['id']),
        'delete' => $controller->delete($listingId, (int) $user['id']),
        default  => throw new ValidationException(['action' => 'Unknown action.']),
    };
    Flash::set('success', $action === 'sold' ? 'Marked as sold. Congratulations!' : 'Listing deleted.');
} catch (ValidationException $e) {
    Flash::set('error', $e->getMessage());
}

if (($_POST['return'] ?? '') === 'listing' && $action === 'sold') {
    redirect('listing.php', ['id' => $listingId]);
}
redirect('my-listings.php');
