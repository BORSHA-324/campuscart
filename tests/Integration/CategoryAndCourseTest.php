<?php

declare(strict_types=1);

/** Category management rules and course matching. */
final class CategoryAndCourseTest extends IntegrationTestCase
{
    private Category $categories;
    private Course $courses;

    protected function setUp(): void
    {
        parent::setUp();
        $this->categories = new Category($this->pdo);
        $this->courses = new Course($this->pdo);
    }

    public function testCreateRenameAndDeleteAnEmptyCategory(): void
    {
        $id = $this->categories->create('  ' . self::TEST_CATEGORY_PREFIX . '   One ');
        $this->assertSame(self::TEST_CATEGORY_PREFIX . ' One', $this->categories->findById($id)['name']);

        $this->categories->rename($id, self::TEST_CATEGORY_PREFIX . ' Two');
        $this->assertSame(self::TEST_CATEGORY_PREFIX . ' Two', $this->categories->findById($id)['name']);

        $this->categories->delete($id);
        $this->assertFalse($this->categories->exists($id));
    }

    public function testDuplicateNamesAreRejectedIgnoringCase(): void
    {
        $this->assertValidationError('name', fn () => $this->categories->create('calculators'));
        $id = $this->categories->create(self::TEST_CATEGORY_PREFIX . ' Three');
        $this->assertValidationError('name', fn () => $this->categories->rename($id, 'CALCULATORS'));
    }

    public function testCategoryNameLength(): void
    {
        $this->assertValidationError('name', fn () => $this->categories->create('A'));
        $this->assertValidationError('name', fn () => $this->categories->create(str_repeat('a', 81)));
    }

    public function testCategoryInUseCannotBeDeletedAndCountsAreCorrect(): void
    {
        $id = $this->categories->create(self::TEST_CATEGORY_PREFIX . ' InUse');
        $this->createListing(null, ['category_id' => $id]);

        $this->assertValidationError('category', fn () => $this->categories->delete($id));

        $row = array_values(array_filter($this->categories->getAllWithCounts(), fn ($c) => (int) $c['id'] === $id))[0];
        $this->assertSame(1, (int) $row['listing_count']);
        $this->assertSame(1, (int) $row['available_count']);
    }

    public function testCourseSearchByCodeNameAndDepartment(): void
    {
        $this->assertSame(['CSE207'], array_column($this->courses->search('CSE207'), 'course_code'));
        $this->assertContains('CSE205', array_column($this->courses->search('algorithm'), 'course_code'));
        $this->assertNotEmpty($this->courses->search('BBA'));
    }

    public function testCourseSearchTreatsWildcardsLiterally(): void
    {
        $this->assertSame([], $this->courses->search('%'));
        $this->assertSame([], $this->courses->search('_'));
        $this->assertSame([], $this->courses->search('   '));
    }

    public function testLinkingCoursesToAListing(): void
    {
        $id = $this->createListing();
        $first = (int) $this->courses->search('CSE101')[0]['id'];
        $second = (int) $this->courses->search('CSE105')[0]['id'];

        $this->courses->setForListing($id, [$first, $second, $second, 999999999, -1]);
        $this->assertEqualsCanonicalizing([$first, $second], array_map('intval', array_column($this->courses->getForListing($id), 'id')));

        $this->courses->setForListing($id, [$second]);
        $this->assertSame([$second], array_map('intval', array_column($this->courses->getForListing($id), 'id')));

        $this->courses->setForListing($id, []);
        $this->assertSame([], $this->courses->getForListing($id));

        $this->assertValidationError('courses', fn () => $this->courses->setForListing($id, range(1, 11)));
    }

    public function testDepartmentsAndSemestersAreListed(): void
    {
        $this->assertContains('CSE', $this->courses->getDepartments());
        $this->assertContains('Semester 1', $this->courses->getSemesters());
    }
}
