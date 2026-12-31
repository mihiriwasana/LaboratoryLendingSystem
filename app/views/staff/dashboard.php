<?php
/**
 * STAFF DASHBOARD view (shown by StaffDashboardController::dashboard), inside layouts/staff.php.
 *
 * Sections, top to bottom:
 *   1. Heading
 *   2. Summary tiles, Quick Actions, Equipment Status doughnut and Last 7 Days bar chart
 *   3. Loans to Follow Up: Overdue and Due Soon (today / tomorrow) tabs, one row per borrower; Send Reminder = one email
 *   4. Send Reminder pop-up (modal)
 */
// Name of the "due soon" tile and tab: loans due today or tomorrow, the ones the 8 AM reminder email is about
$soonLabel = 'Due Soon';
?>
<?php /* ===== 1. Heading (Issue Equipment is in Quick Actions) ===== */ ?>
<div class="d-flex justify-content-between align-items-start flex-wrap gap-2">
    <div>
        <h1 class="page-title">Dashboard</h1>
        <p class="page-subtitle">Welcome back, <?= e($user['name']) ?>. Today is <?= e(date('l, j F Y')) ?>.</p>
    </div>
</div>

<?php /* Result of Send Reminder: green when the email was sent, red when it failed (UC10, NFR08) */ ?>
<?php if ($error): ?>
    <div class="alert alert-danger alert-icon alert-dismissible fade show py-2 small mt-3" role="alert">
        <span><?= e($error) ?></span>
        <button type="button" class="btn-close small" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
<?php endif; ?>
<?php if ($success): ?>
    <div class="alert alert-success alert-icon alert-dismissible fade show py-2 small mt-3" data-auto-dismiss="8000" role="alert">
        <span><?= e($success) ?></span>
        <button type="button" class="btn-close small" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
<?php endif; ?>

<?php /* ===== 2. Summary tiles (soft colours; each links to the matching page or list) ===== */ ?>
<div class="row g-3 mb-4">
    <div class="col-6 col-lg-3">
        <a class="dash-tile tile-available" href="<?= url('staff/equipment') ?>">
            <span class="tile-icon"><?= icon('check') ?></span>
            <span class="tile-body"><span class="tile-label">Available</span><strong><?= (int) $availableCount ?></strong></span>
            <span class="tile-link">View equipment &rsaquo;</span>
        </a>
    </div>
    <div class="col-6 col-lg-3">
        <a class="dash-tile tile-onloan" href="<?= url('staff/equipment') ?>">
            <span class="tile-icon"><?= icon('return') ?></span>
            <span class="tile-body"><span class="tile-label">On Loan</span><strong><?= (int) $onLoanCount ?></strong></span>
            <span class="tile-link">View equipment &rsaquo;</span>
        </a>
    </div>
    <div class="col-6 col-lg-3">
        <a class="dash-tile tile-duesoon" href="#follow-up" data-open-tab="tab-duesoon">
            <span class="tile-icon"><?= icon('history') ?></span>
            <span class="tile-body"><span class="tile-label"><?= e($soonLabel) ?></span><strong><?= (int) $dueSoonCount ?></strong></span>
            <span class="tile-link">View list &rsaquo;</span>
        </a>
    </div>
    <div class="col-6 col-lg-3">
        <a class="dash-tile tile-overdue" href="#follow-up" data-open-tab="tab-overdue">
            <span class="tile-icon"><svg class="action-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10.3 3.9L1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z"/><path d="M12 9v4M12 17h.01"/></svg></span>
            <span class="tile-body"><span class="tile-label">Overdue</span><strong><?= (int) $overdueCount ?></strong></span>
            <span class="tile-link">View list &rsaquo;</span>
        </a>
    </div>
</div>

