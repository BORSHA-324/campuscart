<?php

declare(strict_types=1);

/**
 * Reporting rules and the automatic hide after three distinct reports,
 * including a real concurrency test with several PHP processes.
 */
final class ReportTest extends IntegrationTestCase
{
    private Report $reports;
    private Listing $listings;

    protected function setUp(): void
    {
        parent::setUp();
        $this->reports = new Report($this->pdo);
        $this->listings = new Listing($this->pdo);
    }

    public function testCannotReportOwnListing(): void
    {
        $seller = $this->createUser();
        $id = $this->createListing($seller);
        $this->assertValidationError('listing', fn () => $this->reports->create($id, $seller, 'My own listing'));
    }

    public function testSameUserCannotReportTwice(): void
    {
        $id = $this->createListing();
        $reporter = $this->createUser();

        $this->reports->create($id, $reporter, 'Price looks wrong');
        $this->assertTrue($this->reports->hasReported($id, $reporter));
        $this->assertValidationError('listing', fn () => $this->reports->create($id, $reporter, 'Reporting again'));
    }

    public function testCountIncludesReportsOfEveryStatus(): void
    {
        $before = $this->reports->count();
        $id = $this->createListing();
        $this->reports->create($id, $this->createUser(), 'Price looks wrong');
        $this->reports->closePendingForListing($id, 'dismissed');
        $this->reports->create($id, $this->createUser(), 'Looks like a scam');

        $this->assertSame($before + 2, $this->reports->count());
        $this->assertSame((int) $this->pdo->query('SELECT COUNT(*) FROM reports')->fetchColumn(), $this->reports->count());
    }

    public function testReadyMadeReasonsAreValidReasons(): void
    {
        // One listing per reason: three reports would already hide a listing.
        foreach (Report::REASONS as $reason) {
            $this->assertSame($reason, Report::cleanReason($reason));
            $id = $this->createListing();
            $this->reports->create($id, $this->createUser(), $reason);
            $this->assertSame($reason, $this->reports->getForListing($id)[0]['reason']);
        }
    }

    public function testMissingListingAndShortReasonAreRejected(): void
    {
        $reporter = $this->createUser();
        $this->assertValidationError('listing', fn () => $this->reports->create(999999999, $reporter, 'Missing listing'));
        $this->assertValidationError('reason', fn () => $this->reports->create($this->createListing(), $reporter, 'no'));
    }

    public function testThirdDistinctReportHidesTheListing(): void
    {
        $id = $this->createListing();

        $this->assertFalse($this->reports->create($id, $this->createUser(), 'Looks like a scam')['hidden']);
        $this->assertFalse($this->reports->create($id, $this->createUser(), 'Looks like a scam')['hidden']);
        $this->assertSame('available', $this->listings->findById($id)['status'], 'Two reports are not enough');

        $this->assertTrue($this->reports->create($id, $this->createUser(), 'Looks like a scam')['hidden']);
        $this->assertSame('hidden', $this->listings->findById($id)['status']);

        $flagged = array_map('intval', array_column($this->reports->getFlaggedListings(), 'id'));
        $this->assertContains($id, $flagged, 'Hidden listing is in the admin review queue');

        $this->assertValidationError('listing', fn () => $this->reports->create($id, $this->createUser(), 'Fourth report'));
    }

    public function testSoldListingsCanBeReportedAndAreHiddenToo(): void
    {
        $seller = $this->createUser();
        $id = $this->createListing($seller);
        $this->listings->markSold($id, $seller);
        foreach (range(1, 3) as $i) {
            $result = $this->reports->create($id, $this->createUser(), 'Offensive content');
        }
        $this->assertTrue($result['hidden']);
    }

    public function testDismissedReportsDoNotCountTowardAutoHide(): void
    {
        $id = $this->createListing();
        $this->reports->create($id, $this->createUser(), 'Wrong category');
        $this->reports->create($id, $this->createUser(), 'Wrong category');
        $this->assertSame(2, $this->reports->closePendingForListing($id, 'dismissed'));

        $this->assertFalse($this->reports->create($id, $this->createUser(), 'Wrong category')['hidden']);
        $this->assertSame('available', $this->listings->findById($id)['status']);
    }

    public function testAdminStatusChangesAreValidated(): void
    {
        $id = $this->createListing();
        $this->reports->create($id, $this->createUser(), 'Duplicate listing');
        $reportId = (int) $this->reports->getForListing($id)[0]['id'];

        $this->reports->setStatus($reportId, 'reviewed');
        $this->assertSame('reviewed', $this->reports->getForListing($id)[0]['status']);

        $this->assertValidationError('status', fn () => $this->reports->setStatus($reportId, 'pending'));
        $this->assertValidationError('report', fn () => $this->reports->setStatus(999999999, 'dismissed'));
        $this->assertValidationError('status', fn () => $this->reports->getAll('bogus'));
    }

    /**
     * Five separate PHP processes report the same listing at the same moment.
     * Thanks to SELECT ... FOR UPDATE the reports are processed one by one:
     * exactly three are accepted, the third hides the listing, the others are
     * told the listing is already under review.
     */
    public function testSimultaneousReportsFromSeparateProcesses(): void
    {
        foreach (range(1, 3) as $round) {
            $id = $this->createListing();
            $reporters = array_map(fn () => $this->createUser('reporter'), range(1, 5));
            $startAt = sprintf('%.6F', microtime(true) + 1.0);

            $processes = [];
            foreach ($reporters as $reporterId) {
                $cmd = [PHP_BINARY, __DIR__ . '/../helpers/report_worker.php', (string) $id, (string) $reporterId, $startAt];
                $process = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
                $processes[] = [$process, $pipes];
            }

            $results = [];
            foreach ($processes as [$process, $pipes]) {
                $results[] = json_decode((string) stream_get_contents($pipes[1]), true);
                $errors = stream_get_contents($pipes[2]);
                proc_close($process);
                $this->assertSame('', $errors, 'Worker error');
            }

            $accepted = count(array_filter($results, fn ($r) => $r['ok'] ?? false));
            $hiders = count(array_filter($results, fn ($r) => $r['hidden'] ?? false));
            $stored = (int) $this->pdo->query("SELECT COUNT(*) FROM reports WHERE listing_id = $id")->fetchColumn();

            $this->assertSame(3, $accepted, "Round $round: accepted reports");
            $this->assertSame(1, $hiders, "Round $round: exactly one report hid the listing");
            $this->assertSame(3, $stored, "Round $round: stored reports");
            $this->assertSame('hidden', $this->listings->findById($id)['status'], "Round $round: status");
        }
    }
}
