<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/** Category::pickForHomepage(): which 8 categories the homepage shows. */
final class CategoryHomepageTest extends TestCase
{
    private static function cats(string ...$names): array
    {
        return array_map(fn ($n, $i) => ['id' => $i + 1, 'name' => $n], $names, array_keys($names));
    }

    public function testFeaturedCategoriesComeFirstInDatabaseOrder(): void
    {
        $picked = Category::pickForHomepage(self::cats('Art Supplies', 'Calculators', 'Bikes', 'Books and Textbooks'));

        $this->assertSame(['Calculators', 'Books and Textbooks', 'Art Supplies', 'Bikes'], array_column($picked, 'name'));
    }

    public function testShowsAtMostEight(): void
    {
        $all = self::cats(...array_merge(Category::HOMEPAGE_FEATURED, ['Other A', 'Other B']));

        $picked = Category::pickForHomepage($all);

        $this->assertCount(8, $picked);
        $this->assertSame(Category::HOMEPAGE_FEATURED, array_column($picked, 'name'));
    }

    public function testOtherCategoriesFillFreePlacesWhenAFeaturedOneIsMissing(): void
    {
        $names = array_slice(Category::HOMEPAGE_FEATURED, 1); // one featured category renamed or removed
        $picked = Category::pickForHomepage(self::cats(...array_merge($names, ['Zebra Things'])));

        $this->assertCount(8, $picked);
        $this->assertSame('Zebra Things', end($picked)['name']);
    }

    public function testEmptyListGivesEmptySelection(): void
    {
        $this->assertSame([], Category::pickForHomepage([]));
    }
}
