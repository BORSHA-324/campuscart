<?php

declare(strict_types=1);

/** admin/listings.php: all listings with status filter, search and paging; hide, restore or delete. */
final class AdminListingController extends Controller
{
    public function index(): void
    {
        $this->requireAdmin();
        $pdo = Database::connection();

        $status = in_array($_GET['status'] ?? '', Listing::STATUSES, true) ? $_GET['status'] : null;
        $q = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 100);
        $page = $this->intParam($_GET, 'page') ?? 1;

        if ($this->isPost()) {
            $this->requireCsrf();
            $this->handleAction($pdo);
            $this->redirect('admin/listings.php', ['status' => $status, 'q' => $q, 'page' => $page > 1 ? $page : null]);
        }

        $this->adminPage('admin/listings', [
            'result'    => (new Listing($pdo))->getForAdmin($status, $q, $page),
            'status'    => $status,
            'q'         => $q,
            'aiEnabled' => AIService::fromEnv()->isConfigured(),
        ], ['pageTitle' => 'Listings', 'adminPage' => 'listings']);
    }

    private function handleAction(PDO $pdo): void
    {
        $moderation = new Moderation($pdo, ImageUploader::default());
        $listingId = $this->intParam($_POST, 'listing_id') ?? 0;
        try {
            $action = (string) ($_POST['action'] ?? '');
            if ($action === 'delete') {
                $moderation->deleteListing($listingId);
                Flash::set('success', 'Listing deleted.');
            } else {
                $moderation->setListingStatus($listingId, $action);
                Flash::set('success', 'Listing status changed to ' . $action . '.');
            }
        } catch (ValidationException $e) {
            Flash::set('error', $e->getMessage());
        }
    }
}
