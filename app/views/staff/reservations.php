<?php
/**
 * RESERVATIONS view (shown by ReservationController::index), inside layouts/staff.php.
 *
 * Sections, top to bottom:
 *   1. Heading + alert messages
 *   2. Search and status filter
 *   3. Reservations table: a heading row per student (one Issue button), then their items (Cancel each)
 *   4. Cancel pop-up
 */
$labels = ['Reserved' => 'Reserved', 'Collected' => 'Collected', 'Cancelled' => 'Cancelled', 'Expired' => 'Expired'];
?>
<?php /* ===== 1. Heading + alert messages ===== */ ?>
<h1 class="page-title">Reservations</h1>
<p class="page-subtitle">Equipment students reserved online. Press Issue to lend a student all their reserved items.</p>

<?php foreach (['danger' => $error, 'success' => $success] as $type => $message): if (!$message) continue; ?>
    <div class="alert alert-<?= $type ?> alert-icon alert-dismissible fade show py-2 small" <?= $type === 'success' ? 'data-auto-dismiss="5000"' : '' ?> role="alert">
        <span><?= e($message) ?></span>
        <button type="button" class="btn-close small" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
<?php endforeach; ?>

<?php /* ===== 2. Search and status filter (the drop-down applies itself; see app.js) ===== */ ?>
<form action="<?= url('staff/reservations') ?>" method="GET" class="d-flex flex-wrap gap-2 mb-3" style="max-width: 760px;">
    <input type="search" name="q" class="form-control w-auto flex-grow-1" placeholder="Search by student or equipment" data-auto-search
           autocomplete="off" value="<?= e($q) ?>" aria-label="Search reservations">
    <select name="status" class="form-select w-auto" data-auto-submit aria-label="Filter by status">
        <?php foreach ($statuses as $s): ?>
            <option value="<?= e($s) ?>" <?= $status === $s ? 'selected' : '' ?>><?= e($labels[$s]) ?></option>
        <?php endforeach; ?>
        <option value="all" <?= $status === '' ? 'selected' : '' ?>>All reservations</option>
    </select>
</form>