<?php /* ===== 2b. Quick Actions + charts ===== */ ?>
<?php
// Doughnut: share of equipment UNITS that are available (SVG circle, circumference = 100)
$equipTotal = (int) $availableCount + (int) $onLoanCount + (int) $reservedCount + (int) $damagedCount;
$availPct   = $equipTotal > 0 ? round($availableCount / $equipTotal * 100) : 0;
// Doughnut slices: on-loan units are split into not due yet and overdue; with Reserved and Damaged, the five numbers add up to all units
$segments = [
    ['label' => 'Available',   'count' => (int) $availableCount, 'color' => '#2e7d4f'],
    ['label' => 'Not due yet', 'count' => max(0, (int) $onLoanCount - (int) $overdueCount), 'color' => '#5b9bb5'],
    ['label' => 'Overdue',     'count' => (int) $overdueCount,   'color' => '#c0392b'],
    ['label' => 'Reserved',    'count' => (int) $reservedCount,  'color' => '#d4a017'],
    ['label' => 'Damaged',     'count' => (int) $damagedCount,   'color' => '#8a9396'],
];
// Bar chart: tallest bar = 100% of the chart height
$barMax = max(1, max(array_map(fn($a) => max($a['issued'], $a['returned']), $activity)));
?>
<div class="row g-3 mb-4">
    <div class="col-lg-4">
        <div class="dash-card">
            <h2 class="dash-card-title">Quick Actions</h2>
            <?php
            // Small picture for each Quick Action (same drawings as the sidebar), so the buttons are easy to tell apart
            $qi = function (string $paths): string {
                return '<svg class="quick-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $paths . '</svg>';
            };
            ?>
            <div class="d-grid gap-2">
                <a href="<?= url('staff/issue-loan') ?>" class="btn btn-brand py-2 quick-btn"><?= $qi('<path d="M12 5v14M5 12h14"/>') ?>Issue Equipment</a>
                <a href="<?= url('staff/reservations') ?>" class="btn btn-soft py-2 quick-btn"><?= $qi('<rect x="4" y="5" width="16" height="16" rx="2"/><path d="M8 3v4M16 3v4M4 10h16"/><path d="M9 15l2 2 4-4"/>') ?>Reservations<?php if ((int) $reservedCount > 0): ?><span class="quick-count"><?= (int) $reservedCount ?> reserved</span><?php endif; ?></a>
                <a href="<?= url('staff/issue-records') ?>" class="btn btn-soft py-2 quick-btn"><?= $qi('<rect x="5" y="4" width="14" height="17" rx="2"/><path d="M9 4h6v3H9z"/><path d="M8.5 12h7M8.5 16h5"/>') ?>Equipment Loan Details</a>
                <a href="<?= url('staff/history') ?>" class="btn btn-soft py-2 quick-btn"><?= $qi('<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>') ?>Borrower History</a>
                <a href="<?= url('staff/borrowers') ?>" class="btn btn-soft py-2 quick-btn"><?= $qi('<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c0-3.6 2.9-6 6.5-6s6.5 2.4 6.5 6"/><path d="M16 4.5a3.5 3.5 0 0 1 0 7"/><path d="M18 14.3c2 .8 3.5 2.6 3.5 5.7"/>') ?>Manage Borrowers</a>
                <a href="<?= url('staff/equipment') ?>" class="btn btn-soft py-2 quick-btn"><?= $qi('<path d="M9 3h6"/><path d="M10 3v6L4.5 19a1.5 1.5 0 0 0 1.3 2h12.4a1.5 1.5 0 0 0 1.3-2L14 9V3"/>') ?>Manage Equipment</a>
                <a href="<?= url('staff/reports') ?>" class="btn btn-soft py-2 quick-btn"><?= $qi('<path d="M5 20V10M12 20V4M19 20v-7"/>') ?>Reports</a>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="dash-card">
            <h2 class="dash-card-title">Equipment Status</h2>
            <div class="donut-wrap">
                <svg viewBox="0 0 42 42" class="donut" role="img" aria-label="Equipment status: <?= (int) $availableCount ?> available of <?= $equipTotal ?> units">
                    <circle cx="21" cy="21" r="15.9155" fill="none" stroke="#e3e8e8" stroke-width="5"/>
                    <?php $offset = 25; /* start at the top */ ?>
                    <?php foreach ($segments as $s): if ($equipTotal <= 0 || $s['count'] <= 0) continue; $len = $s['count'] / $equipTotal * 100; ?>
                        <circle cx="21" cy="21" r="15.9155" fill="none" stroke="<?= $s['color'] ?>" stroke-width="5"
                                stroke-dasharray="<?= round($len, 2) ?> <?= round(100 - $len, 2) ?>" stroke-dashoffset="<?= round($offset, 2) ?>"/>
                        <?php $offset -= $len; ?>
                    <?php endforeach; ?>
                </svg>
                <div class="donut-center"><strong><?= $availPct ?>%</strong><span>available</span></div>
            </div>
            <ul class="chart-legend">
                <?php foreach ($segments as $s): ?>
                    <li><i style="background:<?= $s['color'] ?>"></i><?= e($s['label']) ?> <b><?= (int) $s['count'] ?></b></li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="dash-card">
            <h2 class="dash-card-title">Last 7 Days</h2>
            <div class="bar-chart" role="img" aria-label="Equipment issued and returned in the last 7 days">
                <?php foreach ($activity as $a): ?>
                    <div class="bar-col">
                        <div class="bar-pair">
                            <div class="bar bar-issued" style="height: <?= round($a['issued'] / $barMax * 100) ?>%" title="Issued: <?= (int) $a['issued'] ?>"><?= $a['issued'] > 0 ? '<span class="bar-num">' . (int) $a['issued'] . '</span>' : '' ?></div>
                            <div class="bar bar-returned" style="height: <?= round($a['returned'] / $barMax * 100) ?>%" title="Returned: <?= (int) $a['returned'] ?>"><?= $a['returned'] > 0 ? '<span class="bar-num">' . (int) $a['returned'] . '</span>' : '' ?></div>
                        </div>
                        <div class="bar-day"><?= e(date('D', strtotime($a['day']))) ?></div>
                    </div>
                <?php endforeach; ?>
            </div>
            <ul class="chart-legend">
                <li><i style="background:var(--brand-teal)"></i>Issued</li>
                <li><i style="background:#9fcfc8"></i>Returned</li>
            </ul>
        </div>
    </div>
