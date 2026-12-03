<?php

declare(strict_types=1);

/** Favorites: add, duplicate prevention, sold/hidden prevention, listing. */
final class FavoriteTest extends IntegrationTestCase
{
    private Favorite $favorites;
    private Listing $listings;

    protected function setUp(): void
    {
        parent::setUp();
        $this->favorites = new Favorite($this->pdo);
        $this->listings = new Listing($this->pdo);
    }

    public function testAddListAndRemove(): void
    {
        $buyer = $this->createUser('buyer');
        $id = $this->createListing();

        $this->assertSame(Favorite::ADDED, $this->favorites->add($buyer, $id));
        $this->assertTrue($this->favorites->isFavorite($buyer, $id));
        $this->assertSame([$id], array_map('intval', array_column($this->favorites->getForUser($buyer), 'id')));

        $this->assertTrue($this->favorites->remove($buyer, $id));
        $this->assertFalse($this->favorites->remove($buyer, $id), 'Removing twice reports nothing removed');
        $this->assertFalse($this->favorites->isFavorite($buyer, $id));
    }

    public function testDuplicateFavoriteIsDetected(): void
    {
        $buyer = $this->createUser();
        $id = $this->createListing();
        $this->favorites->add($buyer, $id);

        $this->assertSame(Favorite::ALREADY, $this->favorites->add($buyer, $id));
        $this->assertCount(1, $this->favorites->getForUser($buyer));
    }

    public function testSoldHiddenAndMissingListingsCannotBeFavorited(): void
    {
        $buyer = $this->createUser();
        $seller = $this->createUser();
        $sold = $this->createListing($seller);
        $this->listings->markSold($sold, $seller);
        $hidden = $this->createListing($seller);
        $this->listings->adminSetStatus($hidden, 'hidden');

        $this->assertSame(Favorite::UNAVAILABLE, $this->favorites->add($buyer, $sold));
        $this->assertSame(Favorite::UNAVAILABLE, $this->favorites->add($buyer, $hidden));
        $this->assertSame(Favorite::UNAVAILABLE, $this->favorites->add($buyer, 999999999));
        $this->assertSame([], $this->favorites->getForUser($buyer));
    }

    public function testListKeepsItemsThatBecameSoldAndDropsHiddenOnes(): void
    {
        $buyer = $this->createUser();
        $seller = $this->createUser();
        $willSell = $this->createListing($seller);
        $willHide = $this->createListing($seller);
        $this->favorites->add($buyer, $willSell);
        $this->favorites->add($buyer, $willHide);

        $this->listings->markSold($willSell, $seller);
        $this->listings->adminSetStatus($willHide, 'hidden');

        $rows = $this->favorites->getForUser($buyer);
        $this->assertCount(1, $rows);
        $this->assertSame($willSell, (int) $rows[0]['id']);
        $this->assertSame('sold', $rows[0]['status']);
    }

    public function testFavoriteIdsAmongReturnsOnlyTheUsersFavorites(): void
    {
        $buyer = $this->createUser();
        $a = $this->createListing();
        $b = $this->createListing();
        $this->favorites->add($buyer, $a);

        $this->assertSame([$a], $this->favorites->favoriteIdsAmong($buyer, [$a, $b, 999999999]));
        $this->assertSame([], $this->favorites->favoriteIdsAmong($buyer, []));
    }

    public function testCountForListing(): void
    {
        $id = $this->createListing();
        $this->favorites->add($this->createUser(), $id);
        $this->favorites->add($this->createUser(), $id);
        $this->assertSame(2, $this->favorites->countForListing($id));
    }
}
