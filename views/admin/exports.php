<?php

/* Admin exports. Variables: $counts (rows per export type), $icons */

?>
<h1 class="h3 mb-1">Exports</h1>
<p class="text-muted">Download current data as CSV (for Excel) or PDF. Password hashes are never exported.</p>

<div class="row g-3">
    <?php foreach (Exporter::TYPES as $type => $label) : ?>
        <div class="col-md-4">
            <div class="surface p-4 h-100">
                <span class="kpi-icon kpi-icon-dark mb-3"><i class="bi bi-<?= $icons[$type] ?>" aria-hidden="true"></i></span>
                <h2 class="h5"><?= e($label) ?></h2>
                <p class="text-muted small"><?= number_format($counts[$type]) ?> row<?= $counts[$type] === 1 ? '' : 's' ?></p>
                <div class="d-flex gap-2">
                    <a class="btn btn-primary btn-sm" href="<?= e(url('admin/export.php', ['type' => $type, 'format' => 'csv'])) ?>" data-testid="export-<?= $type ?>-csv"><i class="bi bi-filetype-csv me-1" aria-hidden="true"></i>CSV</a>
                    <a class="btn btn-light btn-sm" href="<?= e(url('admin/export.php', ['type' => $type, 'format' => 'pdf'])) ?>" data-testid="export-<?= $type ?>-pdf"><i class="bi bi-filetype-pdf me-1" aria-hidden="true"></i>PDF</a>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
</div>
