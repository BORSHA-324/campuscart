<?php

declare(strict_types=1);

/** categories.php: every category with its number of available listings. */
final class CategoryController extends Controller
{
    public function index(): void
    {
        $this->page('categories/index', [
            'categories' => (new Category(Database::connection()))->getAllWithCounts(),
        ], [
            'pageTitle'       => 'Categories',
            'pageDescription' => 'All CampusCart categories: textbooks, notes, calculators, electronics, lab equipment, dorm essentials and more.',
        ]);
    }
}
