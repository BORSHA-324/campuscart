<?php

declare(strict_types=1);

/**
 * Cleaned-up search and filter values from the browse page (or from the AI
 * smart search). Pure class: no database access, so it is unit-tested.
 *
 * Anything invalid is simply ignored (e.g. ?min_price=abc means "no minimum"),
 * because a broken filter should never break the page.
 */
final class SearchFilters
{
    public const SORTS = [
        'relevance'  => 'Best match',
        'newest'     => 'Newest first',
        'price_asc'  => 'Price: low to high',
        'price_desc' => 'Price: high to low',
    ];
    public const MAX_QUERY_LENGTH = 100;
    public const MAX_KEYWORDS = 6;

    public string $q = '';
    public ?int $category = null;
    public ?string $minPrice = null;
    public ?string $maxPrice = null;
    public string $condition = '';
    public ?int $course = null;
    public string $department = '';
    public string $semester = '';
    public string $sort = 'newest';
    public int $page = 1;

    public static function fromArray(array $input): self
    {
        $f = new self();

        $q = trim((string) preg_replace('/\s+/u', ' ', (string) ($input['q'] ?? '')));
        $f->q = mb_substr($q, 0, self::MAX_QUERY_LENGTH);

        $f->category = self::positiveInt($input['category'] ?? null);
        $f->course = self::positiveInt($input['course'] ?? null);

        $f->minPrice = self::price($input['min_price'] ?? null);
        $f->maxPrice = self::price($input['max_price'] ?? null);
        if ($f->minPrice !== null && $f->maxPrice !== null && (float) $f->minPrice > (float) $f->maxPrice) {
            [$f->minPrice, $f->maxPrice] = [$f->maxPrice, $f->minPrice]; // user swapped them
        }

        $condition = (string) ($input['condition'] ?? '');
        $f->condition = array_key_exists($condition, Listing::CONDITIONS) ? $condition : '';

        $f->department = mb_substr(trim((string) ($input['department'] ?? '')), 0, 100);
        $f->semester = mb_substr(trim((string) ($input['semester'] ?? '')), 0, 50);

        $sort = (string) ($input['sort'] ?? '');
        if (!array_key_exists($sort, self::SORTS)) {
            $sort = $f->q !== '' ? 'relevance' : 'newest';
        }
        if ($sort === 'relevance' && $f->q === '') {
            $sort = 'newest'; // nothing to rank by
        }
        $f->sort = $sort;

        $f->page = self::positiveInt($input['page'] ?? null) ?? 1;

        return $f;
    }

    /**
     * Search words: at least 2 characters, duplicates removed, at most 6.
     * @return string[]
     */
    public function keywords(): array
    {
        $words = preg_split('/[\s,;]+/u', mb_strtolower($this->q)) ?: [];
        $words = array_filter($words, fn (string $w) => mb_strlen($w) >= 2);
        return array_slice(array_values(array_unique($words)), 0, self::MAX_KEYWORDS);
    }

    public function hasFilters(): bool
    {
        return $this->q !== '' || $this->category !== null || $this->minPrice !== null || $this->maxPrice !== null
            || $this->condition !== '' || $this->course !== null || $this->department !== '' || $this->semester !== '';
    }

    /** Query-string values for links (pagination, shareable URLs). */
    public function toQuery(bool $withPage = true): array
    {
        $query = [
            'q'          => $this->q,
            'category'   => $this->category,
            'min_price'  => $this->minPrice,
            'max_price'  => $this->maxPrice,
            'condition'  => $this->condition,
            'course'     => $this->course,
            'department' => $this->department,
            'semester'   => $this->semester,
            'sort'       => $this->sort === 'newest' || ($this->sort === 'relevance' && $this->q !== '') ? null : $this->sort,
            'page'       => $withPage && $this->page > 1 ? $this->page : null,
        ];
        return array_filter($query, fn ($v) => $v !== null && $v !== '');
    }

    private static function positiveInt(mixed $value): ?int
    {
        $int = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        return $int === false ? null : $int;
    }

    private static function price(mixed $value): ?string
    {
        if ($value === null || trim((string) $value) === '') {
            return null;
        }
        return ListingValidator::normalisePrice((string) $value);
    }
}
