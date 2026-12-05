<?php

declare(strict_types=1);

/**
 * Controller workflows with the real database: listing creation with photos
 * (including rollback), moderation decisions, and AI features with a fake
 * Gemini service (no internet or API key needed).
 */
final class ControllersTest extends IntegrationTestCase
{
    private string $root;
    private string $fixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fixtures = dirname(__DIR__) . '/fixtures';
        if (!is_file($this->fixtures . '/product-blue.png')) {
            require $this->fixtures . '/make-fixtures.php';
        }
        $this->root = sys_get_temp_dir() . '/cc-ctrl-' . bin2hex(random_bytes(4));
        mkdir($this->root);
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        foreach (glob($this->root . '/uploads/listings/*') ?: [] as $file) {
            unlink($file);
        }
        @rmdir($this->root . '/uploads/listings');
        @rmdir($this->root . '/uploads');
        @rmdir($this->root);
    }

    private function uploader(?callable $move = null): ImageUploader
    {
        return new ImageUploader($this->root, 1024 * 1024, fn ($p) => is_file($p), $move ?? fn ($a, $b) => copy($a, $b));
    }

    private function files(string ...$names): array
    {
        $files = ['name' => [], 'tmp_name' => [], 'error' => [], 'size' => []];
        foreach ($names as $name) {
            $files['name'][] = $name;
            $files['tmp_name'][] = $this->fixtures . '/' . $name;
            $files['error'][] = UPLOAD_ERR_OK;
            $files['size'][] = filesize($this->fixtures . '/' . $name);
        }
        return $files;
    }

    private function storedFiles(): array
    {
        return glob($this->root . '/uploads/listings/*') ?: [];
    }

    // ------------------------------------------------------------ listings

    public function testCreateListingWithPhotosAndCourses(): void
    {
        $seller = $this->createUser();
        $controller = new ListingController($this->pdo, $this->uploader());
        $id = $controller->create($seller, self::listingInput(['course_ids' => ['1', '2']]), $this->files('product-blue.png', 'product-green.png'));

        $listing = new Listing($this->pdo);
        $this->assertCount(2, $listing->getImages($id));
        $this->assertCount(2, $this->storedFiles());
        $this->assertCount(2, (new Course($this->pdo))->getForListing($id));
    }

    public function testInvalidPhotoMeansNothingIsSaved(): void
    {
        $seller = $this->createUser();
        $controller = new ListingController($this->pdo, $this->uploader());
        $this->assertValidationError('images', fn () => $controller->create($seller, self::listingInput(), $this->files('product-blue.png', 'not-an-image.jpg')));
        $this->assertSame([], (new Listing($this->pdo))->getBySeller($seller));
        $this->assertSame([], $this->storedFiles());
    }

    public function testFieldAndPhotoErrorsAreReportedTogether(): void
    {
        $controller = new ListingController($this->pdo, $this->uploader());
        try {
            $controller->create($this->createUser(), self::listingInput(['title' => 'x']), $this->files('polyglot.png'));
            $this->fail('Expected ValidationException');
        } catch (ValidationException $e) {
            $this->assertEqualsCanonicalizing(['title', 'images'], array_keys($e->getErrors()));
        }
    }

    public function testFailureWhileSavingRollsBackListingAndFiles(): void
    {
        $seller = $this->createUser();
        $calls = 0;
        $controller = new ListingController($this->pdo, $this->uploader(function ($a, $b) use (&$calls) {
            return ++$calls === 1 ? copy($a, $b) : false; // second file fails to save
        }));
        try {
            $controller->create($seller, self::listingInput(), $this->files('product-blue.png', 'product-green.png'));
            $this->fail('Expected RuntimeException');
        } catch (RuntimeException) {
            $this->assertSame([], (new Listing($this->pdo))->getBySeller($seller), 'listing row rolled back');
            $this->assertSame([], $this->storedFiles(), 'first file deleted again');
        }
    }

    public function testUpdateRemovesSelectedPhotosOnlyFromOwnListing(): void
    {
        $seller = $this->createUser();
        $controller = new ListingController($this->pdo, $this->uploader());
        $id = $controller->create($seller, self::listingInput(), $this->files('product-blue.png', 'product-green.png'));
        $otherId = $controller->create($this->createUser(), self::listingInput(), $this->files('product-blue.png'));

        $listing = new Listing($this->pdo);
        $removeId = (int) $listing->getImages($id)[0]['id'];
        $foreignId = (int) $listing->getImages($otherId)[0]['id'];

        $controller->update($id, $seller, self::listingInput(['title' => 'Updated title here', 'remove_images' => [$removeId, $foreignId]]), null);

        $this->assertSame('Updated title here', $listing->findById($id)['title']);
        $this->assertCount(1, $listing->getImages($id));
        $this->assertCount(1, $listing->getImages($otherId), "Another seller's photo id is ignored");
        $this->assertCount(2, $this->storedFiles());
    }

    public function testDeleteRemovesFilesFromDisk(): void
    {
        $seller = $this->createUser();
        $controller = new ListingController($this->pdo, $this->uploader());
        $id = $controller->create($seller, self::listingInput(), $this->files('product-blue.png'));
        $controller->delete($id, $seller);
        $this->assertSame([], $this->storedFiles());
    }

    // ------------------------------------------------------------ moderation

    private function reportedListing(): int
    {
        $id = $this->createListing();
        $reports = new Report($this->pdo);
        foreach (range(1, 3) as $i) {
            $reports->create($id, $this->createUser('reporter'), 'Looks like a scam');
        }
        return $id;
    }

    public function testAdminRestoreDismissesReports(): void
    {
        $id = $this->reportedListing();
        $admin = new AdminController($this->pdo, $this->uploader());
        $admin->resolveListing($id, 'restore');

        $this->assertSame('available', (new Listing($this->pdo))->findById($id)['status']);
        $this->assertSame(['dismissed'], array_values(array_unique(array_column((new Report($this->pdo))->getForListing($id), 'status'))));
    }

    public function testAdminKeepHiddenMarksReportsReviewed(): void
    {
        $id = $this->reportedListing();
        (new AdminController($this->pdo, $this->uploader()))->resolveListing($id, 'keep_hidden');

        $this->assertSame('hidden', (new Listing($this->pdo))->findById($id)['status']);
        $this->assertSame(['reviewed'], array_values(array_unique(array_column((new Report($this->pdo))->getForListing($id), 'status'))));
        $this->assertNotContains($id, array_map('intval', array_column((new Report($this->pdo))->getFlaggedListings(), 'id')));
    }

    public function testAdminDeleteAndUnknownDecision(): void
    {
        $id = $this->reportedListing();
        $admin = new AdminController($this->pdo, $this->uploader());
        $this->assertValidationError('decision', fn () => $admin->resolveListing($id, 'ban_seller'));
        $admin->resolveListing($id, 'delete');
        $this->assertNull((new Listing($this->pdo))->findById($id));
    }

    public function testAdminCannotDemoteOrDeleteThemselves(): void
    {
        $adminId = $this->createUser('admin');
        (new User($this->pdo))->setRole($adminId, 'admin');
        $admin = new AdminController($this->pdo, $this->uploader());

        $this->assertValidationError('role', fn () => $admin->setUserRole($adminId, $adminId, 'user'));
        $this->assertValidationError('user', fn () => $admin->deleteUser($adminId, $adminId));
        $this->pdo->exec("UPDATE users SET role = 'user' WHERE id = $adminId");
    }

    public function testDashboardStatsComeFromTheDatabase(): void
    {
        $before = (new AdminController($this->pdo, $this->uploader()))->dashboardStats();
        $this->createListing();
        $after = (new AdminController($this->pdo, $this->uploader()))->dashboardStats();

        $this->assertSame($before['listings']['total'] + 1, $after['listings']['total']);
        $this->assertSame($before['users'] + 1, $after['users']);
        $this->assertSame(array_sum($after['by_month']) - array_sum($before['by_month']), 1);
    }

    // ------------------------------------------------------------ AI (fake Gemini)

    private function ai(?string $answerJson, int $status = 200): AIController
    {
        $service = $answerJson === null
            ? new AIService('', 'gemini-3.5-flash-lite')                         // not configured
            : new AIService('test-key', 'gemini-3.5-flash-lite', 10, fn () => [
                'status' => $status,
                'body'   => json_encode(['candidates' => [['content' => ['parts' => [['text' => $answerJson]]], 'finishReason' => 'STOP']]]),
            ]);
        $limiter = new RateLimiter(sys_get_temp_dir() . '/cc-ai-rate-' . bin2hex(random_bytes(4)));
        return new AIController($this->pdo, $service, $limiter, 'test:' . bin2hex(random_bytes(4)));
    }

    public function testPriceAdvisorUsesTheAIAnswer(): void
    {
        $advice = $this->ai('{"min_price":700,"max_price":1100,"suggested_price":900,"confidence":"medium","explanation":"Based on similar calculators."}')
            ->suggestPrice(self::listingInput());
        $this->assertSame('ai', $advice['source']);
        $this->assertSame(900.0, $advice['suggested_price']);
    }

    public function testPriceAdvisorFallsBackToRealListingStatistics(): void
    {
        $tag = 'Zqprice' . bin2hex(random_bytes(2));
        $category = (new Category($this->pdo))->create(self::TEST_CATEGORY_PREFIX . ' Price ' . $tag);
        foreach ([100, 200, 300, 400, 500] as $price) {
            $this->createListing(null, ['category_id' => $category, 'price' => (string) $price]);
        }

        $advice = $this->ai(null)->suggestPrice(self::listingInput(['category_id' => $category]));
        $this->assertSame('statistics', $advice['source']);
        $this->assertSame(300.0, $advice['suggested_price']);
        $this->assertSame(200.0, $advice['min_price']);
        $this->assertSame(400.0, $advice['max_price']);
        $this->assertSame(5, $advice['comparables']);
    }

    public function testPriceAdvisorWithoutAIOrDataGivesAClearError(): void
    {
        $category = (new Category($this->pdo))->create(self::TEST_CATEGORY_PREFIX . ' Empty ' . bin2hex(random_bytes(2)));
        $this->expectException(AIException::class);
        $this->ai(null)->suggestPrice(self::listingInput(['category_id' => $category]));
    }

    public function testDescriptionGeneratorReturnsValidatedText(): void
    {
        $text = $this->ai('{"description":"Casio fx-991EX scientific calculator in like-new condition. Used for two semesters."}')
            ->generateDescription(self::listingInput(['details' => 'used two semesters']));
        $this->assertStringContainsString('Casio fx-991EX', $text);

        $this->expectException(AIException::class);
        $this->ai(null)->generateDescription(self::listingInput());
    }

    public function testSmartSearchUsesAIFiltersOnRealListings(): void
    {
        $tag = 'zqsmart' . bin2hex(random_bytes(2));
        $id = $this->createListing(null, ['title' => "Programming in C $tag", 'category_id' => self::categoryId('Reference and Programming Books')]);
        $outcome = $this->ai(json_encode([
            'keywords' => [$tag], 'category' => 'Reference and Programming Books', 'department' => '', 'semester' => '',
            'course_code' => '', 'condition' => '', 'max_price' => null,
        ]))->searchListings('programming book ' . $tag);

        $this->assertSame('ai', $outcome['source']);
        $this->assertSame([$id], array_map('intval', array_column($outcome['result']['items'], 'id')));
    }

    public function testSmartSearchFallsBackToKeywordSearchWhenAIFails(): void
    {
        $tag = 'zqfallback' . bin2hex(random_bytes(2));
        $id = $this->createListing(null, ['title' => "Lab coat $tag"]);

        $outcome = $this->ai('not json at all')->searchListings($tag);
        $this->assertSame('keyword', $outcome['source']);
        $this->assertNotNull($outcome['notice']);
        $this->assertSame([$id], array_map('intval', array_column($outcome['result']['items'], 'id')));

        $this->assertSame('keyword', $this->ai(null)->searchListings($tag)['source'], 'no key: keyword search');
        $this->assertSame('keyword', $this->ai('{}', 503)->searchListings($tag)['source'], 'service down: keyword search');
    }

    public function testSmartSearchRelaxesFiltersThatMatchNothing(): void
    {
        $tag = 'zqrelax' . bin2hex(random_bytes(2));
        $id = $this->createListing(null, ['title' => "Notes $tag"]);
        $outcome = $this->ai(json_encode([
            'keywords' => [$tag], 'category' => '', 'department' => 'BBA', 'semester' => 'Semester 3',
            'course_code' => '', 'condition' => 'new', 'max_price' => null,
        ]))->searchListings($tag);

        $this->assertTrue($outcome['relaxed']);
        $this->assertSame([$id], array_map('intval', array_column($outcome['result']['items'], 'id')));
    }

    public function testSuspiciousListingCheckIsAdviceOnly(): void
    {
        $id = $this->createListing();
        $check = $this->ai('{"risk_level":"medium","indicators":["Price is far below similar items"],"explanation":"Worth a look."}')
            ->checkListing($id);
        $this->assertSame('medium', $check['risk_level']);
        $this->assertSame('available', (new Listing($this->pdo))->findById($id)['status'], 'nothing changed automatically');
    }

    public function testAIUsageIsRateLimitedPerUser(): void
    {
        putenv('AI_MAX_REQUESTS=2');
        try {
            $controller = $this->ai('{"description":"A long enough description for this calculator listing."}');
            $controller->generateDescription(self::listingInput());
            $controller->generateDescription(self::listingInput());
            try {
                $controller->generateDescription(self::listingInput());
                $this->fail('Expected the third request to be limited');
            } catch (AIException $e) {
                $this->assertSame(AIException::RATE_LIMITED, $e->reason);
            }
        } finally {
            putenv('AI_MAX_REQUESTS');
        }
    }
}
