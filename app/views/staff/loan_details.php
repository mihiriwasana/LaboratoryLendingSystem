<?php
/**
 * LOAN DETAILS view (shown by LoanController::details), inside layouts/staff.php.
 *
 * Sections, top to bottom:
 *   1. Heading + alert messages
 *   2. Common details (borrower, issued by, issue date, number of items)
 *   3. Equipment table: one row per item with its status and the Return / Renew buttons (UC07, UC08)
 *   4. Renewal History (FR16)
 *   5. Return pop-up and Renew pop-up (one of each; app.js fills them for the chosen item)
 */
$first  = $items[0];                                   // the common details are the same for every item of the issue
$count  = count($items);
$title  = $loan['batch_id'] ? batch_ref((int) $loan['batch_id']) : loan_ref((int) $loan['loan_id']);
$open   = array_values(array_filter($items, fn($it) => $it['status'] !== 'Returned'));   // items still out (for Return All)
$renewable = array_values(array_filter($open, fn($it) => !$it['renew_block']));        // items that can be renewed now (for Renew All)
?>
<?php /* ===== 1. Heading + alert messages ===== */ ?>
<h1 class="page-title">Equipment Loan Details: <?= e($title) ?></h1>

<?php if ($error): ?>
    <div class="alert alert-danger alert-icon alert-dismissible fade show py-2 small mt-3" role="alert">
        <span><?= e($error) ?></span>
        <button type="button" class="btn-close small" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
<?php endif; ?>
<?php if ($success): ?>
    <div class="alert alert-success alert-icon alert-dismissible fade show py-2 small mt-3" data-auto-dismiss="8000" role="alert">
        <span><?= e($success) ?></span>
        <?php if (!empty($slipBatch)): /* just issued: the Success pop-up gets a Print Slip button */ ?>
            <a href="<?= url('staff/issue-slip?batch=' . (int) $slipBatch) ?>" target="_blank" rel="noopener">Print Slip</a>
        <?php endif; ?>
        <button type="button" class="btn-close small" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
<?php endif; ?>

<?php /* ===== 2. Common details ===== */ ?>
<div class="form-card mt-3 mb-4">
    <div class="row g-3">
        <div class="col-6 col-md-3"><div class="detail-label">Borrower</div>
            <div class="fw-semibold"><?= e($first['borrower_name']) ?> (<?= e($first['student_staff_id']) ?>)</div></div>
        <div class="col-6 col-md-3"><div class="detail-label">Issued By</div>
            <div class="fw-semibold"><?= e($first['issued_by_name']) ?></div></div>
        <div class="col-6 col-md-3"><div class="detail-label">Issue Date</div>
            <div class="fw-semibold"><?= e(fmt_date_time($first['issue_date'])) ?></div></div>
        <div class="col-6 col-md-3"><div class="detail-label">No of Equipment</div>
            <?php /* One loan row per unit, so count the different items too: "3 units (2 items)", or just "1 unit" */
                  $kinds = count(array_unique(array_column($items, 'equipment_id'))); ?>
            <div class="fw-semibold"><?= $count ?> <?= $count === 1 ? 'unit' : 'units' ?><?= $count > 1 ? ' (' . $kinds . ($kinds === 1 ? ' item' : ' items') . ')' : '' ?></div></div>
    </div>
</div>

<?php /* ===== 3. Equipment table: Return / Renew for each item ===== */ ?>
<div class="d-flex align-items-center justify-content-between gap-2 mb-2">
    <h2 class="section-title mb-0">Equipment Details</h2>
    <?php /* Return All: shown when two or more items are still out; opens the same Return pop-up for all of them */ ?>
    <?php if (count($open) >= 2): ?>
    <?php /* Return All and Renew All: same order, size and right edge as the Return / Renew buttons on the rows below */ ?>
    <div class="d-flex align-items-center gap-2 pe-3">
        <button type="button" class="btn btn-sm btn-brand loan-action-btn" data-bs-toggle="modal" data-bs-target="#returnModal"
                data-return-all="1" data-loan-id="<?= (int) $loan['loan_id'] ?>"
                data-label="<?= e('Return all ' . count($open) . ' items that are still on loan?') ?>"
                data-issue-date="<?= e(substr($first['issue_date'], 0, 10)) ?>"
                data-condition="Good">Return All (<?= count($open) ?>)</button>
        <?php /* Renew All: on when two or more items can be renewed; otherwise off, and the hover text says why */ ?>
        <?php if (count($renewable) >= 2): ?>
            <button type="button" class="btn btn-sm btn-brand loan-action-btn" data-bs-toggle="modal" data-bs-target="#renewAllModal">Renew All (<?= count($renewable) ?>)</button>
        <?php else: ?>
            <span class="d-inline-flex" tabindex="0"
                  title="<?= e(count($renewable) === 1 ? 'Only one item can be renewed now. Use the Renew button on its row.' : 'None of these items can be renewed now (overdue or renewal limit reached).') ?>">
                <button type="button" class="btn btn-sm btn-outline-secondary loan-action-btn" disabled>Renew All</button>
            </span>
        <?php endif; ?>
    </div>
    <?php endif; ?>
