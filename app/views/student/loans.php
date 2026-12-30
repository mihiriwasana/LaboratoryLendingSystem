<?php
/**
 * MY LOANS page (StudentLoanController::index), inside layouts/student.php. Read-only: staff return and renew at the lab.
 * Sections: 1. heading and overdue warning  2-3. filter tabs with their counts
 *           4. loans grouped by Issue No (partials/loan_issue_table.php)  5. details pop-up
 */

?>
<?php /* ===== 1. Heading and overdue warning ===== */ ?>
<h1 class="page-title">My Loans</h1>
<p class="page-subtitle">Equipment you borrowed from the lab. Please return each item by its due date.</p>

<?php foreach (['danger' => $error, 'success' => $success] as $type => $message): if (!$message) continue; ?>
    <div class="alert alert-<?= $type ?> alert-icon alert-dismissible fade show py-2 small" role="alert">
        <span><?= e($message) ?></span>
        <button type="button" class="btn-close small" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
<?php endforeach; ?>
<?php if ($counts['overdue'] > 0): ?>
    <div class="alert alert-danger alert-icon py-2 small" role="alert">
        <span>You have <?= (int) $counts['overdue'] ?> overdue <?= $counts['overdue'] === 1 ? 'item' : 'items' ?>. Please return <?= $counts['overdue'] === 1 ? 'it' : 'them' ?> to the lab as soon as possible.</span>
    </div>
<?php endif; ?>

<?php /* ===== 2-3. Filter tabs, each with its count (no separate summary boxes) ===== */ ?>
<div class="d-flex flex-wrap gap-2 mb-3">
    <?php foreach ($filters as $key => $label): ?>
        <a class="filter-pill <?= $filter === $key ? 'active' : '' ?>"
           href="<?= e(url('student/loans' . ($key === 'all' ? '' : '?filter=' . $key))) ?>"><?= e($label) ?><span class="tab-count<?= $key === 'overdue' && $counts['overdue'] > 0 ? ' count-overdue' : '' ?>"><?= (int) ($counts[$key] ?? 0) ?></span></a>
    <?php endforeach; ?>
</div>

<?php /* ===== 4. Loans grouped by Issue No ===== */
$mode         = 'student';
$overdueFirst = true;
$emptyText    = $filter === 'all' ? 'You have not borrowed any equipment yet.' : 'No loans match this filter.';
$pagerPath    = 'student/loans';
$pagerQuery   = ['filter' => $filter === 'all' ? '' : $filter];
require APP_ROOT . '/views/partials/loan_issue_table.php';
?>

<?php /* ===== 5. Details pop-up (filled from the clicked button by app.js; nothing can be changed here) ===== */ ?>
<div class="modal fade js-fill-modal" id="loanDetailsModal" tabindex="-1" aria-labelledby="loanDetailsLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content modal-uniform">
            <div class="modal-header">
                <h2 class="modal-title h5" id="loanDetailsLabel">Loan Details</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <?php /* Group 1: which loan */ ?>
                <h3 class="modal-section-title">Loan</h3>
                <dl class="row modal-details mb-0">
                    <dt class="col-sm-5">Issue No</dt><dd class="col-sm-7" data-fill="issue"></dd>
                    <dt class="col-sm-5">Loan No</dt><dd class="col-sm-7" data-fill="codes"></dd>
                    <dt class="col-sm-5">Equipment</dt><dd class="col-sm-7" data-fill="name"></dd>
                    <dt class="col-sm-5">Quantity</dt><dd class="col-sm-7" data-fill="qty"></dd>
                    <dt class="col-sm-5">Status</dt>
                    <dd class="col-sm-7"><span class="status-pill" data-fill="status" data-fill-class="pill"></span></dd>
                </dl>
                <?php /* Group 2: dates. Returned On and Condition only show for a returned loan; "days late" only when overdue */ ?>
                <h3 class="modal-section-title mt-3">Dates</h3>
                <dl class="row modal-details mb-0">
                    <dt class="col-sm-5">Issued On</dt><dd class="col-sm-7" data-fill="issued"></dd>
                    <dt class="col-sm-5">Due On</dt>
                    <dd class="col-sm-7"><span data-fill="due"></span> <span class="text-danger" data-fill="late" data-hide-if-empty="late"></span></dd>
                    <dt class="col-sm-5" data-hide-if-empty="returned">Returned On</dt><dd class="col-sm-7" data-fill="returned" data-hide-if-empty="returned"></dd>
                    <dt class="col-sm-5" data-hide-if-empty="condition">Condition on Return</dt><dd class="col-sm-7" data-fill="condition" data-hide-if-empty="condition"></dd>
                    <dt class="col-sm-5">Renewals</dt><dd class="col-sm-7" data-fill="renewals"></dd>
                    <dt class="col-sm-5" data-hide-if-empty="renewed">Last Renewed</dt><dd class="col-sm-7" data-fill="renewed" data-hide-if-empty="renewed"></dd>
                </dl>
                <p class="mb-0 mt-3 text-muted small">To return or renew an item, please visit the lab. Laboratory staff will update your loan.</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary px-4" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>
