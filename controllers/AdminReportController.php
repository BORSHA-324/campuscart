<?php

declare(strict_types=1);

/**
 * admin/reports.php: flagged listings (restore, keep hidden or delete) and every
 * report with its status. The decisions are made by Moderation.
 */
final class AdminReportController extends Controller
{
    public function index(): void
    {
        $this->requireAdmin();
        $pdo = Database::connection();
        $reports = new Report($pdo);

        $filter = in_array($_GET['status'] ?? '', Report::STATUSES, true) ? $_GET['status'] : 'pending';

        if ($this->isPost()) {
            $this->requireCsrf();
            $this->handleAction($pdo);
            $this->redirect('admin/reports.php', ['status' => $filter === 'pending' ? null : $filter]);
        }

        $flagged = $reports->getFlaggedListings();
        $reportsByListing = [];
        foreach ($flagged as $item) {
            $reportsByListing[(int) $item['id']] = $reports->getForListing((int) $item['id']);
        }

        $this->adminPage('admin/reports', [
            'flagged'          => $flagged,
            'reportsByListing' => $reportsByListing,
            'list'             => $reports->getAll($filter),
            'filter'           => $filter,
            'aiEnabled'        => AIService::fromEnv()->isConfigured(),
        ], ['pageTitle' => 'Reports', 'adminPage' => 'reports']);
    }

    private function handleAction(PDO $pdo): void
    {
        $moderation = new Moderation($pdo, ImageUploader::default());
        try {
            if (isset($_POST['decision'])) {
                $message = $moderation->resolveListing($this->intParam($_POST, 'listing_id') ?? 0, (string) $_POST['decision']);
                Flash::set('success', $message);
            } else {
                $moderation->setReportStatus($this->intParam($_POST, 'report_id') ?? 0, (string) ($_POST['status'] ?? ''));
                Flash::set('success', 'Report updated.');
            }
        } catch (ValidationException $e) {
            Flash::set('error', $e->getMessage());
        }
    }
}