</div>

<?php /* ===== 3. Loans to Follow Up: Overdue and Due Soon tabs (5 rows a page, page numbers under each table like the other lists) ===== */ ?>
<?php
$rowLimit = 5;
$lists = [
    'overdue' => ['label' => 'Overdue',  'loans' => $overdueLoans, 'reminders' => $overdueReminders, 'pill' => 'pill-overdue',
                  'empty' => 'No overdue loans. Everything is on track.'],
    'duesoon' => ['label' => $soonLabel, 'hint' => 'today & tomorrow', 'loans' => $dueSoonLoans, 'reminders' => $dueSoonReminders, 'pill' => 'pill-duesoon',
                  'empty' => 'Nothing is due today or tomorrow.'],
];
// Overdue opens first because it is the most urgent; the Due Soon tab opens when nothing is overdue
$openTab = (!$overdueLoans && $dueSoonLoans) ? 'duesoon' : 'overdue';
?>
<div class="d-flex align-items-center flex-wrap gap-3 mb-2" id="follow-up">
    <h2 class="section-title mb-0">Loans to Follow Up</h2>
    <div class="d-flex gap-2" role="tablist" aria-label="Loans to follow up">
        <?php foreach ($lists as $key => $list): ?>
            <button type="button" class="filter-pill <?= $key === $openTab ? 'active' : '' ?>" role="tab" id="tab-<?= $key ?>"
                    data-bs-toggle="tab" data-bs-target="#pane-<?= $key ?>" aria-controls="pane-<?= $key ?>"
                    aria-selected="<?= $key === $openTab ? 'true' : 'false' ?>"><?= e($list['label']) ?><?php if (!empty($list['hint'])): ?><span class="tab-hint"><?= e($list['hint']) ?></span><?php endif; ?><span class="tab-count count-<?= $key ?>"><?= count($list['loans']) ?></span></button>
        <?php endforeach; ?>
    </div>
