<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/** Unit tests for cleaning browse/search input. */
final class SearchFiltersTest extends TestCase
{
    public function testEmptyInputGivesDefaults(): void
    {
        $f = SearchFilters::fromArray([]);
        $this->assertSame('', $f->q);
        $this->assertNull($f->category);
        $this->assertSame('newest', $f->sort);
        $this->assertSame(1, $f->page);
        $this->assertFalse($f->hasFilters());
        $this->assertSame([], $f->toQuery());
    }

    public function testValidValuesAreKept(): void
    {
        $f = SearchFilters::fromArray([
            'q' => '  data   structures ', 'category' => '3', 'min_price' => '100', 'max_price' => '1,500.5',
            'condition' => 'good', 'course' => '7', 'sort' => 'price_asc', 'page' => '2',
        ]);
        $this->assertSame('data structures', $f->q);
        $this->assertSame(3, $f->category);
        $this->assertSame('100.00', $f->minPrice);
        $this->assertSame('1500.50', $f->maxPrice);
        $this->assertSame('good', $f->condition);
        $this->assertSame(7, $f->course);
        $this->assertSame('price_asc', $f->sort);
        $this->assertSame(2, $f->page);
        $this->assertTrue($f->hasFilters());
    }

    public function testInvalidValuesAreIgnoredInsteadOfBreakingThePage(): void
    {
        $f = SearchFilters::fromArray([
            'category' => 'abc', 'min_price' => '-5', 'max_price' => 'lots', 'condition' => 'broken',
            'sort' => 'DROP TABLE', 'page' => '-3', 'course' => '0',
        ]);
        $this->assertNull($f->category);
        $this->assertNull($f->minPrice);
        $this->assertNull($f->maxPrice);
        $this->assertSame('', $f->condition);
        $this->assertSame('newest', $f->sort);
        $this->assertSame(1, $f->page);
        $this->assertNull($f->course);
    }

    public function testSwappedPriceRangeIsCorrected(): void
    {
        $f = SearchFilters::fromArray(['min_price' => '900', 'max_price' => '100']);
        $this->assertSame('100.00', $f->minPrice);
        $this->assertSame('900.00', $f->maxPrice);
    }

    public function testSortDefaultsToRelevanceOnlyWhenThereIsAQuery(): void
    {
        $this->assertSame('relevance', SearchFilters::fromArray(['q' => 'calculator'])->sort);
        $this->assertSame('newest', SearchFilters::fromArray(['sort' => 'relevance'])->sort);
    }

    public function testKeywordsAreLowercasedDeduplicatedAndLimited(): void
    {
        $f = SearchFilters::fromArray(['q' => 'Book book a CSE, notes; one two three four five']);
        $this->assertSame(['book', 'cse', 'notes', 'one', 'two', 'three'], $f->keywords());
    }

    public function testQueryIsCutTo100Characters(): void
    {
        $this->assertSame(100, mb_strlen(SearchFilters::fromArray(['q' => str_repeat('x', 300)])->q));
    }

    public function testToQueryRoundTrip(): void
    {
        $input = ['q' => 'lab coat', 'category' => '8', 'max_price' => '500', 'sort' => 'price_desc', 'page' => '3'];
        $query = SearchFilters::fromArray($input)->toQuery();
        $this->assertSame(['q' => 'lab coat', 'category' => 8, 'max_price' => '500.00', 'sort' => 'price_desc', 'page' => 3], $query);
        $this->assertSame($query, SearchFilters::fromArray($query)->toQuery());
        $this->assertArrayNotHasKey('page', SearchFilters::fromArray($input)->toQuery(false));
    }
}
