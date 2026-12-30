<?php
/**
 * LOANS GROUPED BY ISSUE - used by the student My Loans page and the staff Borrower History page.
 *
 * Needs:
 *   $rows         loans from Loan::historyForBorrower() (one row per unit)
 *   $mode         'student' (View details opens the read-only pop-up #loanDetailsModal)
 *                 or 'staff' (View details opens the staff Loan Details page)
 *   $maxRenewals  Loan::MAX_RENEWALS
 *   $emptyText    message when there are no rows
 *   $overdueFirst true = issues with an overdue item come first (student page)
 *   $focusLoan    optional loan_id: its issue starts open and its line is highlighted (My Loans ?loan=ID)
 *   $page         page number asked for (10 issues a page); with $focusLoan the page holding that loan is shown
 *   $pagerPath    page path for the page links, e.g. 'student/loans'
 *   $pagerQuery   filters the page links keep, e.g. ['filter' => $filter]
 *
 * One heading row per Issue No (everything handed over in one Issue Equipment action), then its lines.
 * A line = units of the same item that match on everything (due date, return, status, renewals, condition), with a Qty.
 * Click an Issue heading to show or hide its loans (app.js). Issues with an overdue item start open; the rest start closed
 * and show a summary (active / returned, next due date) in the heading. A single issue always starts open.
 * Every line shows its own dates (due, returned, last renewed); the heading shows only the issue summary.
 */

// 1. Group the units: issue => lines
$issues = [];
foreach ($rows as $r) {
    $ik = $r['batch_id'] ? 'B' . $r['batch_id'] : 'L' . $r['loan_id'];          // old loans issued before batches: one issue each
    if (!isset($issues[$ik])) {
        $issues[$ik] = [
            'ref'     => $r['batch_id'] ? batch_ref((int) $r['batch_id']) : loan_ref((int) $r['loan_id']),
            'issued'  => $r['issue_date'],
            'units'   => 0,
            'overdue' => 0,
            'active'  => 0,
            'back'    => 0,
            'lines'   => [],
        ];
    }
    $lk = implode('|', [$r['equipment_id'], $r['due_date'], $r['return_date'], $r['status'], $r['renewal_count'], $r['last_renewed'], $r['return_condition']]);
    if (!isset($issues[$ik]['lines'][$lk])) {
        $issues[$ik]['lines'][$lk] = $r + ['qty' => 0, 'codes' => [], 'ids' => []];
    }
    $issues[$ik]['lines'][$lk]['qty']++;
    $issues[$ik]['lines'][$lk]['codes'][] = $r['loan_code'] ?: loan_ref((int) $r['loan_id']);
    $issues[$ik]['lines'][$lk]['ids'][]   = (int) $r['loan_id'];
    $issues[$ik]['units']++;
    $issues[$ik]['overdue'] += $r['status'] === 'Overdue' ? 1 : 0;
    $issues[$ik]['active']  += $r['status'] === 'Active' ? 1 : 0;
    $issues[$ik]['back']    += $r['status'] === 'Returned' ? 1 : 0;
}
foreach ($issues as &$g) {
    $g['lines'] = array_reverse($g['lines']);                                     // inside one issue: Loan-041, 042, 043 ...
}
unset($g);
if (!empty($overdueFirst)) {
    uasort($issues, fn($a, $b) => ($b['overdue'] > 0) <=> ($a['overdue'] > 0));   // stable: the rest stay newest first
}

// 2. Page through the issues (10 a page). A focused loan picks the page its issue is on.
$keys = array_keys($issues);
$page = (int) ($page ?? 1);
if (!empty($focusLoan)) {
    foreach ($keys as $i => $k) {
        foreach ($issues[$k]['lines'] as $l) {
            if (in_array((int) $focusLoan, $l['ids'], true)) { $page = intdiv($i, 10) + 1; break 2; }
        }
    }
}
$pager  = paginate(count($issues), $page, 10);
$single = count($issues) === 1;
$issues = array_slice($issues, $pager['offset'], $pager['perPage'], true);

$today  = strtotime(date('Y-m-d'));
$tableId = 'issues-' . $mode;
?>
<?php if (count($issues) > 1): ?>
    <div class="d-flex justify-content-end gap-3 mb-2 small">
        <button type="button" class="btn btn-link btn-sm p-0" data-issues-all="open" data-issues-table="<?= $tableId ?>">Expand all</button>
        <button type="button" class="btn btn-link btn-sm p-0" data-issues-all="close" data-issues-table="<?= $tableId ?>">Collapse all</button>
    </div>
