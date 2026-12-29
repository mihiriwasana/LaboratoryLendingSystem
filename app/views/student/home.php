<?php
/**
 * STUDENT EQUIPMENT page (StudentAuthController::home), inside layouts/student.php.
 * Sections: 1. heading and alerts  2. search and filters  3. equipment table (Reserve button)  4. rules pop-up  5. Reserve pop-up
 */
?>
<?php /* ===== 1. Heading (with a link to the rules pop-up) and alert messages ===== */ ?>
<h1 class="page-title">Laboratory Equipment</h1>
<p class="page-subtitle">Search for an item and reserve it online, then collect it from the lab
    <span class="text-nowrap">&middot; <a href="#" data-bs-toggle="modal" data-bs-target="#rulesModal">How reservations work</a></span></p>

<?php foreach (['danger' => $error, 'success' => $success] as $type => $message): if (!$message) continue; ?>
    <div class="alert alert-<?= $type ?> alert-icon alert-dismissible fade show py-2 small" role="alert">
        <span><?= e($message) ?></span>
        <button type="button" class="btn-close small" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
<?php endforeach; ?>

<?php /* At the limit: say so before the student tries, and point to My Reservations */ ?>
<?php if ((int) $reservedNow >= (int) $maxReserved): ?>
    <div class="alert alert-warning alert-icon py-2 small" role="alert">
        <span>You have reached the limit of <?= (int) $maxReserved ?> reserved items. To reserve something else, cancel a reservation in
            <a href="<?= url('student/reservations') ?>" class="alert-link">My Reservations</a> or collect your items from the lab.</span>
    </div>
<?php endif; ?>

<?php /* ===== 2. Search and filters (the drop-downs apply themselves; see app.js) ===== */ ?>
<form action="<?= url('student/home') ?>" method="GET" class="d-flex flex-wrap gap-2 mb-3" style="max-width: 760px;">
    <input type="search" name="q" class="form-control w-auto flex-grow-1" placeholder="Search by code or name" data-auto-search
           autocomplete="off" value="<?= e($q) ?>" aria-label="Search equipment">
    <select name="category" class="form-select w-auto" data-auto-submit aria-label="Filter by category">
        <option value="">All categories</option>
        <?php foreach ($categories as $c): ?>
            <option value="<?= e($c) ?>" <?= $category === $c ? 'selected' : '' ?>><?= e($c) ?></option>
        <?php endforeach; ?>
    </select>
</form>

<?php /* ===== 3. Equipment table: items with free units, how many are free, and a Reserve button ===== */ ?>
<div class="table-card mb-4">
    <table class="table table-hover align-middle mb-0">
        <thead>
            <tr><th>Equipment</th><th>Category</th><th>Condition</th><th>Loan Period</th><th class="text-center">Available</th><th class="text-end">Action</th></tr>
        </thead>
        <tbody>
        <?php if (!$items): ?>
            <tr><td colspan="6" class="text-center text-muted py-4">No available equipment found.</td></tr>
        <?php endif; ?>
        <?php
        // Most units a student can choose for one item: its free units, but no more than the reservations they have left
        $reservedNow = (int) $reservedNow;
        $left = max(1, (int) $maxReserved - $reservedNow);
        $items_word = fn(int $n) => $n === 1 ? '1 item' : $n . ' items';
        foreach ($items as $i):
            $free = (int) $i['available_qty'];
            $canTake = min($free, $left);
            // Explain which limit sets the number: the 3-item rule, the free units, or neither
            if ($reservedNow > 0 && $left <= $free) {
                $maxText = 'You already have ' . $items_word($reservedNow) . ' reserved, so you can reserve ' . $left . ' more.';
            } elseif ($free < (int) $maxReserved) {
                $maxText = $free === 1 ? 'Only 1 unit of this item is available.' : 'Only ' . $free . ' units of this item are available.';
            } else {
                $maxText = 'You can reserve up to ' . $canTake . ' units of this item.';
            } ?>
            <tr>
                <td>
                    <div class="fw-semibold"><?= e($i['name']) ?></div>
                    <div class="cell-sub"><?= e($i['equipment_code']) ?></div>
                </td>
                <td><?= e($i['category']) ?></td>
                <td><?= e($i['condition_status']) ?></td>
                <td><?= (int) $i['default_loan_days'] ?> <?= (int) $i['default_loan_days'] === 1 ? 'day' : 'days' ?></td>
                <td class="text-center"><?= (int) $i['available_qty'] ?></td>
                <td class="text-end">
                    <?php if ($reservedNow >= (int) $maxReserved): ?>
                        <span class="d-inline-block" tabindex="0" title="You have reached the limit of <?= (int) $maxReserved ?> reserved items.">
                            <button type="button" class="btn btn-soft btn-sm px-3" disabled>Reserve</button>
                        </span>
                    <?php else: ?>
                    <button type="button" class="btn btn-soft btn-sm px-3" data-bs-toggle="modal" data-bs-target="#reserveModal"
                            data-id="<?= (int) $i['equipment_id'] ?>" data-name="<?= e($i['name'] . ' (' . $i['equipment_code'] . ')') ?>"
                            data-max="<?= $canTake ?>" data-max-text="<?= e($maxText) ?>">Reserve</button>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php
    $pagerPath  = 'student/home';
    $pagerQuery = ['q' => $q, 'category' => $category];
    require APP_ROOT . '/views/partials/pagination.php';
    ?>
