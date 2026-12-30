<?php
/**
 * BORROWER HISTORY view (shown by HistoryController::index), inside layouts/staff.php.
 *
 * Sections, top to bottom:
 *   1. Heading + borrower search (side by side)
 *   2. Borrower card: name and contact details; before a borrower is chosen, the list of borrowers
 *      (most recent issue first, 10 a page; the search narrows it), or "no borrower found"
 *   3. Filter buttons with their counts (All / Active / Overdue / Returned / Renewed)
 *   4. Loan history grouped by Issue No (partials/loan_issue_table.php; click a line for the loan details)
 */
?>
<?php
/* ===== 1. Heading + borrower search ===== */

// The search box (one block, under the title). Click the box to see every borrower,
// or type to narrow the list (app.js section 15); the Search button still works as before.
$searchForm = function (string $class, string $style) use ($q): string {
    ob_start(); ?>
    <form action="<?= url('staff/history') ?>" method="GET" class="d-flex align-items-stretch gap-2 <?= $class ?>" style="<?= $style ?>">
        <div class="position-relative flex-grow-1" id="history-lookup">
            <input type="search" name="q" class="form-control" placeholder="Search by name or student/staff ID"
                   autocomplete="off" value="<?= e($q) ?>" aria-label="Search borrowers"
                   data-url="<?= url('staff/issue-loan/borrowers') ?>" data-history-url="<?= url('staff/history') ?>">
            <div class="lookup-results" hidden></div>
        </div>
        <button type="submit" class="btn btn-brand px-4 history-search-btn">Search</button>
    </form>
    <?php return ob_get_clean();
};
?>
<h1 class="page-title">Borrower Loan History</h1>
<?php /* Search sits under the title; the hint line (first visit) or the borrower card follows it */ ?>
<?= $searchForm('mt-3 mb-3', 'max-width: 640px;') ?>

<?php /* ===== 2. Borrower summary / search messages ===== */ ?>
<?php if ($borrower): ?>
    <?php
    $parts    = preg_split('/\s+/', trim($borrower['full_name']), -1, PREG_SPLIT_NO_EMPTY);
    $initials = mb_strtoupper(count($parts) >= 2 ? mb_substr($parts[0], 0, 1) . mb_substr($parts[1], 0, 1) : mb_substr($parts[0] ?? '?', 0, 2));
    ?>
    <div class="history-summary mb-3">
        <span class="select-card-badge history-badge" aria-hidden="true"><?= e($initials) ?></span>
        <div class="history-who">
            <div class="history-name"><?= e($borrower['full_name']) ?></div>
            <div class="history-contact">
                <?= e($borrower['student_staff_id']) ?> &nbsp;&bull;&nbsp; <?= e($borrower['email']) ?> &nbsp;&bull;&nbsp; <?= e($borrower['contact_number']) ?>
            </div>
        </div>
        <?php /* Close: clear the borrower and go back to the empty search page */ ?>
        <a class="history-close" href="<?= url('staff/history') ?>" title="Close" aria-label="Close">&times;</a>
    </div>

    <?php /* ===== 3. Filter buttons ===== */ ?>
    <div class="d-flex flex-wrap gap-2 mb-3">
        <?php foreach ($filters as $key => $label): ?>
            <a class="filter-pill <?= $filter === $key ? 'active' : '' ?>"
               href="<?= e(url('staff/history?' . http_build_query(['borrower' => $borrower['borrower_id'], 'q' => $q, 'filter' => $key]))) ?>"><?= e($label) ?><span class="tab-count<?= $key === 'overdue' && $counts['overdue'] > 0 ? ' count-overdue' : '' ?>"><?= (int) ($counts[$key] ?? 0) ?></span></a>
        <?php endforeach; ?>
    </div>

    <?php /* ===== 4. Loan history grouped by Issue No (the same table as the student My Loans page) ===== */
    $mode         = 'staff';
    $overdueFirst = false;
    $emptyText    = $filter === 'all' ? 'This borrower has no loan history.' : 'No loans match this filter.';
    $pagerPath    = 'staff/history';
    $pagerQuery   = ['borrower' => $borrower['borrower_id'], 'q' => $q, 'filter' => $filter];
    require APP_ROOT . '/views/partials/loan_issue_table.php';
    ?>

<?php elseif ($list): ?>
    <?php /* No borrower chosen yet: every borrower (or the ones matching the search), the most recent issue first.
            Click a row to open that borrower's loan history. */ ?>
    <p class="text-muted small mb-2"><?= $q !== '' ? 'Borrowers matching "' . e($q) . '". Select one to see their loan history.' : 'Borrowers with their latest loan, most recent first. Select one to see their loan history.' ?></p>
    <div class="table-card mb-4">
        <table class="table table-hover align-middle mb-0 history-list">
            <thead>
                <tr><th>Borrower</th><th>Latest Loan</th><th class="text-center">Loans</th><th class="text-center">Active</th><th class="text-center">Overdue</th><th></th></tr>
            </thead>
            <tbody>
            <?php foreach ($list as $m): ?>
                <?php $open = url('staff/history?borrower=' . (int) $m['borrower_id']); ?>
                <tr class="row-link" data-href="<?= e($open) ?>">
                    <td>
                        <div class="fw-semibold"><?= e($m['full_name']) ?></div>
                        <div class="cell-sub"><?= e($m['student_staff_id']) ?><?php if (!empty($m['contact_number'])): ?> &middot; <span class="cell-phone"><?= icon('phone') ?><?= e($m['contact_number']) ?></span><?php endif; ?></div>
                    </td>
                    <td>
                        <?php if ($m['last_issue']): ?>
                            <div class="fw-semibold"><?= e($m['last_batch'] ? batch_ref((int) $m['last_batch']) : ($m['last_loan_code'] ?: '')) ?></div>
                            <div class="cell-sub">Issued <?= e(fmt_date_time($m['last_issue'])) ?></div>
                        <?php else: ?>
                            <span class="cell-sub">No loans yet</span>
                        <?php endif; ?>
                    </td>
                    <td class="text-center"><?= (int) $m['total'] ?></td>
                    <td class="text-center"><?= (int) $m['active'] ?></td>
                    <td class="text-center<?= (int) $m['overdue'] > 0 ? ' text-danger fw-semibold' : '' ?>"><?= (int) $m['overdue'] ?></td>
                    <td class="text-end"><a class="view-loan-link" href="<?= e($open) ?>" title="View loan history" aria-label="View loan history of <?= e($m['full_name']) ?>"><?= icon('eye') ?></a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php
        // Page numbers (shared pager); they keep the search
        $pager      = $listPager;
        $pagerPath  = 'staff/history';
        $pagerQuery = ['q' => $q];
        require APP_ROOT . '/views/partials/pagination.php';
        ?>
    </div>

<?php elseif ($searched): ?>
    <?php /* UC12 2a: nobody matched */ ?>
    <div class="alert alert-info alert-icon py-2 small" role="alert"><span>No borrower found.</span></div>

<?php else: ?>
    <p class="text-muted">No borrowers have been registered yet.</p>
<?php endif; ?>