<?php endif; ?>
<div class="table-card mb-4" id="<?= $tableId ?>">
    <table class="table align-middle mb-0 res-table loan-issue-table">
        <thead>
            <tr><th>Loan No</th><th class="text-center">Qty</th><th>Due On</th><th>Returned On</th><th>Status</th><th class="text-center">Renewals</th><th></th></tr>
        </thead>
        <tbody>
        <?php if (!$issues): ?>
            <tr><td colspan="7" class="text-center text-muted py-4"><?= e($emptyText) ?></td></tr>
        <?php endif; ?>
        <?php foreach ($issues as $gi => $g):
            $focusHere = !empty($focusLoan) && in_array((int) $focusLoan, array_merge(...array_map(fn($l) => $l['ids'], array_values($g['lines']))), true);
            $open  = $single || $g['overdue'] > 0 || $focusHere;
            $parts = array_filter([
                $g['active'] ? $g['active'] . ' active' : '',
                $g['back'] ? $g['back'] . ' returned' : '',
            ]);
        ?>
            <?php /* Issue heading row (click to show / hide its loans): Issue No, issued on, items, summary */ ?>
            <tr class="res-student issue-head" data-issue-toggle="<?= e($gi) ?>" tabindex="0" role="button"
                aria-expanded="<?= $open ? 'true' : 'false' ?>" title="Show or hide the loans of <?= e($g['ref']) ?>">
                <td colspan="7">
                    <svg class="issue-chevron" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 6l6 6-6 6"/></svg>
                    <span class="fw-semibold"><?= e($g['ref']) ?></span>
                    <span class="cell-sub d-inline ms-2">&middot; Issued <?= e(fmt_date_time($g['issued'])) ?></span>
                    <span class="cell-sub d-inline ms-2">&middot; <?= $g['units'] ?> <?= $g['units'] === 1 ? 'item' : 'items' ?></span>
                    <?php if ($g['overdue'] > 0): ?>
                        <span class="cell-sub d-inline ms-2 text-danger fw-semibold">&middot; <?= $g['overdue'] ?> overdue</span>
                    <?php endif; ?>
                    <?php if ($parts): ?>
                        <span class="cell-sub d-inline ms-2">&middot; <?= e(implode(', ', $parts)) ?></span>
                    <?php endif; ?>
                </td>
            </tr>
            <?php foreach ($g['lines'] as $r):
                $pill    = ['Overdue' => 'pill-overdue', 'Active' => 'pill-onloan', 'Returned' => 'pill-returned'][$r['status']] ?? 'pill-onloan';
                $due     = fmt_due($r['due_date'], $r['issue_date']);
                $daysOut = $r['status'] === 'Overdue' ? (int) (($today - strtotime($r['due_date'])) / 86400) : 0;
                $late    = $daysOut > 0 ? $daysOut . ($daysOut === 1 ? ' day' : ' days') . ' late' : '';
                $nos     = loan_nos($r['codes']);
                $detail  = url('staff/loan?id=' . min($r['ids']));
            ?>
            <tr class="res-line<?= $r['status'] === 'Overdue' ? ' table-danger' : '' ?><?= $mode === 'staff' ? ' row-link' : '' ?>"
                data-issue-line="<?= e($gi) ?>" <?= $open ? '' : 'hidden' ?>
                <?= !empty($focusLoan) && in_array((int) $focusLoan, $r['ids'], true) ? 'id="focus-loan"' : '' ?>
                <?= $mode === 'staff' ? 'data-href="' . e($detail) . '"' : '' ?>>
                <td>
                    <div class="fw-semibold"><?= e($nos) ?></div>
                    <div class="cell-sub"><?= e($r['equipment_name']) ?> (<?= e($r['equipment_code']) ?>)</div>
                </td>
                <td class="text-center"><?= (int) $r['qty'] ?></td>
                <td>
                    <?= e($due) ?>
                    <?php if ($late): ?><div class="cell-sub text-danger"><?= e($late) ?></div><?php endif; ?>
                </td>
                <td><?= $r['return_date'] ? e(fmt_date_time($r['return_date'])) : '&mdash;' ?></td>
                <td><span class="status-pill <?= $pill ?>"><?= e($r['status']) ?></span></td>
                <td class="text-center">
                    <?= (int) $r['renewal_count'] ?>
                    <?php if ($r['last_renewed']): ?><div class="cell-sub text-nowrap" title="Last renewed"><?= e(fmt_date_time($r['last_renewed'])) ?></div><?php endif; ?>
                </td>
                <td class="text-end">
                    <?php if ($mode === 'staff'): ?>
                        <a class="view-loan-link" href="<?= e($detail) ?>" title="View details" aria-label="View details of <?= e($nos) ?>"><?= icon('eye') ?></a>
                    <?php else: ?>
                        <button type="button" class="btn btn-link p-0 view-loan-link" title="View details" aria-label="View details of <?= e($nos) ?>"
                                data-bs-toggle="modal" data-bs-target="#loanDetailsModal"
                                data-issue="<?= e($g['ref']) ?>"
                                data-codes="<?= e($nos) ?>"
                                data-name="<?= e($r['equipment_name'] . ' (' . $r['equipment_code'] . ')') ?>"
                                data-qty="<?= (int) $r['qty'] ?>"
                                data-status="<?= e($r['status']) ?>"
                                data-pill="<?= e($pill) ?>"
                                data-issued="<?= e(fmt_date_time($r['issue_date'])) ?>"
                                data-due="<?= e($due) ?>"
                                data-late="<?= e($late ? '(' . $late . ')' : '') ?>"
                                data-returned="<?= e($r['return_date'] ? fmt_date_time($r['return_date']) : '') ?>"
                                data-condition="<?= e($r['return_date'] ? ($r['return_condition'] ?: '—') : '') ?>"
                                data-renewals="<?= e($r['renewal_count'] . ' of ' . $maxRenewals) ?>"
                                data-renewed="<?= e($r['last_renewed'] ? fmt_date_time($r['last_renewed']) : '') ?>"><?= icon('eye') ?></button>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endforeach; ?>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php require APP_ROOT . '/views/partials/pagination.php'; ?>
</div>
