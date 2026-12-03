<?php

declare(strict_types=1);

/**
 * Listing pages: listing.php (show), sell.php (create), edit-listing.php (edit),
 * my-listings.php (mine), listing-action.php (mark sold / delete) and
 * api/courses.php (course picker). Saving a listing with its photos is done
 * by ListingService; the data comes from the Listing, Course, Favorite,
 * Report and Conversation models.
 */
final class ListingController extends Controller
{
    /** listing.php?id=5 */
    public function show(): void
    {
        $pdo = Database::connection();
        $listings = new Listing($pdo);

        $id = $this->intParam($_GET, 'id');
        $listing = $id ? $listings->findById($id) : null;
        $user = $this->user();
        if ($listing === null || !Listing::isVisibleTo($listing, $user)) {
            $this->notFound();
        }

        $isOwner = $user !== null && (int) $user['id'] === (int) $listing['seller_id'];
        $isAvailable = $listing['status'] === 'available';
        $related = $isAvailable ? $listings->getRelated($id, (int) $listing['category_id']) : [];
        $favorites = new Favorite($pdo);
        // contact_phone only ever holds digits and an optional leading "+" (ListingValidator::normalisePhone).
        $phone = $listing['contact_phone'] ?? null;

        $this->page('listings/show', [
            'id'                 => $id,
            'listing'            => $listing,
            'user'               => $user,
            'isOwner'            => $isOwner,
            'isAdmin'            => $user !== null && $user['role'] === 'admin',
            'isAvailable'        => $isAvailable,
            'canContact'         => $isAvailable && $user !== null && !$isOwner,
            'images'             => $listings->getImages($id),
            'courses'            => (new Course($pdo))->getForListing($id),
            'related'            => $related,
            'relatedFavoriteIds' => $user ? $favorites->favoriteIdsAmong((int) $user['id'], array_column($related, 'id')) : [],
            'isFavorite'         => $user !== null && $favorites->isFavorite((int) $user['id'], $id),
            'favoriteCount'      => $isOwner ? $favorites->countForListing($id) : 0,
            'hasReported'        => $user !== null && !$isOwner && (new Report($pdo))->hasReported($id, (int) $user['id']),
            'reportReasons'      => Report::REASONS,
            'mailto'             => self::mailto($listing),
            'phone'              => $phone,
            'telLink'            => $phone !== null ? 'tel:' . $phone : null,
            // A buyer who already wrote to the seller can reopen the chat, even after the item is sold.
            'conversationId'     => ($user !== null && !$isOwner) ? (new Conversation($pdo))->findIdFor($id, (int) $user['id']) : null,
        ], [
            'pageTitle'       => $listing['title'],
            'pageDescription' => mb_strimwidth(preg_replace('/\s+/', ' ', $listing['description']), 0, 155, '…'),
            'pageScripts'     => ['listing.js'],
        ]);
    }

    /** sell.php: the empty form (GET) or a new listing (POST). */
    public function create(): void
    {
        $user = $this->requireLogin();
        $pdo = Database::connection();

        $errors = [];
        // Sellers usually list with the same number, so start with the last one they used.
        $values = ['contact_phone' => (new Listing($pdo))->latestPhoneForSeller((int) $user['id']) ?? ''];
        $selectedCourses = [];

        if ($this->isPost()) {
            if (self::uploadWasTooLarge()) {
                $errors['images'] = 'The upload was too large. Please choose fewer or smaller photos.';
            } else {
                $this->requireCsrf();
                $values = $_POST;
                try {
                    $id = (new ListingService($pdo, ImageUploader::default()))
                        ->create((int) $user['id'], $_POST, $_FILES['images'] ?? null);
                    Flash::set('success', 'Your listing is live!');
                    $this->redirect('listing.php', ['id' => $id]);
                } catch (ValidationException $e) {
                    $errors = $e->getErrors();
                    $selectedCourses = self::postedCourses(new Course($pdo));
                }
            }
        }

        $this->page('listings/create', [
            'form' => $this->formData($pdo, $values, $errors, $selectedCourses, url('sell.php'), 'Publish listing'),
        ], ['pageTitle' => 'Sell an item', 'pageScripts' => ['listing-form.js']]);
    }