</div>
<div class="tab-content mb-4">
<?php foreach ($lists as $key => $list): ?>
    <div class="tab-pane <?= $key === $openTab ? 'active' : '' ?>" id="pane-<?= $key ?>" role="tabpanel" aria-labelledby="tab-<?= $key ?>">
        <div class="table-card">
            <table class="table table-hover align-middle mb-0 loan-table">
                <thead>
                    <tr><th>Borrower</th><th>Loan Details</th><th>Due</th><th>Last Reminder</th><th class="text-end">Action</th></tr>
                </thead>
                <tbody>
                <?php if (!$list['loans']): ?>
                    <tr><td colspan="5" class="text-center text-muted py-4"><?= e($list['empty']) ?></td></tr>
                <?php endif; ?>
                <?php
                // ONE row per borrower. Click "N items" to show the items under the row.
                // Send Reminder on a row sends ONE email that lists only that row's items, grouped by Issue No.
                $rows = [];
                foreach ($list['loans'] as $l) {
                    $bk = (int) $l['borrower_id'];
                    if (!isset($rows[$bk])) {
                        $rows[$bk] = $l + ['ids' => [], 'lines' => []];      // the first loan has the earliest due date (lists are ordered by due date)
                    }
                    $rows[$bk]['ids'][] = (int) $l['loan_id'];
                    // Item lines: same issue + item + due date = one line with a Qty
                    $lk = $l['batch_id'] . '|' . $l['equipment_code'] . '|' . $l['due_date'];
                    if (!isset($rows[$bk]['lines'][$lk])) {
                        $rows[$bk]['lines'][$lk] = $l + ['codes' => []];
                    }
                    $rows[$bk]['lines'][$lk]['codes'][] = $l['loan_code'] ?: loan_ref((int) $l['loan_id']);
                }
                // Label under a due date: "25 days overdue", or "Today" / "Tomorrow"
                $dueLabel = function (array $l) use ($key): string {
                    if ($key === 'overdue') {
                        $n = (int) $l['days_overdue'];
                        return $n . ($n === 1 ? ' day' : ' days') . ' overdue';
                    }
                    return ucfirst(ReminderEmail::dueText((int) round((strtotime($l['due_date']) - strtotime(date('Y-m-d'))) / 86400)));
                };
                ?>
                <?php foreach (array_values($rows) as $i => $g): ?>
                    <?php
                    $count = count($g['ids']);
                    $due   = fmt_due($g['due_date'], $g['issue_date']);
                    // Loan Details: the Loan Nos ("Loan-023 – 026") with the Issue Nos and the number of items under them
                    $codes  = array_merge(...array_column(array_values($g['lines']), 'codes'));
                    sort($codes, SORT_NATURAL);
                    $loanNo = loan_nos($codes);
                    $refs   = array_values(array_unique(array_filter(array_map(fn($x) => $x['batch_id'] ? batch_ref((int) $x['batch_id']) : '', $g['lines']))));
                    $refTxt = implode(', ', $refs);
                    $itemsTxt = $count . ($count === 1 ? ' item' : ' items');
                    // Last Reminder: one status for the row (Sent on / Failed on / Not sent)
                    $rs      = array_filter(array_map(fn($id) => $list['reminders'][$id] ?? null, $g['ids']));
                    $r       = null;
                    if ($rs) {
                        $sent = array_column($rs, 'last_sent');
                        // The newest attempt and the newest Sent email across the row's loans, each with who sent it
                        $byTry  = array_values($rs);
                        usort($byTry, fn($a, $b) => strcmp((string) $b['last_try'], (string) $a['last_try']));
                        $bySent = array_values(array_filter($rs, fn($x) => !empty($x['last_sent'])));
                        usort($bySent, fn($a, $b) => strcmp((string) $b['last_sent'], (string) $a['last_sent']));
                        $allSent = count(array_filter($sent)) === count($rs);
                        $r = [
                            'last_try'     => $byTry[0]['last_try'],
                            'last_try_by'  => $byTry[0]['last_try_by'] ?? null,
                            'last_sent'    => $allSent ? $bySent[0]['last_sent'] : null,
                            'last_sent_by' => $allSent ? ($bySent[0]['last_sent_by'] ?? null) : null,
                            'sent_count'   => 1,
                        ];
                    }
                    $partly    = $r && $r['last_sent'] && count($rs) < $count;      // some items of the row were never reminded
                    $sentToday = array_filter($rs, 'reminded_today');
                    $lastToday = $sentToday ? max(array_column($sentToday, 'last_sent')) : null;
                    $detailId  = 'follow-' . $key . '-' . (int) $g['borrower_id'];
                    ?>
                    <?php /* Click the row (or press Enter) to show / hide its loans; the borrower name opens Borrower History */ ?>
                    <tr class="follow-row" data-follow-toggle="<?= $detailId ?>" tabindex="0" aria-expanded="false" aria-controls="<?= $detailId ?>"
                        title="Show or hide the loans of <?= e($g['full_name']) ?>" <?= $i >= $rowLimit ? 'hidden' : '' ?>>
                        <td>
                            <div class="d-flex align-items-start">
                                <svg class="issue-chevron flex-shrink-0 mt-1" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 6l6 6-6 6"/></svg>
                                <div>
                                    <a class="fw-semibold follow-name" href="<?= e(url('staff/history?borrower=' . (int) $g['borrower_id'])) ?>" title="Open Borrower History"><?= e($g['full_name']) ?></a>
                                    <div class="cell-sub"><?= e($g['student_staff_id']) ?><?php if (!empty($g['contact_number'])): ?> &middot; <span class="cell-phone"><?= icon('phone') ?><?= e($g['contact_number']) ?></span><?php endif; ?></div>
                                </div>
                            </div>
                        </td>
                        <td>
                            <div class="fw-semibold text-truncate" title="<?= e($loanNo) ?>"><?= e($loanNo) ?></div>
                            <div class="cell-sub text-truncate"><?= e(($refTxt !== '' ? $refTxt . ' · ' : '') . $itemsTxt) ?></div>
                        </td>
                        <td>
                            <div><?= $key === 'overdue' && $count > 1 ? 'Since ' : '' ?><?= e($due) ?></div>
                            <span class="status-pill due-pill <?= $list['pill'] ?>"><?= e($dueLabel($g)) ?></span>
                        </td>
                        <td>
                            <?= reminder_note($r) ?>
                            <?php if ($partly): ?><div class="cell-sub">Partly sent</div><?php endif; ?>
                        </td>
                        <td class="text-end">
                            <?php /* Send Reminder opens the reminder pop-up below (UC10) */ ?>
                            <button type="button" class="btn btn-sm btn-soft" data-bs-toggle="modal" data-bs-target="#reminderModal"
                                    data-loan-ids="<?= e(implode(',', $g['ids'])) ?>"
                                    data-type="<?= $key === 'overdue' ? ReminderEmail::OVERDUE : ReminderEmail::DUE_SOON ?>"
                                    data-name="<?= e($g['full_name']) ?>"
                                    data-email="<?= e($g['email']) ?>"
                                    data-items="<?= e($loanNo) ?>"
                                    data-issues="<?= e($refTxt) ?>"
                                    data-due="<?= e(($key === 'overdue' && $count > 1 ? 'Since ' : '') . $due) ?>"
                                    data-days="<?= e($dueLabel($g)) ?>"
                                    data-pill="<?= $list['pill'] ?>"
                                    data-already="<?= $sentToday ? '1' : '0' ?>"
                                    data-already-text="<?= e($sentToday ? 'A reminder was already sent today at ' . fmt_time($lastToday) . '. Send it again?' : '') ?>">Send Reminder</button>
                        </td>
                    </tr>
                    <?php /* The row's loans (shown when the row is clicked): Loan No, Equipment, Qty, Issue No, Due On */ ?>
                    <tr class="follow-detail" id="<?= $detailId ?>" hidden>
                        <td colspan="5">
                            <table class="table table-sm mb-0 follow-items">
                                <thead><tr><th>Loan No</th><th>Equipment</th><th class="text-center">Qty</th><th>Issue No</th><th>Due On</th></tr></thead>
                                <tbody>
                                <?php foreach ($g['lines'] as $line): ?>
                                    <tr>
                                        <td><?= e(loan_nos($line['codes'])) ?></td>
                                        <td><?= e($line['equipment_name']) ?> <span class="cell-sub d-inline">(<?= e($line['equipment_code']) ?>)</span></td>
                                        <td class="text-center"><?= count($line['codes']) ?></td>
                                        <td><?= $line['batch_id'] ? e(batch_ref((int) $line['batch_id'])) : '&mdash;' ?></td>
                                        <td><?= e(fmt_due($line['due_date'], $line['issue_date'])) ?> <span class="status-pill due-pill ms-1 <?= $list['pill'] ?>"><?= e($dueLabel($line)) ?></span></td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?php if ($list['loans']): ?>
                <?php /* Same look as partials/pagination.php; app.js (section 7b) switches pages without reloading */ ?>
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 px-3 py-2 border-top" data-pager data-per-page="<?= $rowLimit ?>">
                    <span class="small text-muted" data-pager-info>Showing 1&ndash;<?= min($rowLimit, count($rows)) ?> of <?= count($rows) ?></span>
                    <nav aria-label="Page navigation"><ul class="pagination pagination-sm mb-0" data-pager-pages></ul></nav>
                </div>
            <?php endif; ?>
        </div>
    </div>
