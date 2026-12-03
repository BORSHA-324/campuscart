<?php

declare(strict_types=1);

/**
 * browse.php (search page with filters) and api/search.php (the same results
 * as HTML inside JSON, for browse.js). The filter rules are in SearchFilters,
 * the query in Listing::search().
 */
final class SearchController extends Controller
{
    private const PAGE_PATH = 'browse.php';

    /** browse.php?q=&category=&min_price=&max_price=&condition=&course=&sort=&page= */
    public function browse(): void
    {
        $pdo = Database::connection();
        $search = $this->search($pdo);
        $filters = $search['filters'];
        $categories = (new Category($pdo))->getAll();

        $activeCategory = null;
        foreach ($categories as $cat) {
            if ((int) $cat['id'] === $filters->category) {
                $activeCategory = $cat;
            }
        }

        $this->page('search/browse', $search + [
            'categories'     => $categories,
            'activeCategory' => $activeCategory,
            'activeCourse'   => $filters->course ? (new Course($pdo))->findById($filters->course) : null,
        ], [
            'pageTitle'       => $activeCategory ? $activeCategory['name'] : ($filters->q !== '' ? 'Search: ' . $filters->q : 'Browse products'),
            'pageDescription' => 'Browse second-hand textbooks, notes, calculators, electronics and more from students on CampusCart.',
            'pageScripts'     => ['browse.js'],
        ]);
    }

    /**
     * GET api/search.php?q=&category=&min_price=&max_price=&condition=&sort=&page=
     * Real available listings as rendered card HTML + counts.
     */
    public function results(): void
    {
        $search = $this->search(Database::connection());
        $result = $search['result'];

        // The same partial the page uses, so the markup exists in one place only.
        $this->json([
            'ok'    => true,
            'html'  => View::fetch('partials/search-results', $search),
            'total' => $result['total'],
            'page'  => $result['page'],
            'pages' => $result['pages'],
            'query' => $search['filters']->toQuery(),
        ]);
    }

    /** Runs the search from the query string; returns the variables of partials/search-results. */
    private function search(PDO $pdo): array
    {
        $filters = SearchFilters::fromArray($_GET);
        $result = (new Listing($pdo))->search($filters);
        $loggedIn = Auth::check();

        return [
            'filters'     => $filters,
            'result'      => $result,
            'loggedIn'    => $loggedIn,
            'favoriteIds' => $loggedIn ? (new Favorite($pdo))->favoriteIdsAmong(Auth::id(), array_column($result['items'], 'id')) : [],
            'pagePath'    => self::PAGE_PATH,
        ];
    }
}
