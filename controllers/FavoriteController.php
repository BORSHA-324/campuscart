<?php

declare(strict_types=1);

/** favorites.php (saved listings) and api/favorite.php (save / remove with one click). */
final class FavoriteController extends Controller
{
    /** favorites.php */
    public function index(): void
    {
        $user = $this->requireLogin();
        $items = (new Favorite(Database::connection()))->getForUser((int) $user['id']);

        $this->page('favorites/index', [
            'items'       => $items,
            'favoriteIds' => array_map('intval', array_column($items, 'id')),
        ], ['pageTitle' => 'Favorites', 'pageScripts' => ['favorites.js']]);
    }

    /**
     * POST api/favorite.php  {listing_id, action: "add" | "remove"}
     * Requires login and a CSRF token.
     */
    public function toggle(): void
    {
        $this->requireApiPost();
        $user = $this->requireApiLogin();
        $input = $this->input();

        $listingId = $this->intParam($input, 'listing_id');
        $action = (string) ($input['action'] ?? '');
        if ($listingId === null || !in_array($action, ['add', 'remove'], true)) {
            $this->jsonError('Invalid request.', 422);
        }

        $favorites = new Favorite(Database::connection());

        if ($action === 'remove') {
            $favorites->remove((int) $user['id'], $listingId);
            $this->json(['ok' => true, 'favorited' => false, 'message' => 'Removed from favorites.']);
        }

        $result = $favorites->add((int) $user['id'], $listingId);
        if ($result === Favorite::UNAVAILABLE) {
            $this->jsonError('This item is no longer available, so it cannot be saved.', 409);
        }
        $this->json([
            'ok'        => true,
            'favorited' => true,
            'message'   => $result === Favorite::ADDED ? 'Saved to your favorites.' : 'Already in your favorites.',
        ]);
    }
}
