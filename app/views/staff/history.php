<?php
/**
 * BORROWER HISTORY view (shown by HistoryController::index), inside layouts/staff.php.
 *
 * Sections, top to bottom:
 *   1. Heading + borrower search (side by side)
 *   2. Borrower summary card with Current / Overdue / Returned counts (or "no borrower found" / pick one of several matches)
 *   3. Filter buttons (All / Current / Overdue / Returned / Renewed)
 *   4. Loan history table: matching units grouped into one row with a Qty (click a row for the loan details)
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
        <?php /* How many loans this borrower has in each state */ ?>
        <div class="history-tiles">
            <div class="history-tile"><strong><?= (int) $counts['current'] ?></strong><span>Active</span></div>
            <div class="history-tile<?= $counts['overdue'] > 0 ? ' is-alert' : '' ?>"><strong><?= (int) $counts['overdue'] ?></strong><span>Overdue</span></div>
            <div class="history-tile"><strong><?= (int) $counts['returned'] ?></strong><span>Returned</span></div>
        </div>
        <?php /* Close: clear the borrower and go back to the empty search page */ ?>
        <a class="history-close" href="<?= url('staff/history') ?>" title="Close" aria-label="Close">&times;</a>
    </div>

    <?php /* ===== 3. Filter buttons ===== */ ?>
    <div class="d-flex flex-wrap gap-2 mb-3">
        <?php foreach ($filters as $key => $label): ?>
            <a class="filter-pill <?= $filter === $key ? 'active' : '' ?>"
               href="<?= e(url('staff/history?' . http_build_query(['borrower' => $borrower['borrower_id'], 'q' => $q, 'filter' => $key]))) ?>"><?= e($label) ?></a>
        <?php endforeach; ?>
    </div>

    <?php /* ===== 4. Loan history table (date and time on one line) =====
       Each unit is its own loan, so units that match on everything (same issue, item, due date, return date,
       status and renewals) are shown as one row with a Qty. If one unit is later returned or renewed on its own,
       it gets its own row again. */
    $lines = [];
    foreach ($rows as $r) {
        $key = implode('|', [$r['batch_id'] ?: 'L' . $r['loan_id'], $r['equipment_id'], $r['due_date'], $r['return_date'], $r['status'], $r['renewal_count']]);
        if (!isset($lines[$key])) {
            $lines[$key] = $r + ['qty' => 0];
        }
        $lines[$key]['qty']++;
    }
    ?>
    <div class="table-card mb-4">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr><th>Equipment</th><th class="text-center">Qty</th><th>Issued On</th><th>Due On</th><th>Returned On</th><th>Status</th><th>Renewals</th><th></th></tr>
            </thead>
            <tbody>
            <?php if (!$lines): ?>
                <tr><td colspan="8" class="text-center text-muted py-4">
                    <?= $filter === 'all' ? 'This borrower has no loan history.' : 'No loans match this filter.' ?>
                </td></tr>
            <?php endif; ?>
            <?php foreach ($lines as $r): ?>
                <?php
                $pill = ['Overdue' => 'pill-overdue', 'Active' => 'pill-onloan', 'Returned' => 'pill-returned'][$r['status']] ?? 'pill-onloan';
                ?>
                <tr class="row-link" data-href="<?= e(url('staff/loan?id=' . (int) $r['loan_id'])) ?>">
                    <td>
                        <div class="fw-semibold"><?= e($r['equipment_name']) ?></div>
                        <div class="cell-sub"><?= e($r['equipment_code']) ?></div>
                    </td>
                    <td class="text-center"><?= (int) $r['qty'] ?></td>
                    <td><?= e(fmt_date_time($r['issue_date'])) ?></td>
                    <td><?= e(fmt_due($r['due_date'], $r['issue_date'])) ?></td>
                    <td><?= $r['return_date'] ? e(fmt_date_time($r['return_date'])) : '&mdash;' ?></td>
                    <td><span class="status-pill <?= $pill ?>"><?= e($r['status']) ?></span></td>
                    <td><?= (int) $r['renewal_count'] ?></td>
                    <td><a class="btn btn-sm btn-soft" href="<?= url('staff/loan?id=' . (int) $r['loan_id']) ?>">View details</a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>

<?php elseif ($matches): ?>
    <?php /* Several borrowers match the search: let the staff member pick one */ ?>
    <p class="text-muted small mb-2">Several borrowers match your search. Select one:</p>
    <div class="table-card mb-4">
        <table class="table table-hover align-middle mb-0">
            <tbody>
            <?php foreach ($matches as $m): ?>
                <tr>
                    <td><?= e($m['full_name']) ?> (<?= e($m['student_staff_id']) ?>)</td>
                    <td class="text-end"><a class="btn btn-link p-0" href="<?= url('staff/history?borrower=' . (int) $m['borrower_id']) ?>" title="View history" aria-label="View history"><?= icon('history') ?></a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>

<?php elseif ($searched): ?>
    <?php /* UC12 2a: nobody matched */ ?>
    <div class="alert alert-info alert-icon py-2 small" role="alert"><span>No borrower found.</span></div>

<?php elseif (!$searched): ?>
    <p class="text-muted">Search for a borrower to see their loan history.</p>
<?php endif; ?>
