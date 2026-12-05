<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for listing form rules: title, description, price, condition
 * and category. The "category exists" database check is replaced by a
 * simple function so these tests do not need MySQL.
 */
final class ListingValidatorTest extends TestCase
{
    private static function input(array $overrides = []): array
    {
        return $overrides + [
            'title'          => 'Casio fx-991EX calculator',
            'description'    => 'Used for two semesters, all buttons work, cover included.',
            'price'          => '1200.50',
            'item_condition' => 'like_new',
            'category_id'    => '5',
        ];
    }

    private static function validate(array $input, bool $categoryExists = true): array
    {
        return ListingValidator::validate($input, fn (int $id): bool => $categoryExists);
    }

    /** Asserts that validation fails and reports an error for exactly these fields. */
    private function assertInvalidFields(array $input, array $fields, bool $categoryExists = true): void
    {
        try {
            self::validate($input, $categoryExists);
            $this->fail('Expected a ValidationException');
        } catch (ValidationException $e) {
            $this->assertSame($fields, array_keys($e->getErrors()));
        }
    }

    public function testValidInputIsCleanedForTheDatabase(): void
    {
        $data = self::validate(self::input(['title' => '  Casio   fx-991EX  ']));

        $this->assertSame([
            'category'    => 5,
            'title'       => 'Casio fx-991EX',
            'description' => 'Used for two semesters, all buttons work, cover included.',
            'price'       => '1200.50',
            'condition'   => 'like_new',
            'phone'       => null,
        ], $data);
    }

    public static function validPhones(): array
    {
        return [
            'local mobile'            => ['01712345678', '01712345678'],
            'local with dash'         => ['01712-345678', '01712345678'],
            'international, spaces'   => ['+880 1712 345678', '+8801712345678'],
            'brackets and dots'       => ['(02) 9876.5432', '0298765432'],
            '7 digits (shortest)'     => ['1234567', '1234567'],
            '15 digits (E.164 limit)' => ['+123456789012345', '+123456789012345'],
        ];
    }

    #[DataProvider('validPhones')]
    public function testAcceptsAndNormalisesPhoneNumbers(string $input, string $expected): void
    {
        $this->assertSame($expected, ListingValidator::normalisePhone($input));
        $this->assertSame($expected, self::validate(self::input(['contact_phone' => $input]))['phone']);
    }

    public static function invalidPhones(): array
    {
        return [
            '6 digits'          => ['123456'],
            '16 digits'         => ['1234567890123456'],
            'letters'           => ['0171-CALL-ME'],
            'plus in middle'    => ['0171+2345678'],
            'link injection'    => ['01712345678" onclick="x'],
            'other url scheme'  => ['javascript:alert(1)'],
            'only separators'   => ['--- ---'],
        ];
    }

    #[DataProvider('invalidPhones')]
    public function testRejectsInvalidPhoneNumbers(string $phone): void
    {
        $this->assertNull(ListingValidator::normalisePhone($phone));
        $this->assertInvalidFields(self::input(['contact_phone' => $phone]), ['contact_phone']);
    }

    public function testPhoneIsOptional(): void
    {
        $this->assertNull(self::validate(self::input(['contact_phone' => '   ']))['phone']);
        $this->assertNull(self::validate(self::input())['phone']);
    }

    public static function titles(): array
    {
        return [
            '4 characters'   => [str_repeat('a', 4), false],
            '5 characters'   => [str_repeat('a', 5), true],
            '150 characters' => [str_repeat('a', 150), true],
            '151 characters' => [str_repeat('a', 151), false],
        ];
    }

    #[DataProvider('titles')]
    public function testTitleLengthBoundaries(string $title, bool $valid): void
    {
        if ($valid) {
            $this->assertSame($title, self::validate(self::input(['title' => $title]))['title']);
        } else {
            $this->assertInvalidFields(self::input(['title' => $title]), ['title']);
        }
    }

    public static function descriptions(): array
    {
        return [
            '19 characters'   => [str_repeat('d', 19), false],
            '20 characters'   => [str_repeat('d', 20), true],
            '5000 characters' => [str_repeat('d', 5000), true],
            '5001 characters' => [str_repeat('d', 5001), false],
        ];
    }

    #[DataProvider('descriptions')]
    public function testDescriptionLengthBoundaries(string $description, bool $valid): void
    {
        if ($valid) {
            $this->assertSame($description, self::validate(self::input(['description' => $description]))['description']);
        } else {
            $this->assertInvalidFields(self::input(['description' => $description]), ['description']);
        }
    }

    public function testDescriptionKeepsLineBreaks(): void
    {
        $text = "Line one of the description.\r\nLine two of the description.";
        $this->assertSame(
            "Line one of the description.\nLine two of the description.",
            self::validate(self::input(['description' => $text]))['description']
        );
    }

    public static function validPrices(): array
    {
        return [
            'free item'         => ['0', '0.00'],
            'whole number'      => ['1200', '1200.00'],
            'one decimal'       => ['99.5', '99.50'],
            'thousands comma'   => ['1,200.50', '1200.50'],
            'maximum'           => ['9999999.99', '9999999.99'],
        ];
    }

    #[DataProvider('validPrices')]
    public function testAcceptsAndNormalisesValidPrices(string $input, string $expected): void
    {
        $this->assertSame($expected, ListingValidator::normalisePrice($input));
    }

    public static function invalidPrices(): array
    {
        return [
            'negative'        => ['-5'],
            'three decimals'  => ['12.345'],
            'scientific'      => ['1e5'],
            'text'            => ['abc'],
            'over maximum'    => ['10000000'],
            'empty'           => [''],
            'only a dot'      => ['.'],
        ];
    }

    #[DataProvider('invalidPrices')]
    public function testRejectsInvalidPrices(string $price): void
    {
        $this->assertNull(ListingValidator::normalisePrice($price));
        $this->assertInvalidFields(self::input(['price' => $price]), ['price']);
    }

    public function testRejectsUnknownCondition(): void
    {
        $this->assertInvalidFields(self::input(['item_condition' => 'broken']), ['item_condition']);
    }

    public function testAcceptsEveryDefinedCondition(): void
    {
        foreach (array_keys(Listing::CONDITIONS) as $condition) {
            $this->assertSame($condition, self::validate(self::input(['item_condition' => $condition]))['condition']);
        }
    }

    public function testRejectsCategoryThatDoesNotExist(): void
    {
        $this->assertInvalidFields(self::input(), ['category_id'], categoryExists: false);
    }

    public function testRejectsNonNumericCategoryWithoutAskingTheDatabase(): void
    {
        $asked = false;
        try {
            ListingValidator::validate(self::input(['category_id' => 'abc']), function () use (&$asked) {
                $asked = true;
                return true;
            });
            $this->fail('Expected a ValidationException');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('category_id', $e->getErrors());
        }
        $this->assertFalse($asked, 'The category lookup should not run for invalid ids');
    }

    public function testReportsAllInvalidFieldsTogether(): void
    {
        $this->assertInvalidFields(
            ['title' => 'x', 'description' => 'short', 'price' => '-1', 'item_condition' => '', 'category_id' => '0'],
            ['title', 'description', 'price', 'item_condition', 'category_id']
        );
    }
}
