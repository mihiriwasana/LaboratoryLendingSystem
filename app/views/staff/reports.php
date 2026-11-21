<?php
/**
 * REPORTS view (shown by ReportController::index), inside layouts/staff.php.
 *
 * Sections, top to bottom:
 *   1. Heading
 *   2. Filters: report type + optional date range + Generate
 *   3. Report table (columns depend on the report type) + page numbers
 */
$err = $errors;
?>
<?php /* ===== 1. Heading ===== */ ?>
<h1 class="page-title">Loan Reports</h1>
<p class="page-subtitle">Generate equipment loan reports</p>

<?php /* ===== 2. Filters (the form uses GET, so a report can be bookmarked) ===== */ ?>
<div class="form-card mt-3 mb-2">
    <form action="<?= url('staff/reports') ?>" method="GET" class="row g-3 align-items-start">
        <div class="col-md-4">
            <label for="type" class="form-label required">Report Type</label>
            <select class="form-select <?= isset($err['type']) ? 'is-invalid' : '' ?>" id="type" name="type" required>
                <?php foreach ($types as $key => $label): ?>
                    <option value="<?= e($key) ?>" <?= $type === $key ? 'selected' : '' ?>><?= e($label) ?></option>
                <?php endforeach; ?>
            </select>
            <div class="invalid-feedback field-error"><?= e($err['type'] ?? 'Please select a report type.') ?></div>
        </div>
        <div class="col-md-3">
            <label for="from" class="form-label">From</label>
            <input type="date" class="form-control <?= isset($err['from']) ? 'is-invalid' : '' ?>" id="from" name="from" value="<?= e($from) ?>">
            <div class="invalid-feedback field-error"><?= e($err['from'] ?? '') ?></div>
        </div>
        <div class="col-md-3">
            <label for="to" class="form-label">To</label>
            <input type="date" class="form-control <?= isset($err['to']) ? 'is-invalid' : '' ?>" id="to" name="to" value="<?= e($to) ?>">
            <div class="invalid-feedback field-error"><?= e($err['to'] ?? '') ?></div>
        </div>
        <div class="col-md-2">
            <label class="form-label d-none d-md-block">&nbsp;</label>
            <button type="submit" class="btn btn-brand w-100">Generate</button>
        </div>
    </form>
</div>

<?php /* ===== 3. Report table ===== */ ?>
<?php if ($ran): ?>
    <?php if ($type === 'renewals'): ?>
        <?php $headings = ['Borrower', 'Equipment', 'Previous Due Date', 'Revised Due Date', 'Renewal Date', 'Renewed By']; ?>
    <?php elseif ($type === 'all'): ?>
        <?php $headings = ['Borrower', 'Equipment', 'Issue Date', 'Due Date', 'Return Date', 'Renewals', 'Status']; ?>
    <?php elseif ($type === 'returned'): ?>
        <?php $headings = ['Borrower', 'Equipment', 'Issue Date', 'Due Date', 'Return Date', 'Status']; ?>
    <?php else: ?>
        <?php $headings = ['Borrower', 'Equipment', 'Issue Date', 'Due Date', 'Status']; ?>
    <?php endif; ?>

    <div class="table-card mb-4">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr><?php foreach ($headings as $h): ?><th><?= e($h) ?></th><?php endforeach; ?></tr>
            </thead>
            <tbody>
            <?php if (!$rows): ?>
                <?php /* UC13 5a: nothing matched the filters */ ?>
                <tr><td colspan="<?= count($headings) ?>" class="text-center text-muted py-4">No records match the selected filters.</td></tr>
            <?php endif; ?>
            <?php foreach ($rows as $r): ?>
                <tr class="row-link" data-href="<?= e(url('staff/loan?id=' . (int) $r['loan_id'])) ?>">
                    <td><?= e($r['full_name']) ?> (<?= e($r['student_staff_id']) ?>)</td>
                    <td><?= e($r['equipment_name']) ?> (<?= e($r['equipment_code']) ?>)</td>
                    <?php if ($type === 'renewals'): ?>
                        <td><?= e(fmt_due($r['previous_due_date'], $r['issue_date'])) ?></td>
                        <td><?= e(fmt_due($r['revised_due_date'], $r['issue_date'])) ?></td>
                        <td><?= e(fmt_date_time($r['renewal_date'])) ?></td>
                        <td><?= e($r['renewed_by_name']) ?></td>
                    <?php else: ?>
                        <?php $pill = ['Overdue' => 'pill-overdue', 'Active' => 'pill-onloan', 'Returned' => 'pill-returned'][$r['status']] ?? 'pill-onloan'; ?>
                        <td><?= e(fmt_date_time($r['issue_date'])) ?></td>
                        <td><?= e(fmt_due($r['due_date'], $r['issue_date'])) ?></td>
                        <?php if ($type === 'returned' || $type === 'all'): ?><td><?= $r['return_date'] ? e(fmt_date_time($r['return_date'])) : '&mdash;' ?></td><?php endif; ?>
                        <?php if ($type === 'all'): ?><td><?= (int) $r['renewal_count'] ?></td><?php endif; ?>
                        <td><span class="status-pill <?= $pill ?>"><?= e($r['status']) ?></span></td>
                    <?php endif; ?>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php
        // Page numbers under the table (shared pager, see views/partials/pagination.php)
        $pagerPath  = 'staff/reports';
        $pagerQuery = ['type' => $type, 'from' => $from, 'to' => $to];
        require APP_ROOT . '/views/partials/pagination.php';
        ?>
    </div>
<?php elseif (!$errors): ?>
    <p class="text-muted">Choose a report type and click Generate.</p>
<?php endif; ?>
