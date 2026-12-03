<?php

declare(strict_types=1);

require __DIR__ . '/includes/app.php';

$user = Auth::requireLogin();
$pdo = Database::connection();

$errors = [];
// Sellers usually list with the same number, so start with the last one they used.
$values = ['contact_phone' => (new Listing($pdo))->latestPhoneForSeller((int) $user['id']) ?? ''];
$selectedCourses = [];

if (is_post()) {
    // If the upload is bigger than post_max_size, PHP drops the whole body (and the CSRF token).
    if (empty($_POST) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        $errors['images'] = 'The upload was too large. Please choose fewer or smaller photos.';
    } else {
        require_csrf();
        $values = $_POST;
        try {
            $controller = new ListingService($pdo, ImageUploader::default());
            $id = $controller->create((int) $user['id'], $_POST, $_FILES['images'] ?? null);
            Flash::set('success', 'Your listing is live!');
            redirect('listing.php', ['id' => $id]);
        } catch (ValidationException $e) {
            $errors = $e->getErrors();
            $courses = new Course($pdo);
            $selectedCourses = array_filter(array_map(
                fn ($id) => $courses->findById((int) $id),
                array_slice((array) ($_POST['course_ids'] ?? []), 0, 10)
            ));
        }
    }
}

$categories = (new Category($pdo))->getAll();
$aiEnabled = AIService::fromEnv()->isConfigured();
$formAction = url('sell.php');
$submitLabel = 'Publish listing';

$pageTitle = 'Sell an item';
$pageScripts = ['listing-form.js'];
require __DIR__ . '/views/layouts/header.php';
?>
<main id="main" class="container pb-5">
    <div class="page-header">
        <nav aria-label="breadcrumb"><ol class="breadcrumb mb-2"><li class="breadcrumb-item"><a href="<?= e(url()) ?>">Home</a></li><li class="breadcrumb-item active" aria-current="page">Sell an item</li></ol></nav>
        <h1>Sell an item</h1>
        <p class="text-muted mb-0">Give your unused things a second life. Listing is free.</p>
    </div>
    <?php require __DIR__ . '/includes/partials/listing-form.php'; ?>
</main>
<?php require __DIR__ . '/views/layouts/footer.php'; ?>