<?php /* ===== 3. Reservations table: one heading row per student (with one Issue button), then their item lines ===== */
// Put the lines that follow each other for the same student (and same open / closed state) into one group
$groups = [];
foreach ($reservations as $r) {
    $open = $r['status'] === 'Reserved';
    $last = $groups ? count($groups) - 1 : -1;
    if ($last >= 0 && $groups[$last]['borrower_id'] === (int) $r['borrower_id'] && $groups[$last]['open'] === $open) {
        $groups[$last]['lines'][] = $r;
    } else {
        $groups[] = ['borrower_id' => (int) $r['borrower_id'], 'open' => $open, 'lines' => [$r]];
    }
}
$today = date('Y-m-d');
?>
<div class="table-card mb-4">
    <table class="table align-middle mb-0 res-table">
        <thead>
            <tr><th>Equipment</th><th class="text-center">Qty</th><th>Reserved On</th><th>Collect By</th><th>Status</th><th class="text-end">Actions</th></tr>
        </thead>
        <tbody>
        <?php if (!$reservations): ?>
            <tr><td colspan="6" class="text-center text-muted py-4">
                <?= $q !== '' ? 'No reservations match your search.' : ($status === 'Reserved' ? 'No reserved items to collect.' : 'No reservations found.') ?>
            </td></tr>
        <?php endif; ?>
        <?php foreach ($groups as $g):
            $first = $g['lines'][0];
            $units = array_sum(array_map(fn($l) => (int) $l['qty'], $g['lines']));
        ?>
            <?php /* Student heading row: name, ID, units, and the one Issue button for all their reserved items */ ?>
            <tr class="res-student">
                <td colspan="5">
                    <span class="fw-semibold"><?= e($first['full_name']) ?></span>
                    <span class="cell-sub d-inline ms-2"><?= e($first['student_staff_id']) ?></span>
                    <?php if ($g['open']): ?>
                        <span class="cell-sub d-inline ms-2">&middot; <?= $units ?> <?= $units === 1 ? 'unit' : 'units' ?> to collect</span>
                    <?php endif; ?>
                </td>
                <td class="text-end">
                    <?php if ($g['open']): ?>
                        <a href="<?= url('staff/issue-loan?borrower=' . $g['borrower_id']) ?>" class="btn btn-brand btn-sm px-3"
                           title="Open Issue Equipment with all of this student's reserved items">Issue<?= count($g['lines']) > 1 ? ' All' : '' ?></a>
                    <?php endif; ?>
                </td>
            </tr>
            <?php foreach ($g['lines'] as $r):
                // One line = one item + status + deadline; qty = how many units (reservation rows) it holds
                $open  = $r['status'] === 'Reserved';
                $qty   = (int) $r['qty'];
                $label = $r['name'] . ' (' . $r['equipment_code'] . ')' . ($qty > 1 ? ' × ' . $qty : '');
                $loanCodes = $r['loan_codes'] ? explode(',', $r['loan_codes']) : [];
                $loanIds   = $r['loan_ids'] ? explode(',', $r['loan_ids']) : [];
                $dueToday  = $open && substr((string) $r['collect_by'], 0, 10) === $today;
            ?>
            <?php $loanUrl = ($r['status'] === 'Collected' && $loanIds) ? url('staff/loan?id=' . (int) $loanIds[0]) : ''; ?>
            <tr class="res-line<?= $loanUrl ? ' row-link' : '' ?>"<?= $loanUrl ? ' data-href="' . e($loanUrl) . '" title="Open the loan details"' : '' ?>>
                <td>
                    <div><?= e($r['name']) ?></div>
                    <div class="cell-sub"><?= e($r['equipment_code']) ?></div>
                </td>
                <td class="text-center"><?= $qty ?></td>
                <td><?= e(fmt_collect_by($r['reserved_at'])) ?></td>
                <td class="<?= $open ? '' : 'text-muted' ?>">
                    <?= e(fmt_collect_by($r['collect_by'])) ?>
                    <?php if ($dueToday): ?><span class="res-today">Today</span><?php endif; ?>
                </td>
                <td>
                    <span class="status-pill pill-res-<?= strtolower(e($r['status'])) ?>"><?= e($labels[$r['status']]) ?></span>
                    <?php if ($loanUrl): ?><a href="<?= e($loanUrl) ?>" class="ms-2 view-loan-link" title="View loan" aria-label="View loan"><?= icon('eye') ?></a><?php endif; ?>
                    <?php if ($r['status'] === 'Collected' && $loanCodes): ?>
                        <?php /* Each collected unit became its own loan: one link per loan */ ?>
                        <div class="cell-sub">
                            <?php foreach ($loanCodes as $k => $code): ?><?= $k > 0 ? ', ' : '' ?><a href="<?= url('staff/loan?id=' . (int) ($loanIds[$k] ?? 0)) ?>"><?= e($code) ?></a><?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </td>
                <td class="text-end">
                    <?php if ($open): ?>
                        <button type="button" class="btn btn-outline-danger btn-sm px-3" data-bs-toggle="modal" data-bs-target="#cancelReservationModal"
                                data-id="<?= e($r['reservation_ids']) ?>"
                                data-name="<?= e($label) ?>" data-qty="<?= $qty ?>"
                                data-student="<?= e($r['full_name']) ?>">Cancel</button>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endforeach; ?>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php
    $pagerPath  = 'staff/reservations';
    $pagerQuery = ['q' => $q, 'status' => $status === '' ? 'all' : $status];
    require APP_ROOT . '/views/partials/pagination.php';
    ?>
</div>

<?php /* ===== 4. Cancel pop-up (app.js fills in the item and student) ===== */ ?>
<div class="modal fade js-fill-modal" id="cancelReservationModal" tabindex="-1" aria-labelledby="cancelReservationLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content modal-uniform">
            <form action="<?= url('staff/reservations/cancel') ?>" method="POST">
                <?= csrf_field() ?>
                <input type="hidden" name="reservation_ids" data-fill="id" value="">
                <div class="modal-header">
                    <h2 class="modal-title h5" id="cancelReservationLabel">Cancel Reservation</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p class="modal-lead mb-3">Are you sure you want to cancel this reservation?</p>
                    <dl class="row modal-details mb-0">
                        <dt class="col-sm-4">Student</dt><dd class="col-sm-8" data-fill="student"></dd>
                        <dt class="col-sm-4">Equipment</dt><dd class="col-sm-8" data-fill="name"></dd>
                    </dl>
                    <?php /* Units to cancel: only shown when the line holds more than 1 unit (app.js starts it at all units) */ ?>
                    <div class="mt-3" data-show-if-many>
                        <label for="cancel-qty" class="form-label">Units to cancel</label>
                        <div class="input-group qty-stepper">
                            <button type="button" class="btn btn-outline-secondary" data-qty-step="-1" aria-label="One less">&minus;</button>
                            <input type="number" class="form-control text-center" id="cancel-qty" name="cancel_qty"
                                   min="1" max="1" step="1" value="1" required data-fill-max="qty" data-fill-start="max">
                            <button type="button" class="btn btn-outline-secondary" data-qty-step="1" aria-label="One more">+</button>
                        </div>
                    </div>
                    <p class="mb-0 mt-3 text-muted">The cancelled units will be available again.</p>
                </div>
                <div class="modal-footer">
                    <button type="submit" class="btn btn-danger px-4" data-submit-once>Confirm</button>
                    <button type="button" class="btn btn-outline-secondary px-4" data-bs-dismiss="modal">Close</button>
                </div>
            </form>
        </div>
    </div>
</div>
