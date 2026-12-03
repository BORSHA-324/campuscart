<?php

declare(strict_types=1);

/**
 * The AI features. AIAssistant does the work (prompts, checking every AI answer,
 * fallbacks); AIService talks to Gemini. This controller only reads the request,
 * checks who may use a feature and turns the outcome into a page or JSON.
 *
 *   ai-search.php                 searchPage()           page with AI search
 *   api/smart-search.php          smartSearch()          AI feature 3 (results are real listings)
 *   api/suggest-price.php         suggestPrice()         AI feature 1 (falls back to statistics)
 *   api/generate-description.php  generateDescription()  AI feature 2 (only a suggestion)
 *   api/check-listing.php         checkListing()         AI feature 4 (admins only, hints only)
 */
final class AIController extends Controller
{
    private const PAGE_PATH = 'ai-search.php';
    private const EXAMPLES = [
        'Need programming books for first semester CSE',
        'Cheap scientific calculator under 1000',
        'Lab coat or lab equipment for physics',
        'Data structures book in good condition',
    ];

    /** ai-search.php?q=...&page=2 */
    public function searchPage(): void
    {
        $pdo = Database::connection();
        $query = $this->searchQuery();
        $loggedIn = Auth::check();
        $ai = AIService::fromEnv();
        $results = null;
        $error = null;

        if ($query !== '') {
            try {
                $outcome = (new AIAssistant($pdo, $ai, RateLimiter::default(), $this->visitorKey($loggedIn)))
                    ->searchListings($query, $this->searchPageNumber());
                $results = $this->resultsData($pdo, $outcome, $query, $loggedIn);
            } catch (ValidationException $e) {
                $error = $e->getMessage();
            }
        }

        $this->page('ai/search', [
            'query'        => $query,
            'examples'     => self::EXAMPLES,
            'aiConfigured' => $ai->isConfigured(),
            'error'        => $error,
            'results'      => $results,
        ], [
            'pageTitle'       => 'AI search',
            'pageDescription' => 'Describe what you need in plain words and CampusCart finds matching second-hand listings.',
            'pageScripts'     => ['ai-search.js'],
        ]);
    }

    /** GET api/smart-search.php?q=need programming books for first semester CSE&page=1 */
    public function smartSearch(): void
    {
        $pdo = Database::connection();
        $query = $this->searchQuery();
        $loggedIn = Auth::check();

        $assistant = new AIAssistant($pdo, AIService::fromEnv(), RateLimiter::default(), $this->visitorKey($loggedIn));
        try {
            $outcome = $assistant->searchListings($query, $this->searchPageNumber());
        } catch (ValidationException $e) {
            $this->jsonError($e->getMessage(), 422);
        }

        $this->json([
            'ok'             => true,
            'html'           => View::fetch('partials/ai-search-results', $this->resultsData($pdo, $outcome, $query, $loggedIn)),
            'source'         => $outcome['source'],
            'interpretation' => $outcome['interpretation'],
            'total'          => $outcome['result']['total'],
        ]);
    }

    /** POST api/suggest-price.php  {title, category_id, item_condition, description, listing_id?} */
    public function suggestPrice(): void
    {
        $this->requireApiPost();
        $user = $this->requireApiLogin();

        try {
            $advice = $this->assistantFor($user)->suggestPrice($this->input());
        } catch (ValidationException $e) {
            $this->jsonError($e->getMessage(), 422);
        } catch (AIException $e) {
            $this->aiError($e);
        }

        $this->json(['ok' => true, 'advice' => $advice + ['currency' => Env::get('CURRENCY_SYMBOL', '৳')]]);
    }

    /**
     * POST api/generate-description.php  {title, category_id, item_condition, details}
     * The text is only a suggestion: the seller reviews and edits it before anything is saved.
     */
    public function generateDescription(): void
    {
        $this->requireApiPost();
        $user = $this->requireApiLogin();

        try {
            $description = $this->assistantFor($user)->generateDescription($this->input());
        } catch (ValidationException $e) {
            $this->jsonError($e->getMessage(), 422);
        } catch (AIException $e) {
            $this->aiError($e);
        }

        $this->json(['ok' => true, 'description' => $description]);
    }

    /**
     * POST api/check-listing.php  {listing_id}   administrators only.
     * Returns hints; it never hides, deletes or bans anything by itself.
     */
    public function checkListing(): void
    {
        $this->requireApiPost();
        $admin = $this->requireApiAdmin();
        $listingId = $this->intParam($this->input(), 'listing_id');
        if ($listingId === null) {
            $this->jsonError('Invalid request.', 422);
        }

        try {
            $check = $this->assistantFor($admin)->checkListing($listingId);
        } catch (ValidationException $e) {
            $this->jsonError($e->getMessage(), 404);
        } catch (AIException $e) {
            $this->aiError($e);
        }

        $this->json(['ok' => true, 'check' => $check]);
    }

    /** The search sentence: trimmed, at most 200 characters. */
    private function searchQuery(): string
    {
        return mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 200);
    }

    private function searchPageNumber(): int
    {
        return $this->intParam($_GET, 'page') ?? 1;
    }

    /** Rate-limit key: the user, or the IP address for guests. */
    private function visitorKey(bool $loggedIn): string
    {
        return $loggedIn ? 'user:' . Auth::id() : 'ip:' . client_ip();
    }

    private function assistantFor(array $user): AIAssistant
    {
        return new AIAssistant(Database::connection(), AIService::fromEnv(), RateLimiter::default(), 'user:' . $user['id']);
    }

    /** AI unavailable: 429 when the user's AI limit is reached, otherwise 503. */
    private function aiError(AIException $e): never
    {
        $this->jsonError($e->getMessage(), $e->reason === AIException::RATE_LIMITED ? 429 : 503, ['reason' => $e->reason]);
    }

    /** Variables for views/partials/ai-search-results. */
    private function resultsData(PDO $pdo, array $outcome, string $query, bool $loggedIn): array
    {
        $ids = array_column($outcome['result']['items'], 'id');
        return [
            'outcome'     => $outcome,
            'query'       => $query,
            'loggedIn'    => $loggedIn,
            'favoriteIds' => $loggedIn ? (new Favorite($pdo))->favoriteIdsAmong((int) Auth::id(), $ids) : [],
            'pagePath'    => self::PAGE_PATH,
        ];
    }
}
