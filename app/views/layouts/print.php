<?php
/**
 * LAYOUT: print - a plain page with no menu, used for slips that are printed or saved as PDF.
 * The toolbar (Back on the left, Print on the right) sits in the same column as the slip and is hidden when printing.
 * Used by LoanController::slip (Issue Slip).
 */
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($title ?? '') ?> | Laboratory Lending System</title>
    <link href="<?= asset('vendor/bootstrap/bootstrap.min.css') ?>" rel="stylesheet">
    <link href="<?= asset('css/style.css') ?>" rel="stylesheet">
    <style>
        body { background: #f3f3f1; }
        .print-wrap { max-width: 720px; margin: 1.5rem auto; padding: 0 1rem; }
        .print-sheet { background: #fff; padding: 2rem 2.25rem; border: 1px solid #dee2e6; border-radius: .5rem; }
        @media print {
            body { background: #fff; }
            .print-toolbar { display: none !important; }
            .print-wrap { margin: 0; padding: 0; max-width: none; }
            .print-sheet { border: 0; padding: 0; }
        }
    </style>
</head>
<body>
    <div class="print-wrap">
        <div class="print-toolbar d-flex justify-content-between align-items-center mb-3">
            <a href="<?= url('staff/issue-loan') ?>" class="btn btn-outline-secondary px-4">&larr; Back</a>
            <button type="button" class="btn btn-brand px-4" onclick="window.print()">Print</button>
        </div>
        <div class="print-sheet">
            <?= $content ?>
        </div>
    </div>
</body>
</html>
