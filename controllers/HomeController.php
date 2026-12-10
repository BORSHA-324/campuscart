<?php

declare(strict_types=1);

/** index.php: the homepage. */
final class HomeController extends Controller
{
    // Hero artwork: four fixed category tiles. It never uses listings, so new
    // uploads can never change the hero's look or push its content down.
    private const HERO_TILES = [
        ['Books and Textbooks', 'tile-indigo'],
        ['Calculators', 'tile-mint'],
        ['Electronics and Gadgets', 'tile-violet'],
        ['Lab Equipment', 'tile-amber'],
    ];

    public function index(): void
    {
        $categories = (new Category(Database::connection()))->getAllWithCounts();

        $this->page('home/index', [
            'heroTiles'      => self::HERO_TILES,
            'categoryIds'    => array_column($categories, 'id', 'name'),
            'homeCategories' => Category::pickForHomepage($categories),
        ], [
            'pageDescription' => 'CampusCart is a student marketplace for second-hand textbooks, notes, calculators, electronics and dorm essentials.',
        ]);
    }
}
