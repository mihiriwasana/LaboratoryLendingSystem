<?php
/**
 * STAFF DASHBOARD view (shown by StaffDashboardController::dashboard), inside layouts/staff.php.
 *
 * Sections, top to bottom:
 *   1. Heading
 *   2. Summary tiles, Quick Actions, Equipment Status doughnut and Last 7 Days bar chart
 *   3. Overdue Loans (click a row for details, Send Reminder button)
 *   4. Due Soon (click a row for details)
 *   5. Send Overdue Reminder pop-up (modal)
 */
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
        <a class="dash-tile tile-duesoon" href="#due-soon">
            <span class="tile-icon"><?= icon('history') ?></span>
            <span class="tile-body"><span class="tile-label">Due Soon (<?= StaffDashboardController::DUE_SOON_DAYS ?> days)</span><strong><?= (int) $dueSoonCount ?></strong></span>
            <span class="tile-link">View list &rsaquo;</span>
        </a>
    </div>
    <div class="col-6 col-lg-3">
        <a class="dash-tile tile-overdue" href="#overdue-loans">
            <span class="tile-icon"><svg class="action-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10.3 3.9L1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z"/><path d="M12 9v4M12 17h.01"/></svg></span>
            <span class="tile-body"><span class="tile-label">Overdue</span><strong><?= (int) $overdueCount ?></strong></span>
            <span class="tile-link">View list &rsaquo;</span>
        </a>
    </div>
</div>

