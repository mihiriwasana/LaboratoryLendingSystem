<?php
/**
 * EQUIPMENT LOAN DETAILS (list) view (shown by LoanController::records), inside layouts/staff.php.
 *
 * Sections, top to bottom:
 *   1. Heading + search
 *   2. Issues table: one row per Issue Equipment action (newest first); click a row to open its Loan Details
 */
?>
<?php /* ===== 1. Heading + search ===== */ ?>
<h1 class="page-title">Equipment Loan Details</h1>
<p class="page-subtitle">Every issue of equipment, newest first. Select a row to see its details.</p>

<form action="<?= url('staff/issue-records') ?>" method="GET" class="d-flex align-items-stretch gap-2 mb-3" style="max-width: 640px;">
    <input type="search" name="q" id="records-search" class="form-control" style="height: 2.9rem;" placeholder="Search by borrower, equipment, issue no or loan no"
           autocomplete="off" value="<?= e($q) ?>" aria-label="Search equipment loans">
    <button type="submit" class="btn btn-brand px-4" style="height: 2.9rem;">Search</button>
</form>

<?php /* ===== 2. Issues table ===== */ ?>
<div class="table-card mb-4">
    <table class="table table-hover align-middle mb-0">
        <thead>
            <tr><th>Issue No</th><th>Borrower</th><th>Equipment</th><th>Issued On</th><th>Status</th></tr>
        </thead>
        <tbody>
        <?php if (!$records): ?>
            <tr><td colspan="5" class="text-center text-muted py-4">
                <?= $q !== '' ? 'No issues match your search.' : 'Nothing has been issued yet.' ?>
            </td></tr>
        <?php endif; ?>
        <?php foreach ($records as $r): ?>
            <?php $ref = $r['batch_id'] ? batch_ref((int) $r['batch_id']) : loan_ref((int) $r['first_loan_id']); ?>
            <tr class="row-link" data-href="<?= e(url('staff/loan?id=' . (int) $r['first_loan_id'])) ?>">
                <td class="fw-semibold"><?= e($ref) ?></td>
                <td>
                    <div class="fw-semibold"><?= e($r['full_name']) ?></div>
                    <div class="cell-sub"><?= e($r['student_staff_id']) ?></div>
                </td>
                <td>
                    <div class="fw-semibold"><?= (int) $r['items'] ?> item<?= (int) $r['items'] === 1 ? '' : 's' ?></div>
                    <div class="cell-sub records-names"><?= e($r['names']) ?></div>
                </td>
                <td><?= e(fmt_date_time($r['issue_date'])) ?></td>
                <td>
                    <?php /* One pill per state that applies, e.g. "2 Active" and "1 Returned" */ ?>
                    <div class="d-flex flex-wrap gap-1">
                        <?php if ((int) $r['overdue'] > 0): ?><span class="status-pill pill-overdue"><?= (int) $r['overdue'] ?> Overdue</span><?php endif; ?>
                        <?php if ((int) $r['active'] > 0): ?><span class="status-pill pill-onloan"><?= (int) $r['active'] ?> Active</span><?php endif; ?>
                        <?php if ((int) $r['returned'] > 0): ?><span class="status-pill pill-returned"><?= (int) $r['returned'] ?> Returned</span><?php endif; ?>
                    </div>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php
    // Page numbers under the table (shared pager, see views/partials/pagination.php)
    $pagerPath  = 'staff/issue-records';
    $pagerQuery = ['q' => $q];
    require APP_ROOT . '/views/partials/pagination.php';
    ?>
</div>
