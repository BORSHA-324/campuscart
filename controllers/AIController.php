<?php

declare(strict_types=1);

/**
 * The four AI features. Every AI answer is validated before it is used;
 * the AI only ever suggests - users and admins make the decisions.
 *
 *  1. suggestPrice()         price range from real CampusCart listings
 *  2. generateDescription()  tidy description using only the seller's facts
 *  3. smartSearch()          turns a sentence into search filters for real listings
 *  4. checkListing()         risk hints for administrators (no automatic action)
 */
class AIController
{
    public function __construct(
        private PDO $pdo,
        private AIService $ai,
        private RateLimiter $limiter,
        private string $rateKey
    ) {
    }

    // ================================================================ 1. Price advisor

    public function suggestPrice(array $input): array
    {
        $title = trim((string) ($input['title'] ?? ''));
        $condition = (string) ($input['item_condition'] ?? '');
        $categoryId = (int) ($input['category_id'] ?? 0);
        $category = (new Category($this->pdo))->findById($categoryId);
        $description = mb_substr(trim((string) ($input['description'] ?? '')), 0, 1500);

        if (mb_strlen($title) < 3 || $category === null || !isset(Listing::CONDITIONS[$condition])) {
            throw new ValidationException(['form' => 'Enter a title, category and condition first.']);
        }

        $rows = (new Listing($this->pdo))->getPriceComparables($categoryId, (int) ($input['listing_id'] ?? 0));
        $comparables = self::rankComparables($title, $rows, 12);
        $stats = self::priceStats(array_map(fn ($r) => (float) $r['price'], $comparables));

        try {
            $this->checkRateLimit();
            $lines = array_map(
                fn ($r) => sprintf('- "%s" | %s | %s | %s', mb_substr($r['title'], 0, 80), $r['price'], Listing::CONDITIONS[$r['item_condition']] ?? $r['item_condition'], $r['status']),
                $comparables
            );
            $prompt = "Item to price:\n"
                . "Title: $title\nCategory: {$category['name']}\nCondition: " . Listing::CONDITIONS[$condition] . "\n"
                . 'Seller notes: ' . ($description !== '' ? $description : '(none)') . "\n\n"
                . 'Comparable listings on CampusCart (title | price | condition | status):' . "\n"
                . ($lines ? implode("\n", $lines) : '(none found)') . "\n\n"
                . 'Currency: the same unit as the comparable prices (' . Env::get('CURRENCY_SYMBOL', '৳') . ').';

            $answer = $this->ai->generateJson(
                'You help university students price second-hand items on a campus marketplace. '
                . 'Base the estimate on the comparable listings when they exist. Do not invent market data, '
                . 'shop prices or statistics. If there are few or no comparables, say so and use low confidence. '
                . 'Keep the explanation under 60 words. Prices are numbers without currency symbols.',
                $prompt,
                [
                    'type' => 'object',
                    'properties' => [
                        'min_price'       => ['type' => 'number', 'minimum' => 0],
                        'max_price'       => ['type' => 'number', 'minimum' => 0],
                        'suggested_price' => ['type' => 'number', 'minimum' => 0],
                        'confidence'      => ['type' => 'string', 'enum' => ['low', 'medium', 'high']],
                        'explanation'     => ['type' => 'string'],
                    ],
                    'required' => ['min_price', 'max_price', 'suggested_price', 'confidence', 'explanation'],
                ]
            );
            $advice = self::validatePriceAdvice($answer);
            return $advice + ['source' => 'ai', 'comparables' => count($comparables)];
        } catch (AIException $e) {
            // Fallback without AI: simple statistics of real similar listings.
            if ($stats['count'] >= 3) {
                return [
                    'min_price'       => $stats['q1'],
                    'max_price'       => $stats['q3'],
                    'suggested_price' => $stats['median'],
                    'confidence'      => $stats['count'] >= 8 ? 'medium' : 'low',
                    'explanation'     => 'AI is unavailable, so this range is calculated from the prices of '
                        . $stats['count'] . ' similar listings in this category on CampusCart (middle 50%).',
                    'source'          => 'statistics',
                    'comparables'     => $stats['count'],
                    'notice'          => $e->getMessage(),
                ];
            }
            throw $e;
        }
    }