<?php /* ===== 2b. Quick Actions + charts ===== */ ?>
<?php
// Doughnut: share of equipment that is available (SVG circle, circumference = 100)
$equipTotal = (int) $availableCount + (int) $onLoanCount;
$availPct   = $equipTotal > 0 ? round($availableCount / $equipTotal * 100) : 0;
// Doughnut slices: Available and On Loan. Overdue is shown in the legend only (those items are already counted in On Loan)
$segments = [
    ['label' => 'Available', 'count' => (int) $availableCount, 'color' => '#2e7d4f'],
    ['label' => 'On Loan',   'count' => (int) $onLoanCount,    'color' => '#5b9bb5'],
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
                <a href="<?= url('staff/issue-records') ?>" class="btn btn-soft py-2 quick-btn"><?= $qi('<rect x="5" y="4" width="14" height="17" rx="2"/><path d="M9 4h6v3H9z"/><path d="M8.5 12h7M8.5 16h5"/>') ?>Equipment Loan Details</a>
                <a href="<?= url('staff/history') ?>" class="btn btn-soft py-2 quick-btn"><?= $qi('<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>') ?>Borrower History</a>
                <a href="<?= url('staff/borrowers') ?>" class="btn btn-soft py-2 quick-btn"><?= $qi('<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c0-3.6 2.9-6 6.5-6s6.5 2.4 6.5 6"/><path d="M16 4.5a3.5 3.5 0 0 1 0 7"/><path d="M18 14.3c2 .8 3.5 2.6 3.5 5.7"/>') ?>Manage Borrowers</a>
                <a href="<?= url('staff/equipment') ?>" class="btn btn-soft py-2 quick-btn"><?= $qi('<path d="M9 3h6"/><path d="M10 3v6L4.5 19a1.5 1.5 0 0 0 1.3 2h12.4a1.5 1.5 0 0 0 1.3-2L14 9V3"/>') ?>Manage Equipment</a>
                <a href="<?= url('staff/reports') ?>" class="btn btn-soft py-2 quick-btn"><?= $qi('<path d="M5 20V10M12 20V4M19 20v-7"/>') ?>Loan Reports</a>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="dash-card">
            <h2 class="dash-card-title">Equipment Status</h2>
            <div class="donut-wrap">
                <svg viewBox="0 0 42 42" class="donut" role="img" aria-label="Equipment status: <?= (int) $availableCount ?> available of <?= $equipTotal ?> items">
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
                <li><i style="background:#c0392b"></i>Overdue <b><?= (int) $overdueCount ?></b></li>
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

<?php /* ===== 3. Overdue Loans ===== */ ?>
<h2 class="section-title" id="overdue-loans">Overdue Loans</h2>
<div class="table-card mb-4">
    <table class="table table-hover align-middle mb-0">
        <thead>
            <tr><th>Borrower</th><th>Equipment</th><th>Due Date</th><th>Days Overdue</th><th class="text-end">Reminder</th></tr>
        </thead>
        <tbody>
        <?php if (!$overdueLoans): ?>
            <tr><td colspan="5" class="text-center text-muted py-4">No overdue loans. Everything is on track.</td></tr>
        <?php endif; ?>
        <?php foreach ($overdueLoans as $l): ?>
            <tr class="row-link" data-href="<?= e(url('staff/loan?id=' . (int) $l['loan_id'])) ?>">
                <td>
                    <div class="fw-semibold"><?= e($l['full_name']) ?></div>
                    <div class="cell-sub"><?= e($l['student_staff_id']) ?></div>
                </td>
                <td>
                    <div class="fw-semibold"><?= e($l['equipment_name']) ?></div>
                    <div class="cell-sub"><?= e($l['equipment_code']) ?></div>
                </td>
                <td><?= e(fmt_due($l['due_date'], $l['issue_date'])) ?></td>
                <td><span class="status-pill pill-overdue"><?= (int) $l['days_overdue'] ?> days</span></td>
                <td class="text-end">
                    <?php /* Send Reminder opens the reminder pop-up below (UC10); the row itself opens Loan Details */ ?>
                    <button type="button" class="btn btn-sm btn-soft" data-bs-toggle="modal" data-bs-target="#reminderModal"
                            data-loan-id="<?= (int) $l['loan_id'] ?>"
                            data-email="<?= e($l['email']) ?>"
                            data-loan="<?= e($l['equipment_name'] . ' (' . $l['equipment_code'] . ')') ?>"
                            data-due="<?= e(fmt_due($l['due_date'], $l['issue_date'])) ?>"
                            data-days="<?= (int) $l['days_overdue'] ?>"
                            data-already="<?= in_array((int) $l['loan_id'], $remindedToday, true) ? '1' : '0' ?>">Send Reminder</button>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>

<?php /* ===== 4. Due Soon ===== */ ?>
<h2 class="section-title" id="due-soon">Due Soon</h2>
<div class="table-card mb-4">
    <table class="table table-hover align-middle mb-0">
        <thead>
            <tr><th>Borrower</th><th>Equipment</th><th>Due Date</th><th>Due In</th></tr>
        </thead>
        <tbody>
        <?php if (!$dueSoonLoans): ?>
            <tr><td colspan="4" class="text-center text-muted py-4">No loans are due in the next <?= StaffDashboardController::DUE_SOON_DAYS ?> days.</td></tr>
        <?php endif; ?>
        <?php foreach ($dueSoonLoans as $l): ?>
            <?php $left = (int) round((strtotime($l['due_date']) - strtotime(date('Y-m-d'))) / 86400); ?>
            <tr class="row-link" data-href="<?= e(url('staff/loan?id=' . (int) $l['loan_id'])) ?>">
                <td>
                    <div class="fw-semibold"><?= e($l['full_name']) ?></div>
                    <div class="cell-sub"><?= e($l['student_staff_id']) ?></div>
                </td>
                <td>
                    <div class="fw-semibold"><?= e($l['equipment_name']) ?></div>
                    <div class="cell-sub"><?= e($l['equipment_code']) ?></div>
                </td>
                <td><?= e(fmt_due($l['due_date'], $l['issue_date'])) ?></td>
                <td><span class="status-pill pill-duesoon"><?= $left <= 0 ? 'Today' : ($left === 1 ? 'Tomorrow' : 'In ' . $left . ' days') ?></span></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>

<?php /* ===== 5. Send Overdue Reminder pop-up (filled in by app.js; the duplicate warning shows only when needed) ===== */ ?>
<div class="modal fade" id="reminderModal" tabindex="-1" aria-labelledby="reminderModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content modal-uniform">
            <form action="<?= url('staff/reminder/send') ?>" method="POST">
                <?= csrf_field() ?>
                <input type="hidden" name="loan_id" id="reminder-loan-id" value="">
                <input type="hidden" name="confirm_duplicate" id="reminder-confirm" value="0">
                <div class="modal-header">
                    <h2 class="modal-title h5" id="reminderModalLabel">Confirm Reminder</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p class="modal-lead mb-2">Are you sure you want to send this reminder?</p>
                    <p class="mb-0 text-muted">To: <strong class="text-body" id="reminder-to"></strong></p>
                    <div class="alert alert-warning alert-icon py-2 small mt-3 mb-0" id="reminder-warning" hidden role="alert">
                        <span>A reminder was already sent for this loan today. Send another?</span>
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