<?php endforeach; ?>
</div>

<?php /* ===== 5. Send Overdue Reminder pop-up (filled in by app.js; the duplicate warning shows only when needed) ===== */ ?>
<div class="modal fade" id="reminderModal" tabindex="-1" aria-labelledby="reminderModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content modal-uniform">
            <form action="<?= url('staff/reminder/send') ?>" method="POST">
                <?= csrf_field() ?>
                <input type="hidden" name="loan_ids" id="reminder-loan-ids" value="">
                <input type="hidden" name="type" id="reminder-type" value="">
                <input type="hidden" name="confirm_duplicate" id="reminder-confirm" value="0">
                <div class="modal-header">
                    <h2 class="modal-title h5" id="reminderModalLabel">Confirm Reminder</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p class="modal-lead mb-3">Are you sure you want to send this reminder?</p>
                    <?php /* Who gets the email and which loan it is about */ ?>
                    <dl class="row modal-details mb-0">
                        <dt class="col-sm-4">Borrower</dt><dd class="col-sm-8" id="reminder-name"></dd>
                        <dt class="col-sm-4">Email</dt><dd class="col-sm-8" id="reminder-to"></dd>
                        <dt class="col-sm-4" id="reminder-issues-label">Issue No</dt><dd class="col-sm-8" id="reminder-issues"></dd>
                        <dt class="col-sm-4">Loan No</dt><dd class="col-sm-8" id="reminder-items"></dd>
                        <dt class="col-sm-4">Due date</dt>
                        <dd class="col-sm-8"><span id="reminder-due"></span> <span class="status-pill ms-2" id="reminder-days"></span></dd>
                    </dl>
                    <div class="alert alert-warning alert-icon py-2 small mt-3 mb-0" id="reminder-warning" hidden role="alert">
                        <span id="reminder-warning-text">A reminder was already sent today.</span>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="submit" class="btn btn-brand px-4" id="reminder-submit">Confirm</button>
                    <button type="button" class="btn btn-outline-secondary px-4" data-bs-dismiss="modal">Cancel</button>
                </div>
            </form>
        </div>
    </div>
</div>