</div>
<div class="table-card mb-4">
    <table class="table align-middle mb-0 loan-items-table">
        <thead>
            <tr><th>Loan</th><th>Equipment</th><th>Due Date</th><th>Renewals</th><th>Returned On</th><th>Status</th><th></th></tr>
        </thead>
        <tbody>
        <?php foreach ($items as $it): ?>
            <?php
            $isReturned = $it['status'] === 'Returned';
            if ($it['status'] === 'Overdue') {
                $pillClass = 'pill-overdue';
                $pillText  = 'Overdue · ' . (int) $it['days_overdue'] . ' day' . ((int) $it['days_overdue'] === 1 ? '' : 's');
            } elseif ($isReturned) {
                $pillClass = 'pill-returned';
                $pillText  = 'Returned';
            } else {
                $pillClass = 'pill-onloan';
                $pillText  = 'Active';
            }
            $label = $it['equipment_name'] . ' (' . $it['equipment_code'] . ')';
            ?>
            <tr>
                <td class="fw-semibold"><?= e(loan_ref((int) $it['loan_id'])) ?></td>
                <td>
                    <div class="fw-semibold"><?= e($it['equipment_name']) ?></div>
                    <div class="cell-sub"><?= e($it['equipment_code']) ?></div>
                </td>
                <td><?= e(fmt_due($it['due_date'], $it['issue_date'])) ?></td>
                <td><?= (int) $it['renewal_count'] ?> of <?= (int) $maxRenewals ?></td>
                <td>
                    <?php if ($isReturned): ?>
                        <div><?= e(fmt_date_time($it['return_date'])) ?></div>
                        <div class="cell-sub"><?= e($it['return_condition']) ?> &middot; received by <?= e($it['returned_by_name'] ?? 'Not recorded') ?></div>
                    <?php else: ?>&mdash;<?php endif; ?>
                </td>
                <td><span class="status-pill <?= $pillClass ?>"><?= e($pillText) ?></span></td>
                <td class="text-end">
                    <?php if (!$isReturned): ?>
                        <div class="d-flex gap-2 justify-content-end">
                            <?php /* Return opens the common Return pop-up for this item */ ?>
                            <button type="button" class="btn btn-sm btn-brand loan-action-btn" data-bs-toggle="modal" data-bs-target="#returnModal"
                                    data-loan-id="<?= (int) $it['loan_id'] ?>"
                                    data-label="<?= e($label) ?>"
                                    data-issue-date="<?= e(substr($it['issue_date'], 0, 10)) ?>"
                                    data-condition="<?= e($it['equipment_condition']) ?>">Return</button>
                            <?php /* Renew opens the common Renew pop-up; when it is not allowed the button is off and the hover text says why (FR15) */ ?>
                            <?php if ($it['renew_block']): ?>
                                <button type="button" class="btn btn-sm btn-outline-secondary loan-action-btn" disabled title="<?= e($it['renew_block']) ?>">Renew</button>
                            <?php else: ?>
                                <button type="button" class="btn btn-sm btn-brand loan-action-btn" data-bs-toggle="modal" data-bs-target="#renewModal"
                                        data-loan-id="<?= (int) $it['loan_id'] ?>"
                                        data-label="<?= e($label) ?>"
                                        data-next-due="<?= e(fmt_due($it['next_due'], $it['issue_date'])) ?>"
                                        data-days="<?= (int) $it['default_loan_days'] ?>">Renew</button>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>

