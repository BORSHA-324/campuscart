<?php

declare(strict_types=1);

/** admin/exports.php (index: the export page) and admin/export.php (download: CSV or PDF file). */
final class AdminExportController extends Controller
{
    private const ICONS = ['users' => 'people', 'listings' => 'grid', 'reports' => 'flag'];

    public function index(): void
    {
        $this->requireAdmin();
        $pdo = Database::connection();

        $this->adminPage('admin/exports', [
            'counts' => [
                'users'    => (new User($pdo))->count(),
                'listings' => (new Listing($pdo))->countByStatus()['total'],
                'reports'  => (new Report($pdo))->count(),
            ],
            'icons'  => self::ICONS,
        ], ['pageTitle' => 'Exports', 'adminPage' => 'exports']);
    }

    /** admin/export.php?type=users|listings|reports&format=csv|pdf. Password hashes are never exported. */
    public function download(): void
    {
        $this->requireAdmin();

        $type = (string) ($_GET['type'] ?? '');
        $format = (string) ($_GET['format'] ?? 'csv');
        if (!isset(Exporter::TYPES[$type]) || !in_array($format, ['csv', 'pdf'], true)) {
            $this->notFound();
        }

        $exporter = new Exporter(Database::connection());
        $filename = 'campuscart-' . $type . '-' . date('Y-m-d') . '.' . $format;
        header('Cache-Control: no-store');
        header('Content-Disposition: attachment; filename="' . $filename . '"');

        if ($format === 'csv') {
            header('Content-Type: text/csv; charset=utf-8');
            $out = fopen('php://output', 'w');
            $exporter->writeCsv($type, $out);
            fclose($out);
            exit;
        }

        $pdf = $exporter->pdf($type);
        header('Content-Type: application/pdf');
        header('Content-Length: ' . strlen($pdf));
        echo $pdf;
    }
}