    /** edit-listing.php?id=5: only the seller, only while the listing is available. */
    public function edit(): void
    {
        $user = $this->requireLogin();
        $pdo = Database::connection();
        $listings = new Listing($pdo);
        $courses = new Course($pdo);

        $id = $this->intParam($_GET, 'id');
        $listing = $id ? $listings->findById($id) : null;

        // Someone else's listing looks exactly like a missing one (no information leak).
        if ($listing === null || (int) $listing['seller_id'] !== (int) $user['id']) {
            $this->notFound();
        }
        if ($listing['status'] !== 'available') {
            Flash::set('warning', $listing['status'] === 'sold'
                ? 'Sold listings cannot be edited.'
                : 'This listing is hidden while an administrator reviews it, so it cannot be edited.');
            $this->redirect('my-listings.php');
        }

        $errors = [];
        $values = $listing;
        $selectedCourses = $courses->getForListing($id);

        if ($this->isPost()) {
            if (self::uploadWasTooLarge()) {
                $errors['images'] = 'The upload was too large. Please choose fewer or smaller photos.';
            } else {
                $this->requireCsrf();
                $values = $_POST;
                try {
                    (new ListingService($pdo, ImageUploader::default()))
                        ->update($id, (int) $user['id'], $_POST, $_FILES['images'] ?? null);
                    Flash::set('success', 'Your changes were saved.');
                    $this->redirect('listing.php', ['id' => $id]);
                } catch (ValidationException $e) {
                    $errors = $e->getErrors();
                    $selectedCourses = self::postedCourses($courses);
                }
            }
        }

        $form = $this->formData($pdo, $values, $errors, $selectedCourses, url('edit-listing.php', ['id' => $id]), 'Save changes');
        $form['existingImages'] = $listings->getImages($id);

        $this->page('listings/edit', ['id' => $id, 'listing' => $listing, 'form' => $form], [
            'pageTitle'   => 'Edit listing',
            'pageScripts' => ['listing-form.js'],
        ]);
    }

    /** my-listings.php?status=sold */
    public function mine(): void
    {
        $user = $this->requireLogin();
        $all = (new Listing(Database::connection()))->getBySeller((int) $user['id']);

        $tabs = ['all' => 'All', 'available' => 'Available', 'sold' => 'Sold', 'hidden' => 'Hidden'];
        $tab = array_key_exists($_GET['status'] ?? '', $tabs) ? $_GET['status'] : 'all';
        $counts = ['all' => count($all)];
        foreach (Listing::STATUSES as $s) {
            $counts[$s] = count(array_filter($all, fn ($l) => $l['status'] === $s));
        }

        $this->page('listings/mine', [
            'tabs'   => $tabs,
            'tab'    => $tab,
            'counts' => $counts,
            'shown'  => $tab === 'all' ? $all : array_values(array_filter($all, fn ($l) => $l['status'] === $tab)),
        ], ['pageTitle' => 'My listings']);
    }

    /**
     * listing-action.php: mark sold or delete, from the listing page and "My listings".
     * POST only, CSRF-protected, and ownership is checked by the model.
     */
    public function action(): void
    {
        if (!$this->isPost()) {
            $this->redirect('my-listings.php');
        }
        $this->requireCsrf();
        $user = $this->requireLogin();

        $listingId = $this->intParam($_POST, 'listing_id') ?? 0;
        $action = (string) ($_POST['action'] ?? '');
        $service = new ListingService(Database::connection(), ImageUploader::default());

        try {
            match ($action) {
                'sold'   => $service->markSold($listingId, (int) $user['id']),
                'delete' => $service->delete($listingId, (int) $user['id']),
                default  => throw new ValidationException(['action' => 'Unknown action.']),
            };
            Flash::set('success', $action === 'sold' ? 'Marked as sold. Congratulations!' : 'Listing deleted.');
        } catch (ValidationException $e) {
            Flash::set('error', $e->getMessage());
        }

        if (($_POST['return'] ?? '') === 'listing' && $action === 'sold') {
            $this->redirect('listing.php', ['id' => $listingId]);
        }
        $this->redirect('my-listings.php');
    }

    /** GET api/courses.php?q=CSE10: matching courses for the course picker. */
    public function courses(): void
    {
        $courses = (new Course(Database::connection()))->search($this->query('q'), 15);

        $this->json(['ok' => true, 'courses' => array_map(fn ($c) => [
            'id'          => (int) $c['id'],
            'course_code' => $c['course_code'],
            'course_name' => $c['course_name'],
            'department'  => $c['department'],
            'semester'    => $c['semester'],
        ], $courses)]);
    }

    /** Variables for views/partials/listing-form. */
    private function formData(PDO $pdo, array $values, array $errors, array $selectedCourses, string $action, string $label): array
    {
        return [
            'values'          => $values,
            'errors'          => $errors,
            'categories'      => (new Category($pdo))->getAll(),
            'selectedCourses' => $selectedCourses,
            'existingImages'  => [],
            'formAction'      => $action,
            'submitLabel'     => $label,
            'aiEnabled'       => AIService::fromEnv()->isConfigured(),
            'maxMb'           => Env::getInt('UPLOAD_MAX_FILE_MB', 5),
        ];
    }

    /** If the upload is bigger than post_max_size, PHP drops the whole body (and the CSRF token). */
    private static function uploadWasTooLarge(): bool
    {
        return empty($_POST) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0;
    }

    /** The courses picked in a form that failed validation, so they stay selected. */
    private static function postedCourses(Course $courses): array
    {
        return array_filter(array_map(
            fn ($id) => $courses->findById((int) $id),
            array_slice((array) ($_POST['course_ids'] ?? []), 0, 10)
        ));
    }

    private static function mailto(array $listing): string
    {
        return 'mailto:' . rawurlencode($listing['seller_email'])
            . '?subject=' . rawurlencode('CampusCart: ' . $listing['title'])
            . '&body=' . rawurlencode("Hi {$listing['seller_name']},\n\nI saw your listing \"{$listing['title']}\" on CampusCart. Is it still available?\n\n");
    }
}