<?php /* ===== 4. Renewal History (all items of the issue) ===== */ ?>
<h2 class="section-title">Renewal History</h2>
<div class="table-card mb-4">
    <table class="table align-middle mb-0">
        <thead>
            <tr><th>Loan</th><th>Equipment</th><th>Previous Due Date</th><th>New Due Date</th><th>Days Added</th><th>Renewed On</th><th>Renewed By</th></tr>
        </thead>
        <tbody>
        <?php if (!$renewals): ?>
            <tr><td colspan="7" class="text-center text-muted py-4"><?= $count === 1 ? 'This equipment has not been renewed.' : 'No equipment has been renewed.' ?></td></tr>
        <?php endif; ?>
        <?php foreach ($renewals as $r): ?>
            <?php $added = (int) (new DateTime($r['previous_due_date']))->diff(new DateTime($r['revised_due_date']))->days; ?>
            <tr>
                <td class="fw-semibold"><?= e(loan_ref((int) $r['loan_id'])) ?></td>
                <td><?= e($r['equipment_name']) ?> <span class="cell-sub">(<?= e($r['equipment_code']) ?>)</span></td>
                <td><?= e(fmt_due($r['previous_due_date'], $r['issue_date'])) ?></td>
                <td><?= e(fmt_due($r['revised_due_date'], $r['issue_date'])) ?></td>
                <td>+<?= $added ?> day<?= $added === 1 ? '' : 's' ?></td>
                <td><?= e(fmt_date_time($r['renewal_date'])) ?></td>
                <td><?= e($r['renewed_by_name']) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>

<?php /* ===== 5a. Return pop-up (one for every item; app.js fills in the item, the date limits and the loan number) ===== */ ?>
<div class="modal fade" id="returnModal" tabindex="-1" aria-labelledby="returnModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content modal-uniform" action="<?= url('staff/loan/return') ?>" method="POST" novalidate data-today="<?= e($today) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="loan_id" id="return-loan-id">
            <input type="hidden" name="return_all" id="return-all" value="0">
            <div class="modal-header">
                <h2 class="modal-title h5" id="returnModalLabel">Return Equipment</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="modal-lead mb-3" id="return-label"></p>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label for="return_date" class="form-label required">Return Date</label>
                        <input type="date" class="form-control" id="return_date" name="return_date" required max="<?= e($today) ?>" value="<?= e($today) ?>">
                        <div class="invalid-feedback field-error" id="return-date-feedback">Please choose the return date.</div>
                    </div>
                    <div class="col-md-6">
                        <label for="condition_status" class="form-label required">Returned Condition</label>
                        <select class="form-select" id="condition_status" name="condition_status" required>
                            <?php foreach ($conditions as $c): ?>
                                <option value="<?= e($c) ?>"><?= e($c) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <div class="invalid-feedback field-error">Please select the returned condition.</div>
                    </div>
                </div>
                <?php /* Shown only for Return All */ ?>
                <div class="form-text mt-2" id="return-all-note" hidden>Every item gets this condition. If an item came back damaged, close this and return that item on its own first.</div>
            </div>
            <div class="modal-footer">
                <button type="submit" class="btn btn-brand px-4" id="return-submit">Return Equipment</button>
                <button type="button" class="btn btn-outline-secondary px-4" data-bs-dismiss="modal">Cancel</button>
            </div>
        </form>
    </div>
</div>

<?php /* ===== 5b. Renew pop-up (same format as the other confirm pop-ups; one for every item, app.js sets the loan number) ===== */ ?>
<div class="modal fade" id="renewModal" tabindex="-1" aria-labelledby="renewModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content modal-uniform" action="<?= url('staff/loan/renew') ?>" method="POST">
            <?= csrf_field() ?>
            <input type="hidden" name="loan_id" id="renew-loan-id">
            <div class="modal-header">
                <h2 class="modal-title h5" id="renewModalLabel">Confirm Renewal</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="modal-lead mb-2">Are you sure you want to renew this equipment?</p>
                <p class="mb-0 text-muted">New due date: <strong class="text-body" id="renew-due"></strong></p>
            </div>
            <div class="modal-footer">
                <button type="submit" class="btn btn-brand px-4" id="renew-submit">Confirm</button>
                <button type="button" class="btn btn-outline-secondary px-4" data-bs-dismiss="modal">Cancel</button>
            </div>
        </form>
    </div>