    /**
     * Keeps listings whose titles share words with the item, most similar first.
     * Falls back to the newest listings of the category if none share words.
     */
    public static function rankComparables(string $title, array $rows, int $limit): array
    {
        $words = array_filter(
            preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($title)) ?: [],
            fn ($w) => mb_strlen($w) >= 3
        );
        $scored = [];
        foreach ($rows as $i => $row) {
            $rowWords = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($row['title'])) ?: [];
            $scored[] = ['score' => count(array_intersect($words, $rowWords)), 'order' => $i, 'row' => $row];
        }
        $matching = array_filter($scored, fn ($s) => $s['score'] > 0);
        $pool = $matching ?: $scored;
        usort($pool, fn ($a, $b) => [$b['score'], $a['order']] <=> [$a['score'], $b['order']]);
        return array_column(array_slice($pool, 0, $limit), 'row');
    }

    /** Count, min, max, median and quartiles of a list of prices. */
    public static function priceStats(array $prices): array
    {
        sort($prices);
        $n = count($prices);
        if ($n === 0) {
            return ['count' => 0, 'min' => 0.0, 'max' => 0.0, 'median' => 0.0, 'q1' => 0.0, 'q3' => 0.0];
        }
        $quantile = function (float $q) use ($prices, $n): float {
            $pos = ($n - 1) * $q;
            $low = (int) floor($pos);
            $high = (int) ceil($pos);
            return round($prices[$low] + ($prices[$high] - $prices[$low]) * ($pos - $low), 2);
        };
        return [
            'count'  => $n,
            'min'    => (float) $prices[0],
            'max'    => (float) $prices[$n - 1],
            'median' => $quantile(0.5),
            'q1'     => $quantile(0.25),
            'q3'     => $quantile(0.75),
        ];
    }

    /** Checks the AI's price answer and repairs harmless problems (e.g. min > max). */
    public static function validatePriceAdvice(array $a): array
    {
        foreach (['min_price', 'max_price', 'suggested_price'] as $key) {
            if (!isset($a[$key]) || !is_numeric($a[$key]) || (float) $a[$key] < 0 || (float) $a[$key] > ListingValidator::PRICE_MAX) {
                throw new AIException('The AI suggested an invalid price. Please set your own price.', AIException::INVALID_RESPONSE);
            }
        }
        $min = round((float) $a['min_price'], 2);
        $max = round((float) $a['max_price'], 2);
        if ($min > $max) {
            [$min, $max] = [$max, $min];
        }
        $suggested = min(max(round((float) $a['suggested_price'], 2), $min), $max);

        $confidence = in_array($a['confidence'] ?? '', ['low', 'medium', 'high'], true) ? $a['confidence'] : 'low';
        $explanation = trim((string) ($a['explanation'] ?? ''));
        if ($explanation === '') {
            throw new AIException('The AI answer was incomplete. Please try again.', AIException::INVALID_RESPONSE);
        }

        return [
            'min_price'       => $min,
            'max_price'       => $max,
            'suggested_price' => $suggested,
            'confidence'      => $confidence,
            'explanation'     => mb_substr($explanation, 0, 600),
        ];
    }

    // ================================================================ 2. Description generator

    public function generateDescription(array $input): string
    {
        $title = trim((string) ($input['title'] ?? ''));
        $condition = (string) ($input['item_condition'] ?? '');
        $category = (new Category($this->pdo))->findById((int) ($input['category_id'] ?? 0));
        $details = mb_substr(trim((string) ($input['details'] ?? '')), 0, 2000);

        if (mb_strlen($title) < 3 || $category === null || !isset(Listing::CONDITIONS[$condition])) {
            throw new ValidationException(['form' => 'Enter a title, category and condition first.']);
        }

        $this->checkRateLimit();
        $answer = $this->ai->generateJson(
            'You write short, friendly, honest product descriptions for a student second-hand marketplace. '
            . 'Use ONLY facts given by the seller. Never invent specifications, features, brands, editions, '
            . 'accessories, defects or condition details. If information is missing, simply leave it out. '
            . 'Write 60 to 150 words in plain text (no markdown, no headings, no emojis). '
            . 'You may use short lines starting with "- " for key facts.',
            "Title: $title\nCategory: {$category['name']}\nCondition: " . Listing::CONDITIONS[$condition]
                . "\nSeller's notes: " . ($details !== '' ? $details : '(none given)'),
            [
                'type' => 'object',
                'properties' => ['description' => ['type' => 'string']],
                'required' => ['description'],
            ]
        );
        return self::validateDescription($answer);
    }

    public static function validateDescription(array $answer): string
    {
        $text = trim(str_replace("\r\n", "\n", (string) ($answer['description'] ?? '')));
        $text = (string) preg_replace('/^#+\s*/m', '', $text);     // drop markdown headings
        $text = str_replace(['**', '__'], '', $text);              // drop bold markers
        $length = mb_strlen($text);
        if ($length < ListingValidator::DESCRIPTION_MIN) {
            throw new AIException('The AI could not write a description from these details. Add a few more notes and try again.', AIException::INVALID_RESPONSE);
        }
        return mb_substr($text, 0, ListingValidator::DESCRIPTION_MAX);
    }

    // ================================================================ 3. Smart search

    /**
     * Interprets a plain-language request into search filters.
     * Returns ['filters' => input for SearchFilters, 'interpretation' => labels, 'source' => 'ai'|'keyword', 'notice' => ?string]
     */
    public function smartSearch(string $query): array
    {
        $query = mb_substr(trim((string) preg_replace('/\s+/u', ' ', $query)), 0, 200);
        if (mb_strlen($query) < 2) {
            throw new ValidationException(['q' => 'Describe what you are looking for.']);
        }

        $categories = (new Category($this->pdo))->getAll();
        $courseModel = new Course($this->pdo);
        $departments = $courseModel->getDepartments();
        $semesters = $courseModel->getSemesters();

        try {
            $this->checkRateLimit();
            $answer = $this->ai->generateJson(
                'You convert a student\'s shopping request for a campus second-hand marketplace into search filters. '
                . 'Only use values from the allowed lists; use an empty string when unsure. '
                . 'keywords: 1-4 short product words that would appear in a listing title (e.g. "programming", "calculator"); '
                . 'do not include words like "need", "cheap", "semester" or department names. '
                . 'semester must look like "Semester 1". "first semester" means "Semester 1". '
                . 'max_price: a number only if the user states a budget, otherwise null.',
                'Request: ' . $query,
                [
                    'type' => 'object',
                    'properties' => [
                        'keywords'    => ['type' => 'array', 'items' => ['type' => 'string'], 'maxItems' => 4],
                        'category'    => ['type' => 'string', 'enum' => array_merge([''], array_column($categories, 'name'))],
                        'department'  => ['type' => 'string', 'enum' => array_merge([''], $departments)],
                        'semester'    => ['type' => 'string', 'enum' => array_merge([''], $semesters)],
                        'course_code' => ['type' => 'string'],
                        'condition'   => ['type' => 'string', 'enum' => array_merge([''], array_keys(Listing::CONDITIONS))],
                        'max_price'   => ['type' => ['number', 'null']],
                    ],
                    'required' => ['keywords', 'category', 'department', 'semester', 'course_code', 'condition', 'max_price'],
                ],
                512
            );
            $courseIds = [];
            foreach ($courseModel->getAll() as $course) {
                $courseIds[strtoupper($course['course_code'])] = (int) $course['id'];
            }
            $result = self::validateSmartSearch($answer, $categories, $departments, $semesters, $courseIds);
            return $result + ['source' => 'ai', 'notice' => null];
        } catch (AIException $e) {
            // Fallback: normal keyword search with the user's own words.
            return [
                'filters'        => ['q' => $query],
                'interpretation' => [],
                'source'         => 'keyword',
                'notice'         => $e->getMessage() . ' Showing a normal keyword search instead.',
            ];
        }
    }

    /**
     * Smart search end to end: interpret the sentence, then search REAL listings.
     * If the AI's filters are too strict and find nothing, they are relaxed step
     * by step (keep keywords + category, then keywords only).
     */
    public function searchListings(string $query, int $page = 1): array
    {
        $smart = $this->smartSearch($query);
        $listings = new Listing($this->pdo);

        $attempts = [$smart['filters']];
        if ($smart['source'] === 'ai') {
            $attempts[] = array_intersect_key($smart['filters'], array_flip(['q', 'category', 'max_price']));
            $attempts[] = array_intersect_key($smart['filters'], array_flip(['q']));
            $attempts[] = ['q' => $query];
        }

        $relaxed = false;
        foreach (array_values(array_unique(array_filter($attempts), SORT_REGULAR)) as $i => $filterInput) {
            $filters = SearchFilters::fromArray($filterInput + ['page' => $page]);
            $result = $listings->search($filters);
            if ($result['total'] > 0) {
                $relaxed = $i > 0;
                break;
            }
        }

        return $smart + ['result' => $result, 'search_filters' => $filters, 'relaxed' => $relaxed];
    }

    /**
     * Accepts only values that exist in CampusCart (categories, departments,
     * semesters, course codes). Anything else from the AI is dropped.
     */
    public static function validateSmartSearch(array $a, array $categories, array $departments, array $semesters, array $courseIdsByCode): array
    {
        $filters = [];
        $labels = [];

        $keywords = [];
        foreach (array_slice((array) ($a['keywords'] ?? []), 0, 4) as $word) {
            $word = trim((string) preg_replace('/[^\p{L}\p{N}\s+#.-]/u', '', (string) $word));
            if (mb_strlen($word) >= 2 && mb_strlen($word) <= 40) {
                $keywords[] = $word;
            }
        }
        if ($keywords) {
            $filters['q'] = implode(' ', array_unique($keywords));
            $labels['Keywords'] = $filters['q'];
        }

        $categoryName = (string) ($a['category'] ?? '');
        foreach ($categories as $cat) {
            if ($cat['name'] === $categoryName) {
                $filters['category'] = (int) $cat['id'];
                $labels['Category'] = $cat['name'];
            }
        }

        $department = (string) ($a['department'] ?? '');
        if (in_array($department, $departments, true)) {
            $filters['department'] = $department;
            $labels['Department'] = $department;
        }
        $semester = (string) ($a['semester'] ?? '');
        if (in_array($semester, $semesters, true)) {
            $filters['semester'] = $semester;
            $labels['Semester'] = $semester;
        }

        $code = strtoupper(preg_replace('/\s+/', '', (string) ($a['course_code'] ?? '')));
        if ($code !== '' && isset($courseIdsByCode[$code])) {
            $filters['course'] = $courseIdsByCode[$code];
            $labels['Course'] = $code;
        }

        $condition = (string) ($a['condition'] ?? '');
        if (isset(Listing::CONDITIONS[$condition])) {
            $filters['condition'] = $condition;
            $labels['Condition'] = Listing::CONDITIONS[$condition];
        }

        $maxPrice = $a['max_price'] ?? null;
        if (is_numeric($maxPrice) && (float) $maxPrice > 0 && (float) $maxPrice <= ListingValidator::PRICE_MAX) {
            $filters['max_price'] = (string) round((float) $maxPrice, 2);
            $labels['Max price'] = $filters['max_price'];
        }

        if (!$filters) {
            throw new AIException('The AI could not understand this request.', AIException::INVALID_RESPONSE);
        }
        return ['filters' => $filters, 'interpretation' => $labels];
    }

    // ================================================================ 4. Suspicious listing detector

    /** Admin-only assistance: risk hints for one listing. Never changes anything. */
    public function checkListing(int $listingId): array
    {
        $listing = (new Listing($this->pdo))->findById($listingId);
        if ($listing === null) {
            throw new ValidationException(['listing' => 'Listing not found.']);
        }

        $rows = (new Listing($this->pdo))->getPriceComparables((int) $listing['category_id'], $listingId, 60);
        $stats = self::priceStats(array_map(fn ($r) => (float) $r['price'], $rows));
        $imageCount = (new Listing($this->pdo))->countImages($listingId);

        $this->checkRateLimit();
        // Seller name and email are deliberately NOT sent.
        $answer = $this->ai->generateJson(
            'You help administrators of a student second-hand marketplace spot listings that may need a closer look '
            . '(e.g. scams, prohibited items, misleading prices, contact details asking to pay outside the platform, '
            . 'spam, or text that does not match the category). Be fair and cautious: list only concrete indicators '
            . 'found in the data, do not accuse anyone, and do not recommend punishments. '
            . 'Use "low" when nothing stands out. Keep the explanation under 70 words.',
            "Title: {$listing['title']}\nCategory: {$listing['category_name']}\nCondition: "
                . Listing::CONDITIONS[$listing['item_condition']] . "\nPrice: {$listing['price']}\nPhotos: $imageCount\n"
                . "Description:\n" . mb_substr($listing['description'], 0, 3000) . "\n\n"
                . 'Price context for this category on CampusCart: '
                . ($stats['count'] > 0
                    ? "{$stats['count']} listings, median {$stats['median']}, range {$stats['min']}-{$stats['max']}."
                    : 'no other listings to compare.'),
            [
                'type' => 'object',
                'properties' => [
                    'risk_level'  => ['type' => 'string', 'enum' => ['low', 'medium', 'high']],
                    'indicators'  => ['type' => 'array', 'items' => ['type' => 'string'], 'maxItems' => 6],
                    'explanation' => ['type' => 'string'],
                ],
                'required' => ['risk_level', 'indicators', 'explanation'],
            ]
        );
        return self::validateRiskCheck($answer);
    }

    public static function validateRiskCheck(array $a): array
    {
        $risk = (string) ($a['risk_level'] ?? '');
        if (!in_array($risk, ['low', 'medium', 'high'], true)) {
            throw new AIException('The AI answer was incomplete. Please try again.', AIException::INVALID_RESPONSE);
        }
        $indicators = [];
        foreach (array_slice((array) ($a['indicators'] ?? []), 0, 6) as $item) {
            $item = trim((string) $item);
            if ($item !== '') {
                $indicators[] = mb_substr($item, 0, 200);
            }
        }
        return [
            'risk_level'  => $risk,
            'indicators'  => $indicators,
            'explanation' => mb_substr(trim((string) ($a['explanation'] ?? '')), 0, 600),
        ];
    }

    // ================================================================ shared

    private function checkRateLimit(): void
    {
        if (!$this->ai->isConfigured()) {
            return; // nothing is sent, so nothing to limit
        }
        $max = max(1, Env::getInt('AI_MAX_REQUESTS', 20));
        $window = max(60, Env::getInt('AI_WINDOW_SECONDS', 600));
        if (!$this->limiter->attempt('ai:' . $this->rateKey, $max, $window)) {
            $minutes = (int) ceil($this->limiter->retryAfter('ai:' . $this->rateKey, $window) / 60);
            throw new AIException("You have reached the AI usage limit. Please try again in $minutes minute(s).", AIException::RATE_LIMITED);
        }
    }
}
