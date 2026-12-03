<?php

declare(strict_types=1);

/**
 * Seller actions on listings: create, update, delete, mark sold.
 *
 * Creating or updating is all-or-nothing: the form data and every photo are
 * checked first; then the database rows are written inside a transaction.
 * If anything fails, the transaction is rolled back and any photo files that
 * were already saved are deleted again, so no half-created listing remains.
 */
class ListingController
{
    private Listing $listings;
    private Course $courses;

    public function __construct(private PDO $pdo, private ImageUploader $uploader)
    {
        $this->listings = new Listing($pdo);
        $this->courses = new Course($pdo);
    }

    /** @return int the new listing id */
    public function create(int $sellerId, array $input, ?array $files): int
    {
        $uploads = ImageUploader::normaliseFiles($files);
        $validatedImages = $this->validateAll($input, $uploads, Listing::MAX_IMAGES);

        $storedPaths = [];
        $this->pdo->beginTransaction();
        try {
            $listingId = $this->listings->create($sellerId, $input);
            $this->courses->setForListing($listingId, (array) ($input['course_ids'] ?? []));

            $storedPaths = $this->uploader->store($validatedImages);
            foreach ($storedPaths as $path) {
                $this->listings->addImage($listingId, $sellerId, $path);
            }

            $this->pdo->commit();
            return $listingId;
        } catch (Throwable $e) {
            $this->rollBack($storedPaths);
            throw $e;
        }
    }

    /** Updates text fields, courses, removes selected photos and adds new ones. */
    public function update(int $listingId, int $sellerId, array $input, ?array $files): void
    {
        $listing = $this->listings->findById($listingId);
        if ($listing === null || (int) $listing['seller_id'] !== $sellerId) {
            throw new ValidationException(['listing' => 'Listing not found.']);
        }
        if ($listing['status'] !== 'available') {
            throw new ValidationException(['listing' => 'Sold or hidden listings cannot be edited.']);
        }

        $existing = $this->listings->getImages($listingId);
        $existingIds = array_map('intval', array_column($existing, 'id'));
        // Only ids that really belong to this listing are accepted for removal.
        $removeIds = array_values(array_intersect($existingIds, array_map('intval', (array) ($input['remove_images'] ?? []))));
        $slotsLeft = Listing::MAX_IMAGES - count($existing) + count($removeIds);

        $uploads = ImageUploader::normaliseFiles($files);
        $validatedImages = $this->validateAll($input, $uploads, $slotsLeft);

        $storedPaths = [];
        $removedPaths = [];
        $this->pdo->beginTransaction();
        try {
            $this->listings->update($listingId, $sellerId, $input);
            $this->courses->setForListing($listingId, (array) ($input['course_ids'] ?? []));
            foreach ($removeIds as $imageId) {
                $removedPaths[] = $this->listings->deleteImage($imageId, $sellerId);
            }
            $storedPaths = $this->uploader->store($validatedImages);
            foreach ($storedPaths as $path) {
                $this->listings->addImage($listingId, $sellerId, $path);
            }
            $this->pdo->commit();
        } catch (Throwable $e) {
            $this->rollBack($storedPaths);
            throw $e;
        }

        // Delete removed files only after the database change is committed.
        $this->uploader->deleteFiles($removedPaths);
    }

    public function delete(int $listingId, int $sellerId): void
    {
        $paths = $this->listings->deleteBySeller($listingId, $sellerId);
        $this->uploader->deleteFiles($paths);
    }

    public function markSold(int $listingId, int $sellerId): void
    {
        $this->listings->markSold($listingId, $sellerId);
    }

    /** Validates the form fields and the photos together so all errors show at once. */
    private function validateAll(array $input, array $uploads, int $slotsLeft): array
    {
        $errors = [];
        try {
            $this->listings->validateInput($input);
        } catch (ValidationException $e) {
            $errors = $e->getErrors();
        }

        $validatedImages = [];
        try {
            $validatedImages = $this->uploader->validate($uploads, $slotsLeft);
        } catch (ValidationException $e) {
            $errors += $e->getErrors();
        }

        if ($errors) {
            throw new ValidationException($errors);
        }
        return $validatedImages;
    }

    private function rollBack(array $storedPaths): void
    {
        if ($this->pdo->inTransaction()) {
            $this->pdo->rollBack();
        }
        $this->uploader->deleteFiles($storedPaths);
    }
}
