<?php
/**
 * RESERVATIONS view (shown by ReservationController::index), inside layouts/staff.php.
 *
 * Sections, top to bottom:
 *   1. Heading + alert messages
 *   2. Search and status filter
 *   3. Reservations table (Issue / Cancel for reserved ones)
 *   4. Cancel pop-up
 */
$labels = ['Reserved' => 'Reserved', 'Collected' => 'Collected', 'Cancelled' => 'Cancelled', 'Expired' => 'Expired'];
?>
<?php /* ===== 1. Heading + alert messages ===== */ ?>
<h1 class="page-title">Reservations</h1>
<p class="page-subtitle">Equipment students reserved online. Issue opens Issue Equipment with all of that student's reserved items.</p>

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

<?php /* ===== 3. Reservations table ===== */ ?>
<div class="table-card mb-4">
    <table class="table align-middle mb-0">
        <thead>
            <tr><th>Student</th><th>Equipment</th><th class="text-center">Qty</th><th>Reserved On</th><th>Collect By</th><th>Status</th><th class="text-end">Actions</th></tr>
        </thead>
        <tbody>
        <?php if (!$reservations): ?>
            <tr><td colspan="7" class="text-center text-muted py-4">
                <?= $q !== '' ? 'No reservations match your search.' : ($status === 'Reserved' ? 'No reserved items to collect.' : 'No reservations found.') ?>
            </td></tr>
        <?php endif; ?>
        <?php foreach ($reservations as $r):
            // One line = one student + item + status + deadline; qty = how many units (reservation rows) it holds
            $open  = $r['status'] === 'Reserved';
            $qty   = (int) $r['qty'];
            $label = $r['name'] . ' (' . $r['equipment_code'] . ')' . ($qty > 1 ? ' × ' . $qty : '');
            $loanCodes = $r['loan_codes'] ? explode(',', $r['loan_codes']) : [];
            $loanIds   = $r['loan_ids'] ? explode(',', $r['loan_ids']) : [];
        ?>
            <tr>
                <td>
                    <div class="fw-semibold"><?= e($r['full_name']) ?></div>
                    <div class="cell-sub"><?= e($r['student_staff_id']) ?></div>
                </td>
                <td>
                    <div><?= e($r['name']) ?></div>
                    <div class="cell-sub"><?= e($r['equipment_code']) ?></div>
                </td>
                <td class="text-center"><?= $qty ?></td>
                <td><?= e(fmt_datetime($r['reserved_at'])) ?></td>
                <td class="<?= $open ? '' : 'text-muted' ?>"><?= e(fmt_collect_by($r['collect_by'])) ?></td>
                <td>
                    <span class="status-pill pill-res-<?= strtolower(e($r['status'])) ?>"><?= e($labels[$r['status']]) ?></span>
                    <?php if ($r['status'] === 'Collected' && $loanCodes): ?>
                        <?php /* Each collected unit became its own loan: one link per loan */ ?>
                        <div class="cell-sub">
                            <?php foreach ($loanCodes as $k => $code): ?><?= $k > 0 ? ', ' : '' ?><a href="<?= url('staff/loan?id=' . (int) ($loanIds[$k] ?? 0)) ?>"><?= e($code) ?></a><?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </td>
                <td class="text-end">
                    <?php if ($open): ?>
                        <div class="d-inline-flex gap-2 align-items-center">
                            <a href="<?= url('staff/issue-loan?borrower=' . (int) $r['borrower_id']) ?>" class="btn btn-soft btn-sm px-3">Issue</a>
                            <button type="button" class="btn btn-outline-danger btn-sm px-3" data-bs-toggle="modal" data-bs-target="#cancelReservationModal"
                                    data-id="<?= e($r['reservation_ids']) ?>"
                                    data-name="<?= e($label) ?>"
                                    data-student="<?= e($r['full_name']) ?>">Cancel</button>
                        </div>
                    <?php endif; ?>
                </td>
            </tr>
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
                    <p class="mb-0 text-muted">The reserved units will be available again.</p>
                </div>
                <div class="modal-footer">
                    <button type="submit" class="btn btn-danger px-4" data-submit-once>Confirm</button>
                    <button type="button" class="btn btn-outline-secondary px-4" data-bs-dismiss="modal">Close</button>
                </div>
            </form>
        </div>
    </div>
</div>
