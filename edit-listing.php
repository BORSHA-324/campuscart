<?php

declare(strict_types=1);

require __DIR__ . '/includes/app.php';

$user = Auth::requireLogin();
$pdo = Database::connection();
$listings = new Listing($pdo);
$courses = new Course($pdo);

$id = int_param($_GET, 'id');
$listing = $id ? $listings->findById($id) : null;

// Someone else's listing looks exactly like a missing one (no information leak).
if ($listing === null || (int) $listing['seller_id'] !== (int) $user['id']) {
    not_found();
}
if ($listing['status'] !== 'available') {
    Flash::set('warning', $listing['status'] === 'sold'
        ? 'Sold listings cannot be edited.'
        : 'This listing is hidden while an administrator reviews it, so it cannot be edited.');
    redirect('my-listings.php');
}

$errors = [];
$values = $listing;
$selectedCourses = $courses->getForListing($id);

if (is_post()) {
    if (empty($_POST) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        $errors['images'] = 'The upload was too large. Please choose fewer or smaller photos.';
    } else {
        require_csrf();
        $values = $_POST;
        try {
            (new ListingService($pdo, ImageUploader::default()))->update($id, (int) $user['id'], $_POST, $_FILES['images'] ?? null);
            Flash::set('success', 'Your changes were saved.');
            redirect('listing.php', ['id' => $id]);
        } catch (ValidationException $e) {
            $errors = $e->getErrors();
            $selectedCourses = array_filter(array_map(
                fn ($cid) => $courses->findById((int) $cid),
                array_slice((array) ($_POST['course_ids'] ?? []), 0, 10)
            ));
        }
    }
}

$categories = (new Category($pdo))->getAll();
$existingImages = $listings->getImages($id);
$aiEnabled = AIService::fromEnv()->isConfigured();
$formAction = url('edit-listing.php', ['id' => $id]);
$submitLabel = 'Save changes';

$pageTitle = 'Edit listing';
$pageScripts = ['listing-form.js'];
require __DIR__ . '/views/layouts/header.php';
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
    <?php require __DIR__ . '/includes/partials/listing-form.php'; ?>
</main>
<?php require __DIR__ . '/views/layouts/footer.php'; ?>
