<?php

declare(strict_types=1);

/** Listing CRUD, ownership protection, sold/hidden rules and image records. */
final class ListingTest extends IntegrationTestCase
{
    private Listing $listings;

    protected function setUp(): void
    {
        parent::setUp();
        $this->listings = new Listing($this->pdo);
    }

    public function testCreateAndReadBackWithSellerAndCategory(): void
    {
        $seller = $this->createUser('seller');
        $id = $this->listings->create($seller, self::listingInput());
        $listing = $this->listings->findById($id);

        $this->assertSame('available', $listing['status']);
        $this->assertSame('Calculators', $listing['category_name']);
        $this->assertSame('Test seller', $listing['seller_name']);
        $this->assertSame('1200.50', $listing['price']);
        $this->assertNull($listing['cover_image']);
    }

    public function testInvalidInputIsNotSaved(): void
    {
        $seller = $this->createUser();
        $this->assertValidationError('price', fn () => $this->listings->create($seller, self::listingInput(['price' => '-1'])));
        $this->assertValidationError('category_id', fn () => $this->listings->create($seller, self::listingInput(['category_id' => 999999])));
        $this->assertSame([], $this->listings->getBySeller($seller));
    }

    public function testAnotherUserCannotEditSellOrDeleteTheListing(): void
    {
        $owner = $this->createUser('owner');
        $attacker = $this->createUser('attacker');
        $id = $this->listings->create($owner, self::listingInput());

        $this->assertValidationError('listing', fn () => $this->listings->update($id, $attacker, self::listingInput(['title' => 'Hacked title'])));
        $this->assertValidationError('listing', fn () => $this->listings->markSold($id, $attacker));
        $this->assertValidationError('listing', fn () => $this->listings->deleteBySeller($id, $attacker));

        $listing = $this->listings->findById($id);
        $this->assertSame('Casio fx-991EX calculator', $listing['title']);
        $this->assertSame('available', $listing['status']);
    }

    public function testOwnerCanEditButNotAfterMarkingSold(): void
    {
        $owner = $this->createUser();
        $id = $this->listings->create($owner, self::listingInput());

        $this->listings->update($id, $owner, self::listingInput(['title' => 'Casio fx-991EX, like new', 'price' => '1100']));
        $this->assertSame('Casio fx-991EX, like new', $this->listings->findById($id)['title']);
        $this->assertSame('1100.00', $this->listings->findById($id)['price']);

        $this->listings->markSold($id, $owner);
        $this->assertSame('sold', $this->listings->findById($id)['status']);
        $this->assertValidationError('listing', fn () => $this->listings->update($id, $owner, self::listingInput()));
        $this->assertValidationError('listing', fn () => $this->listings->markSold($id, $owner));
    }

    public function testSellerCannotDeleteHiddenListingButAdminCan(): void
    {
        $owner = $this->createUser();
        $id = $this->listings->create($owner, self::listingInput());
        $this->listings->adminSetStatus($id, 'hidden');

        $this->assertValidationError('listing', fn () => $this->listings->deleteBySeller($id, $owner));
        $this->listings->adminDelete($id);
        $this->assertNull($this->listings->findById($id));
    }

    public function testAdminStatusMustBeKnown(): void
    {
        $id = $this->createListing();
        $this->assertValidationError('status', fn () => $this->listings->adminSetStatus($id, 'deleted'));
        $this->assertValidationError('listing', fn () => $this->listings->adminSetStatus(999999999, 'sold'));
    }

    public function testImagesAreLimitedOwnedAndPathChecked(): void
    {
        $owner = $this->createUser();
        $other = $this->createUser();
        $id = $this->listings->create($owner, self::listingInput());

        $paths = [];
        for ($i = 0; $i < Listing::MAX_IMAGES; $i++) {
            $paths[] = $path = self::randomImagePath();
            $this->listings->addImage($id, $owner, $path);
        }
        $this->assertValidationError('images', fn () => $this->listings->addImage($id, $owner, self::randomImagePath('jpg')));
        $this->assertValidationError('listing', fn () => $this->listings->addImage($id, $other, self::randomImagePath('png')));
        $this->assertSame($paths[0], $this->listings->findById($id)['cover_image'], 'First upload is the cover');

        $firstImageId = (int) $this->listings->getImages($id)[0]['id'];
        $this->assertValidationError('image', fn () => $this->listings->deleteImage($firstImageId, $other));
        $this->assertSame($paths[0], $this->listings->deleteImage($firstImageId, $owner));
        $this->assertSame(Listing::MAX_IMAGES - 1, $this->listings->countImages($id));
    }

    public function testUnsafeImagePathsAreRefused(): void
    {
        $owner = $this->createUser();
        $id = $this->listings->create($owner, self::listingInput());

        foreach (['../../config/database.php', 'uploads/listings/shell.php', 'uploads/listings/' . str_repeat('a', 32) . '.php'] as $bad) {
            try {
                $this->listings->addImage($id, $owner, $bad);
                $this->fail("Accepted unsafe path $bad");
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testDeleteReturnsImagePaths(): void
    {
        $owner = $this->createUser();
        $id = $this->listings->create($owner, self::listingInput());
        $path = self::randomImagePath('jpg');
        $this->listings->addImage($id, $owner, $path);

        $this->assertSame([$path], $this->listings->deleteBySeller($id, $owner));
        $this->assertNull($this->listings->findById($id));
    }

    public function testMyListingsAndLatestAvailable(): void
    {
        $owner = $this->createUser();
        $first = $this->listings->create($owner, self::listingInput(['title' => 'First test item']));
        $second = $this->listings->create($owner, self::listingInput(['title' => 'Second test item']));
        $this->listings->markSold($first, $owner);

        $this->assertSame([$second, $first], array_map('intval', array_column($this->listings->getBySeller($owner), 'id')));

        $latest = array_map('intval', array_column($this->listings->getLatestAvailable(50), 'id'));
        $this->assertContains($second, $latest);
        $this->assertNotContains($first, $latest, 'Sold listings are not shown as available');
    }

    public function testCountByStatusAddsUp(): void
    {
        $counts = $this->listings->countByStatus();
        $this->assertSame($counts['available'] + $counts['sold'] + $counts['hidden'], $counts['total']);
    }
}
