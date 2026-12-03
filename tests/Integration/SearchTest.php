<?php

declare(strict_types=1);

/** Marketplace search against MySQL: keywords, filters, courses, sorting, pagination. */
final class SearchTest extends IntegrationTestCase
{
    private Listing $listings;
    private string $tag;

    protected function setUp(): void
    {
        parent::setUp();
        $this->listings = new Listing($this->pdo);
        // A unique word so the tests only see their own listings.
        $this->tag = 'zq' . bin2hex(random_bytes(3));
    }

    private function make(string $title, array $overrides = [], ?int $seller = null): int
    {
        return $this->createListing($seller, $overrides + ['title' => "$title {$this->tag}"]);
    }

    private function ids(array $filters): array
    {
        $result = $this->listings->search(SearchFilters::fromArray($filters + ['q' => $this->tag]));
        return array_map('intval', array_column($result['items'], 'id'));
    }

    public function testKeywordSearchMatchesTitleDescriptionAndCategory(): void
    {
        $calc = $this->make('Casio calculator');
        $book = $this->make('Algorithms textbook', ['category_id' => self::categoryId('Books and Textbooks'), 'description' => 'Hardcover edition with a few pencil marks.']);

        $this->assertSame([$calc], $this->ids(['q' => "{$this->tag} casio"]));
        $this->assertSame([$book], $this->ids(['q' => "{$this->tag} hardcover"]), 'description');
        $this->assertSame([$book], $this->ids(['q' => "{$this->tag} textbooks"]), 'category name');
        $this->assertSame([], $this->ids(['q' => "{$this->tag} casio hardcover"]), 'all words must match');
    }

    public function testOnlyAvailableListingsAreReturned(): void
    {
        $seller = $this->createUser();
        $available = $this->make('Available item', [], $seller);
        $sold = $this->make('Sold item', [], $seller);
        $hidden = $this->make('Hidden item', [], $seller);
        $this->listings->markSold($sold, $seller);
        $this->listings->adminSetStatus($hidden, 'hidden');

        $this->assertSame([$available], $this->ids([]));
    }

    public function testCategoryPriceAndConditionFilters(): void
    {
        $cheap = $this->make('Cheap calc', ['price' => '100', 'item_condition' => 'fair']);
        $mid = $this->make('Mid calc', ['price' => '500', 'item_condition' => 'good']);
        $book = $this->make('A book', ['price' => '300', 'category_id' => self::categoryId('Books and Textbooks')]);

        $this->assertEqualsCanonicalizing([$cheap, $mid], $this->ids(['category' => self::categoryId('Calculators')]));
        $this->assertEqualsCanonicalizing([$mid, $book], $this->ids(['min_price' => '200']));
        $this->assertEqualsCanonicalizing([$cheap, $book], $this->ids(['max_price' => '300']));
        $this->assertSame([$cheap], $this->ids(['condition' => 'fair']));
    }

    public function testCourseMatching(): void
    {
        $linked = $this->make('Course linked notes');
        $this->make('Unlinked notes');
        $courses = new Course($this->pdo);
        $cse101 = (int) $courses->search('CSE101')[0]['id'];
        $courses->setForListing($linked, [$cse101]);

        $this->assertSame([$linked], $this->ids(['course' => $cse101]));
        $this->assertSame([$linked], $this->ids(['department' => 'CSE', 'semester' => 'Semester 1']));
        $this->assertSame([$linked], $this->ids(['q' => "{$this->tag} CSE101"]), 'keyword matches course code');
        $this->assertSame([], $this->ids(['department' => 'BBA']));
    }

    public function testSortingByPrice(): void
    {
        $a = $this->make('Item A', ['price' => '300']);
        $b = $this->make('Item B', ['price' => '100']);
        $c = $this->make('Item C', ['price' => '200']);

        $this->assertSame([$b, $c, $a], $this->ids(['sort' => 'price_asc']));
        $this->assertSame([$a, $c, $b], $this->ids(['sort' => 'price_desc']));
    }

    public function testPagination(): void
    {
        foreach (range(1, 5) as $i) {
            $this->make("Paged item $i");
        }
        $page1 = $this->listings->search(SearchFilters::fromArray(['q' => $this->tag]), 2);
        $page3 = $this->listings->search(SearchFilters::fromArray(['q' => $this->tag, 'page' => 3]), 2);
        $tooFar = $this->listings->search(SearchFilters::fromArray(['q' => $this->tag, 'page' => 99]), 2);

        $this->assertSame(5, $page1['total']);
        $this->assertSame(3, $page1['pages']);
        $this->assertCount(2, $page1['items']);
        $this->assertCount(1, $page3['items']);
        $this->assertSame(3, $tooFar['page'], 'A page past the end shows the last page');
    }

    public function testSqlAndWildcardCharactersAreJustText(): void
    {
        $this->make('Normal item');
        $this->assertSame([], $this->ids(['q' => "{$this->tag} ' OR 1=1 --"]));
        $this->assertSame([], $this->ids(['q' => "{$this->tag} %%"]));
    }
}
