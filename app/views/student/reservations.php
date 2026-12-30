<?php
/**
 * MY RESERVATIONS page (StudentReservationController::index), inside layouts/student.php.
 * Sections: 1. heading and alerts  2. filters (status, Reserved On From / To)  3. reservations table  4. Cancel pop-up
 */
// The Action column is only needed when a line can still be cancelled
$hasAction = (bool) array_filter($reservations, fn($r) => $r['status'] === 'Reserved');
$filtered  = $status !== '' || $from !== '' || $to !== '';
$cols      = $hasAction ? 6 : 5;
?>
<?php /* ===== 1. Heading and alert messages ===== */ ?>
<h1 class="page-title">My Reservations</h1>
<p class="page-subtitle">You have <?= $reservedNow ?> of <?= (int) $maxReserved ?> items reserved. Collect them from the lab before the time shown.</p>

<?php foreach (['danger' => $error, 'success' => $success] as $type => $message): if (!$message) continue; ?>
    <div class="alert alert-<?= $type ?> alert-icon alert-dismissible fade show py-2 small" role="alert">
        <span><?= e($message) ?></span>
        <button type="button" class="btn-close small" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
<?php endforeach; ?>

<?php /* ===== 2. Filters: each one applies itself when changed (app.js) ===== */ ?>
<form action="<?= url('student/reservations') ?>" method="GET" class="row g-3 align-items-end mb-3 res-filters">
    <div class="col-sm-4 col-lg-3">
        <label for="res-status" class="form-label">Status</label>
        <select name="status" id="res-status" class="form-select" data-auto-submit>
            <option value="">All</option>
            <?php foreach ($statuses as $s): ?>
                <option value="<?= e($s) ?>" <?= $status === $s ? 'selected' : '' ?>><?= e($s) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="col-sm-4 col-lg-3">
        <label for="res-from" class="form-label">Reserved From</label>
        <input type="date" name="from" id="res-from" class="form-control" value="<?= e($from) ?>"
               max="<?= e($to ?: $today) ?>" data-auto-submit>
    </div>
    <div class="col-sm-4 col-lg-3">
        <label for="res-to" class="form-label">Reserved To</label>
        <input type="date" name="to" id="res-to" class="form-control" value="<?= e($to) ?>"
               min="<?= e($from) ?>" max="<?= e($today) ?>" data-auto-submit>
    </div>
    <?php if ($filtered): ?>
        <div class="col-auto"><a href="<?= url('student/reservations') ?>" class="btn btn-outline-secondary">Clear</a></div>
    <?php endif; ?>
</form>

<?php /* ===== 3. Reservations: reserved ones first ===== */ ?>
<div class="table-card mb-4">
    <table class="table align-middle mb-0">
        <thead>
            <tr><th>Equipment</th><th class="text-center">Qty</th><th>Reserved On</th><th>Collect By</th><th>Status</th><?php if ($hasAction): ?><th class="text-end">Action</th><?php endif; ?></tr>
        </thead>
        <tbody>
        <?php if (!$reservations): ?>
            <tr><td colspan="<?= $cols ?>" class="text-center text-muted py-4">
                <?php if ($filtered): ?>
                    No reservations match these filters. <a href="<?= url('student/reservations') ?>">Show all</a>.
                <?php else: ?>
                    You have no reservations yet. <a href="<?= url('student/home') ?>">Find equipment to reserve</a>.
                <?php endif; ?>
            </td></tr>
        <?php endif; ?>
        <?php foreach ($reservations as $r):
            $open = $r['status'] === 'Reserved';
            $qty  = (int) $r['qty'];
            // A collected reservation became a loan: the row opens it on My Loans
            $loanUrl = ($r['status'] === 'Collected' && !empty($r['loan_id'])) ? url('student/loans?loan=' . (int) $r['loan_id']) . '#focus-loan' : '';
        ?>
            <tr<?= $loanUrl ? ' class="row-link" data-href="' . e($loanUrl) . '" title="Open this loan on My Loans"' : '' ?>>
                <td>
                    <div class="fw-semibold"><?= e($r['name']) ?></div>
                    <div class="cell-sub"><?= e($r['equipment_code']) ?></div>
                </td>
                <td class="text-center"><?= $qty ?></td>
                <td><?= e(fmt_datetime($r['reserved_at'])) ?></td>
                <td class="<?= $open ? '' : 'text-muted' ?>"><?= e(fmt_collect_by($r['collect_by'])) ?></td>
                <td>
                    <span class="status-pill pill-res-<?= strtolower(e($r['status'])) ?>"><?= e($r['status']) ?></span>
                    <?php if ($loanUrl): ?><a href="<?= e($loanUrl) ?>" class="ms-2 view-loan-link" title="View loan" aria-label="View loan"><?= icon('eye') ?></a><?php endif; ?>
                </td>
                <?php if ($hasAction): ?><td class="text-end">
                    <?php if ($open): ?>
                        <button type="button" class="btn btn-outline-danger btn-sm px-3" data-bs-toggle="modal" data-bs-target="#cancelReservationModal"
                                data-id="<?= e($r['reservation_ids']) ?>" data-qty="<?= $qty ?>" data-name="<?= e($r['name'] . ' (' . $r['equipment_code'] . ')' . ($qty > 1 ? ' × ' . $qty : '')) ?>">Cancel</button>
                    <?php endif; ?>
                </td><?php endif; ?>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php
    $pagerPath  = 'student/reservations';
    $pagerQuery = ['status' => $status, 'from' => $from, 'to' => $to];
    require APP_ROOT . '/views/partials/pagination.php';
    ?>
</div>

<?php /* ===== 4. Cancel pop-up ===== */ ?>
<div class="modal fade js-fill-modal" id="cancelReservationModal" tabindex="-1" aria-labelledby="cancelReservationLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content modal-uniform">
            <form action="<?= url('student/reservations/cancel') ?>" method="POST">
                <?= csrf_field() ?>
                <input type="hidden" name="reservation_ids" data-fill="id" value="">
                <div class="modal-header">
                    <h2 class="modal-title h5" id="cancelReservationLabel">Cancel Reservation</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p class="modal-lead mb-3">Are you sure you want to cancel this reservation?</p>
                    <dl class="row modal-details mb-0">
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
                    <p class="mb-0 mt-3 text-muted">The cancelled units will be available to other students.</p>
                </div>
                <div class="modal-footer">
                    <button type="submit" class="btn btn-danger px-4" data-submit-once>Confirm</button>
                    <button type="button" class="btn btn-outline-secondary px-4" data-bs-dismiss="modal">Close</button>
                </div>
            </form>
        </div>
    </div>
</div>
