<?php

declare(strict_types=1);

/**
 * Pure validation rules for listing forms (no database access).
 *
 * The only rule that needs the database - "does this category exist?" - is
 * passed in as a function, so tests can run without MySQL.
 */
class ListingValidator
{
    public const TITLE_MIN = 5;
    public const TITLE_MAX = 150;
    public const DESCRIPTION_MIN = 20;
    public const DESCRIPTION_MAX = 5000;
    public const PRICE_MAX = 9999999.99;
    // E.164 allows at most 15 digits; 7 covers short local numbers.
    public const PHONE_MIN_DIGITS = 7;
    public const PHONE_MAX_DIGITS = 15;

    /**
     * Returns clean values ready for SQL, or throws ValidationException
     * listing every invalid field.
     *
     * @param callable(int): bool $categoryExists
     * @return array{category:int, title:string, description:string, price:string, condition:string, phone:?string}
     */
    public static function validate(array $input, callable $categoryExists): array
    {
        $errors = [];

        $title = trim((string) preg_replace('/\s+/u', ' ', (string) ($input['title'] ?? '')));
        if (mb_strlen($title) < self::TITLE_MIN || mb_strlen($title) > self::TITLE_MAX) {
            $errors['title'] = 'Title must be between ' . self::TITLE_MIN . ' and ' . self::TITLE_MAX . ' characters.';
        }

        // Keep line breaks in descriptions; only trim the ends.
        $description = trim(str_replace("\r\n", "\n", (string) ($input['description'] ?? '')));
        $descLength = mb_strlen($description);
        if ($descLength < self::DESCRIPTION_MIN || $descLength > self::DESCRIPTION_MAX) {
            $errors['description'] = 'Description must be between ' . self::DESCRIPTION_MIN
                . ' and ' . self::DESCRIPTION_MAX . ' characters.';
        }

        $price = self::normalisePrice((string) ($input['price'] ?? ''));
        if ($price === null) {
            $errors['price'] = 'Enter a price from 0 to 9,999,999.99 with at most two decimals.';
        }

        $condition = (string) ($input['item_condition'] ?? '');
        if (!array_key_exists($condition, Listing::CONDITIONS)) {
            $errors['item_condition'] = 'Please choose a condition.';
        }

        $categoryId = filter_var($input['category_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($categoryId === false || !$categoryExists($categoryId)) {
            $errors['category_id'] = 'Please choose a category.';
        }

        // Optional: an empty field means "no phone number".
        $rawPhone = trim((string) ($input['contact_phone'] ?? ''));
        $phone = $rawPhone === '' ? null : self::normalisePhone($rawPhone);
        if ($rawPhone !== '' && $phone === null) {
            $errors['contact_phone'] = 'Enter a phone number with ' . self::PHONE_MIN_DIGITS . ' to '
                . self::PHONE_MAX_DIGITS . ' digits, e.g. 01712-345678 or +880 1712 345678.';
        }

        if ($errors) {
            throw new ValidationException($errors);
        }

        return [
            'category'    => $categoryId,
            'title'       => $title,
            'description' => $description,
            'price'       => $price,
            'condition'   => $condition,
            'phone'       => $phone,
        ];
    }

    /**
     * Returns the phone number as "+8801712345678" / "01712345678", or null if invalid.
     * Allows spaces, dashes, dots and brackets between digits and one leading "+".
     * The result only contains digits and an optional leading "+", so it is
     * safe inside a tel: link.
     */
    public static function normalisePhone(string $phone): ?string
    {
        $phone = trim($phone);
        if (!preg_match('/^\+?[0-9 ().-]+$/', $phone)) {
            return null;
        }
        $digits = preg_replace('/\D/', '', $phone);
        $length = strlen($digits);
        if ($length < self::PHONE_MIN_DIGITS || $length > self::PHONE_MAX_DIGITS) {
            return null;
        }
        return (str_starts_with($phone, '+') ? '+' : '') . $digits;
    }

    /**
     * Returns the price as a decimal string ("1200.50") or null if invalid.
     * Accepts "1200", "1200.5", "1,200.50"; rejects negatives, "1e5", 3 decimals.
     */
    public static function normalisePrice(string $price): ?string
    {
        $price = str_replace([',', ' '], '', trim($price));
        if (!preg_match('/^\d{1,7}(\.\d{1,2})?$/', $price)) {
            return null;
        }
        return number_format((float) $price, 2, '.', '');
    }
}