</div>

<?php /* ===== 5c. Renew All pop-up: a small table of what will be renewed - units of the same item with the same dates are
        one line ("Biker 500 ml x 2") - with the current and the new due date (each item keeps its own loan period),
        then the items that will be skipped and why. Only built when Renew All is on. ===== */ ?>
<?php if (count($open) >= 2 && count($renewable) >= 2): ?>
<?php
$groupLines = function (array $list): array {
    // One line per item + due date (+ new due date), with how many units and their loan numbers
    $lines = [];
    foreach ($list as $it) {
        $key = $it['equipment_id'] . '|' . $it['due_date'] . '|' . ($it['renew_block'] ?: $it['next_due']);
        $lines[$key] ??= $it + ['qty' => 0, 'refs' => []];
        $lines[$key]['qty']++;
        $lines[$key]['refs'][] = loan_ref((int) $it['loan_id']);
    }
    return array_values($lines);
};
$dueCell = function (string $due, string $issued): string {
    // "3 Jan 2027" in bold with the time underneath in small grey text
    $text = fmt_due($due, $issued);
    $cut  = strrpos($text, ', ');
    return $cut === false ? '<strong>' . e($text) . '</strong>'
        : '<strong>' . e(substr($text, 0, $cut)) . '</strong><div class="cell-sub">' . e(substr($text, $cut + 2)) . '</div>';
};
$renewLines = $groupLines($renewable);
$skipLines  = $groupLines(array_values(array_filter($open, fn($it) => $it['renew_block'])));
$kindsNow   = count(array_unique(array_column($renewable, 'equipment_id')));
?>
<div class="modal fade" id="renewAllModal" tabindex="-1" aria-labelledby="renewAllModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <form class="modal-content modal-uniform js-once" action="<?= url('staff/loan/renew-all') ?>" method="POST">
            <?= csrf_field() ?>
            <input type="hidden" name="loan_id" value="<?= (int) $loan['loan_id'] ?>">
            <div class="modal-header">
                <h2 class="modal-title h5" id="renewAllModalLabel">Renew All Equipment</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="modal-lead mb-3">Renew these <?= count($renewable) ?> units (<?= $kindsNow ?> <?= $kindsNow === 1 ? 'item' : 'items' ?>)? Each item gets its own loan period added to its due date.</p>
                <div class="table-card renew-all-table">
                    <table class="table align-middle mb-0">
                        <thead>
                            <tr><th>Equipment</th><th class="text-center">Qty</th><th>Due Date</th><th>New Due Date</th></tr>
                        </thead>
                        <tbody>
                        <?php foreach ($renewLines as $ln): ?>
                            <tr>
                                <td><div class="fw-semibold"><?= e($ln['equipment_name']) ?></div>
                                    <div class="cell-sub"><?= e(implode(', ', $ln['refs'])) ?></div></td>
                                <td class="text-center fw-semibold"><?= (int) $ln['qty'] ?></td>
                                <td class="text-muted"><?= $dueCell($ln['due_date'], $ln['issue_date']) ?></td>
                                <td class="renew-all-new"><?= $dueCell($ln['next_due'], $ln['issue_date']) ?>
                                    <div class="cell-sub">+<?= (int) $ln['default_loan_days'] ?> day<?= (int) $ln['default_loan_days'] === 1 ? '' : 's' ?></div></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <?php if ($skipLines): ?>
                    <div class="alert alert-warning alert-icon py-2 small mt-3 mb-0" role="alert">
                        <span><strong>Not renewed:</strong>
                            <?php foreach ($skipLines as $i => $ln): ?>
                                <?= $i ? ' &middot; ' : '' ?><?= e($ln['equipment_name']) ?><?= $ln['qty'] > 1 ? ' &times; ' . (int) $ln['qty'] : '' ?>
                                (<?= e(implode(', ', $ln['refs'])) ?>) &ndash; <?= e(rtrim($ln['renew_block'], '.')) ?>
                            <?php endforeach; ?>
                        </span>
                    </div>
                <?php endif; ?>
            </div>
            <div class="modal-footer">
                <button type="submit" class="btn btn-brand px-4">Renew All (<?= count($renewable) ?>)</button>
                <button type="button" class="btn btn-outline-secondary px-4" data-bs-dismiss="modal">Cancel</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>
