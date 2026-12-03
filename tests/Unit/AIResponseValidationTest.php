<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * The AI only suggests; its answers are checked before use. These tests feed
 * correct, strange and malicious answers into the validators.
 */
final class AIResponseValidationTest extends TestCase
{
    public function testValidPriceAdviceIsKept(): void
    {
        $advice = AIController::validatePriceAdvice([
            'min_price' => 800, 'max_price' => 1200, 'suggested_price' => 1000, 'confidence' => 'medium', 'explanation' => 'Similar calculators sold for 800-1200.',
        ]);
        $this->assertSame(800.0, $advice['min_price']);
        $this->assertSame(1000.0, $advice['suggested_price']);
        $this->assertSame('medium', $advice['confidence']);
    }

    public function testPriceAdviceIsRepaired(): void
    {
        $advice = AIController::validatePriceAdvice([
            'min_price' => 1200, 'max_price' => 800, 'suggested_price' => 5000, 'confidence' => 'certain', 'explanation' => 'x',
        ]);
        $this->assertSame(800.0, $advice['min_price'], 'min and max are swapped back');
        $this->assertSame(1200.0, $advice['max_price']);
        $this->assertSame(1200.0, $advice['suggested_price'], 'suggestion is kept inside the range');
        $this->assertSame('low', $advice['confidence'], 'unknown confidence becomes low');
    }

    public function testImpossiblePricesAreRejected(): void
    {
        foreach (
            [
            ['min_price' => -1, 'max_price' => 10, 'suggested_price' => 5],
            ['min_price' => 'cheap', 'max_price' => 10, 'suggested_price' => 5],
            ['max_price' => 10, 'suggested_price' => 5],
            ['min_price' => 1, 'max_price' => 99999999, 'suggested_price' => 5],
            ] as $bad
        ) {
            try {
                AIController::validatePriceAdvice($bad + ['confidence' => 'low', 'explanation' => 'x']);
                $this->fail('Accepted ' . json_encode($bad));
            } catch (AIException $e) {
                $this->assertSame(AIException::INVALID_RESPONSE, $e->reason);
            }
        }
    }

    public function testPriceStatistics(): void
    {
        $stats = AIController::priceStats([100, 400, 200, 300, 500]);
        $this->assertSame(5, $stats['count']);
        $this->assertSame(300.0, $stats['median']);
        $this->assertSame(200.0, $stats['q1']);
        $this->assertSame(400.0, $stats['q3']);
        $this->assertSame(0, AIController::priceStats([])['count']);
    }

    public function testComparablesPreferSimilarTitles(): void
    {
        $rows = [
            ['title' => 'Desk lamp', 'price' => '300'],
            ['title' => 'Casio fx-991EX calculator', 'price' => '1100'],
            ['title' => 'Casio calculator old', 'price' => '600'],
        ];
        $ranked = AIController::rankComparables('Casio fx-991EX', $rows, 2);
        $this->assertSame(['Casio fx-991EX calculator', 'Casio calculator old'], array_column($ranked, 'title'));
        $this->assertCount(3, AIController::rankComparables('Unrelated thing', $rows, 10), 'falls back to all rows');
    }

    public function testDescriptionIsCleanedAndChecked(): void
    {
        $this->assertSame(
            "Casio calculator\nWorks well, used for two semesters.",
            AIController::validateDescription(['description' => "## Casio calculator\r\nWorks **well**, used for two semesters."])
        );
        $this->expectException(AIException::class);
        AIController::validateDescription(['description' => 'Too short']);
    }

    public function testSmartSearchKeepsOnlyRealValues(): void
    {
        $categories = [['id' => 2, 'name' => 'Reference and Programming Books'], ['id' => 5, 'name' => 'Calculators']];
        $result = AIController::validateSmartSearch(
            [
                'keywords'    => ['programming', 'book', "'; DROP TABLE users; --", str_repeat('x', 60)],
                'category'    => 'Reference and Programming Books',
                'department'  => 'CSE',
                'semester'    => 'Semester 1',
                'course_code' => 'cse 101',
                'condition'   => '',
                'max_price'   => 500,
            ],
            $categories,
            ['CSE', 'EEE'],
            ['Semester 1', 'Semester 2'],
            ['CSE101' => 11]
        );
        $this->assertSame([
            'q'          => 'programming book DROP TABLE users --', // harmless text: always a bound SQL parameter
            'category'   => 2,
            'department' => 'CSE',
            'semester'   => 'Semester 1',
            'course'     => 11,
            'max_price'  => '500',
        ], $result['filters']);
        $this->assertSame('CSE101', $result['interpretation']['Course']);
    }

    public function testSmartSearchDropsInventedValues(): void
    {
        $result = AIController::validateSmartSearch(
            ['keywords' => ['laptop'], 'category' => 'Spaceships', 'department' => 'Magic', 'semester' => 'Semester 99',
             'course_code' => 'FAKE999', 'condition' => 'mint', 'max_price' => -20],
            [['id' => 5, 'name' => 'Calculators']],
            ['CSE'],
            ['Semester 1'],
            []
        );
        $this->assertSame(['q' => 'laptop'], $result['filters']);
    }

    public function testSmartSearchWithNothingUsableFails(): void
    {
        $this->expectException(AIException::class);
        AIController::validateSmartSearch(['keywords' => [], 'category' => 'Nope'], [], [], [], []);
    }

    public function testRiskCheckValidation(): void
    {
        $check = AIController::validateRiskCheck(['risk_level' => 'high', 'indicators' => ['Asks for payment before meeting', '', 'Price far below median'], 'explanation' => 'Two warning signs.']);
        $this->assertSame('high', $check['risk_level']);
        $this->assertSame(['Asks for payment before meeting', 'Price far below median'], $check['indicators']);

        $this->expectException(AIException::class);
        AIController::validateRiskCheck(['risk_level' => 'ban the seller']);
    }
}