</div>

<?php /* ===== 4. Reservation rules pop-up (app.js shows it the first time on a browser; the "How reservations work" link opens it again) ===== */ ?>
<div class="modal fade" id="rulesModal" tabindex="-1" aria-labelledby="rulesModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content modal-uniform">
            <div class="modal-header">
                <h2 class="modal-title h5" id="rulesModalLabel">How Reservations Work</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="modal-lead mb-2">You can reserve up to <strong><?= (int) $maxReserved ?> items</strong>.</p>
                <p class="modal-lead mb-0">Collect them from the lab <strong>by 5:00 PM the next working day</strong>, or the reservation is cancelled.</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-brand px-4" data-bs-dismiss="modal">OK</button>
            </div>
        </div>
    </div>
</div>

<?php /* ===== 5. Reserve pop-up (app.js fills in the item; Confirm sends the form) ===== */ ?>
<div class="modal fade js-fill-modal" id="reserveModal" tabindex="-1" aria-labelledby="reserveModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content modal-uniform">
            <form action="<?= url('student/reserve') ?>" method="POST">
                <?= csrf_field() ?>
                <input type="hidden" name="equipment_id" data-fill="id" value="">
                <div class="modal-header">
                    <h2 class="modal-title h5" id="reserveModalLabel">Reserve Equipment</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p class="modal-lead mb-3">Are you sure you want to reserve this equipment?</p>
                    <dl class="row modal-details mb-3">
                        <dt class="col-sm-4">Equipment</dt><dd class="col-sm-8" data-fill="name"></dd>
                        <dt class="col-sm-4">Collect by</dt><dd class="col-sm-8 mb-0"><?= e(fmt_collect_by(Reservation::collectBy(date('Y-m-d H:i:s')))) ?></dd>
                    </dl>
                    <?php /* Quantity: - / + buttons around the number (app.js keeps it between 1 and the limit) */ ?>
                    <label for="reserve-qty" class="form-label">Quantity</label>
                    <div class="input-group qty-stepper">
                        <button type="button" class="btn btn-outline-secondary" data-qty-step="-1" aria-label="One less">&minus;</button>
                        <input type="number" class="form-control text-center" id="reserve-qty" name="quantity"
                               min="1" max="1" step="1" value="1" required data-fill-max="max">
                        <button type="button" class="btn btn-outline-secondary" data-qty-step="1" aria-label="One more">+</button>
                    </div>
                    <div class="form-text mb-3" data-fill="maxText"></div>
                    <p class="modal-lead mb-0">Please bring your student ID card when you collect the equipment.</p>
                </div>
                <div class="modal-footer">
                    <button type="submit" class="btn btn-brand px-4" data-submit-once>Confirm</button>
                    <button type="button" class="btn btn-outline-secondary px-4" data-bs-dismiss="modal">Cancel</button>
                </div>
            </form>
        </div>
    </div>
</div>
