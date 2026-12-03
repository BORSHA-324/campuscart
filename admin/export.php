<?php

/*
 * Downloads an export: admin/export.php?type=users|listings|reports&format=csv|pdf
 */

declare(strict_types=1);

require __DIR__ . '/../includes/app.php';

Auth::requireAdmin();

$type = (string) ($_GET['type'] ?? '');
$format = (string) ($_GET['format'] ?? 'csv');
if (!isset(Exporter::TYPES[$type]) || !in_array($format, ['csv', 'pdf'], true)) {
    not_found();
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
