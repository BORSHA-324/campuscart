<?php

declare(strict_types=1);

use Dompdf\Dompdf;
use Dompdf\Options;

/**
 * Builds admin exports (users, listings, reports) as CSV or PDF.
 * Never exports password hashes.
 */
class Exporter
{
    public const TYPES = ['users' => 'Users', 'listings' => 'Listings', 'reports' => 'Reports'];

    public function __construct(private PDO $pdo)
    {
    }

    /** @return array{0: string[], 1: array<int, array>} [header, rows] */
    public function data(string $type): array
    {
        return match ($type) {
            'users' => [
                ['ID', 'Name', 'Email', 'Role', 'Listings', 'Joined'],
                $this->pdo->query(
                    'SELECT u.id, u.name, u.email, u.role, COUNT(l.id) AS listings, u.created_at
                     FROM users u LEFT JOIN listings l ON l.seller_id = u.id
                     GROUP BY u.id ORDER BY u.id'
                )->fetchAll(PDO::FETCH_NUM),
            ],
            'listings' => [
                ['ID', 'Title', 'Category', 'Price', 'Condition', 'Status', 'Seller', 'Created'],
                $this->pdo->query(
                    'SELECT l.id, l.title, c.name, l.price, l.item_condition, l.status, u.name, l.created_at
                     FROM listings l JOIN categories c ON c.id = l.category_id JOIN users u ON u.id = l.seller_id
                     ORDER BY l.id'
                )->fetchAll(PDO::FETCH_NUM),
            ],
            'reports' => [
                ['ID', 'Listing ID', 'Listing', 'Reporter', 'Reason', 'Status', 'Created'],
                $this->pdo->query(
                    'SELECT r.id, l.id, l.title, u.name, r.reason, r.status, r.created_at
                     FROM reports r JOIN listings l ON l.id = r.listing_id JOIN users u ON u.id = r.reporter_id
                     ORDER BY r.id'
                )->fetchAll(PDO::FETCH_NUM),
            ],
            default => throw new ValidationException(['type' => 'Unknown export type.']),
        };
    }

    /** Writes a CSV file to the output stream (with a BOM so Excel reads UTF-8). */
    public function writeCsv(string $type, $stream): void
    {
        [$header, $rows] = $this->data($type);
        fwrite($stream, "\xEF\xBB\xBF");
        fputcsv($stream, $header, ',', '"', '');
        foreach ($rows as $row) {
            fputcsv($stream, array_map([self::class, 'csvCell'], $row), ',', '"', '');
        }
    }

    /**
     * Prevents "CSV injection": a cell starting with = + - @ could run as a
     * formula when the file is opened in Excel, so it is prefixed with '.
     */
    public static function csvCell(mixed $value): string
    {
        $value = (string) $value;
        if ($value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true) && !is_numeric($value)) {
            return "'" . $value;
        }
        return $value;
    }

    /** Returns the PDF file content for one export type. */
    public function pdf(string $type): string
    {
        [$header, $rows] = $this->data($type);
        $title = 'CampusCart ' . self::TYPES[$type] . ' report';

        $html = '<html><head><meta charset="utf-8"><style>
            body{font-family:DejaVu Sans,sans-serif;font-size:9px;color:#2b2d31}
            h1{font-size:16px;margin:0 0 4px;padding-bottom:4px;border-bottom:3px solid #ffc93c}
            p{color:#686b73;margin:0 0 12px}
            table{width:100%;border-collapse:collapse}
            th{background:#2b2d31;color:#fff;text-align:left;padding:5px}
            td{border-bottom:1px solid #e3e4e6;padding:4px 5px;vertical-align:top}
            tr:nth-child(even) td{background:#f3f3f4}
        </style></head><body>';
        $html .= '<h1>' . htmlspecialchars($title) . '</h1>';
        $html .= '<p>Generated ' . date('j M Y, H:i') . ' · ' . count($rows) . ' rows</p><table><thead><tr>';
        foreach ($header as $h) {
            $html .= '<th>' . htmlspecialchars($h) . '</th>';
        }
        $html .= '</tr></thead><tbody>';
        foreach ($rows as $row) {
            $html .= '<tr>';
            foreach ($row as $cell) {
                $html .= '<td>' . htmlspecialchars(mb_strimwidth((string) $cell, 0, 80, '…')) . '</td>';
            }
            $html .= '</tr>';
        }
        $html .= '</tbody></table></body></html>';

        $options = new Options();
        $options->set('isRemoteEnabled', false); // never fetch external files while rendering
        $options->set('defaultFont', 'DejaVu Sans');
        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4', $type === 'users' ? 'portrait' : 'landscape');
        $dompdf->render();
        return (string) $dompdf->output();
    }
}
