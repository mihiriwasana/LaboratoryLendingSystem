<?php
/**
 * MANAGE EQUIPMENT view (shown by EquipmentController::index), inside layouts/staff.php.
 *
 * Sections, top to bottom:
 *   1. Heading + alert messages
 *   2. Filters (category, availability, search) + "Register Equipment" button
 *   3. Equipment table: quantity and unit counts (Edit / Delete / Who has it)
 *   4. Register / Edit equipment pop-up (Quantity and Damaged units)
 *   5. Who has it pop-up: the open loans and reservations of one item
 *   6. Delete confirm pop-up
 */
$isEdit = $form['id'] > 0;
$err = $form['errors'];
?>
<?php /* ===== 1. Heading + alert messages ===== */ ?>
<h1 class="page-title">Manage Laboratory Equipment</h1>
<p class="page-subtitle">Units on loan, reserved and available are worked out by the system when items are issued, reserved or returned</p>

<?php if ($error): ?>
    <div class="alert alert-danger alert-icon alert-dismissible fade show py-2 small" role="alert">
        <span><?= e($error) ?></span>
        <button type="button" class="btn-close small" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
<?php endif; ?>
<?php if ($success): ?>
    <div class="alert alert-success alert-icon alert-dismissible fade show py-2 small" data-auto-dismiss="5000" role="alert">
        <span><?= e($success) ?></span>
        <button type="button" class="btn-close small" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
<?php endif; ?>

<?php /* ===== 2. Filters + Register button (the two drop-downs apply themselves; see app.js) ===== */ ?>
<div class="d-flex flex-wrap gap-2 justify-content-between mb-3">
    <form action="<?= url('staff/equipment') ?>" method="GET" class="d-flex flex-wrap gap-2 flex-grow-1" style="max-width: 760px;">
        <input type="search" name="q" class="form-control w-auto flex-grow-1" placeholder="Search by code or name" data-auto-search
               autocomplete="off" value="<?= e($q) ?>" aria-label="Search equipment">
        <select name="category" class="form-select w-auto" data-auto-submit aria-label="Filter by category">
            <option value="">All categories</option>
            <?php foreach ($categories as $c): ?>
                <option value="<?= e($c) ?>" <?= $category === $c ? 'selected' : '' ?>><?= e($c) ?></option>
            <?php endforeach; ?>
        </select>
        <select name="availability" class="form-select w-auto" data-auto-submit aria-label="Filter by availability">
            <option value="">All availability</option>
            <option value="Available" <?= $availability === 'Available' ? 'selected' : '' ?>>Available</option>
            <option value="OnLoan" <?= $availability === 'OnLoan' ? 'selected' : '' ?>>On Loan</option>
            <option value="Reserved" <?= $availability === 'Reserved' ? 'selected' : '' ?>>Reserved</option>
            <option value="Overdue" <?= $availability === 'Overdue' ? 'selected' : '' ?>>Overdue</option>
            <option value="Damaged" <?= $availability === 'Damaged' ? 'selected' : '' ?>>Damaged</option>
        </select>
    </form>
    <button type="button" class="btn btn-brand px-4" data-bs-toggle="modal" data-bs-target="#equipmentModal" data-mode="add">+ Register Equipment</button>
</div>

<?php /* ===== 3. Equipment table ===== */ ?>
<div class="table-card mb-4">
    <table id="equipment-table" class="table table-hover align-middle mb-0">
        <thead>
            <tr><th>Code</th><th>Name</th><th>Category</th><th>Condition</th><th class="text-center">Quantity</th>
                <th>Availability</th><th>Loan Days</th><th>Actions</th></tr>
        </thead>
        <tbody>
        <?php if (!$items): ?>
            <tr><td colspan="8" class="text-center text-muted py-4">
                <?= ($q !== '' || $category !== '' || $availability !== '')
                    ? 'No equipment matches your search or filters.'
                    : 'No equipment yet. Click "Register Equipment" to add one.' ?>
            </td></tr>
        <?php endif; ?>
        <?php foreach ($items as $i):
            $id        = (int) $i['equipment_id'];
            $available = max(0, (int) $i['available_qty']);
            $onLoan    = (int) $i['on_loan_qty'];
            $overdue   = (int) $i['overdue_qty'];
            $reserved  = (int) $i['reserved_qty'];
            $damaged   = (int) $i['damaged_qty'];
            // Small line under the pill: the units that are out (only the parts that are not zero)
            // (values are numbers and fixed words, so they are safe to print; only the overdue part is shown in red)
            $out = [];
            if ($onLoan > 0)   { $out[] = $onLoan . ' on loan' . ($overdue > 0 ? ' <span class="text-danger">(' . $overdue . ' overdue)</span>' : ''); }
            if ($reserved > 0) { $out[] = $reserved . ' reserved'; }
            if ($damaged > 0)  { $out[] = $damaged . ' damaged'; }
            $itemHolders = $holders[$id] ?? [];
        ?>
            <tr>
                <td><?= e($i['equipment_code']) ?></td>
                <td><?= e($i['name']) ?></td>
                <td><?= e($i['category']) ?></td>
                <td><?= e($i['condition_status']) ?></td>
                <td class="text-center"><?= (int) $i['quantity'] ?></td>
                <td>
                    <span class="status-pill <?= $available > 0 ? 'pill-available' : 'pill-returned' ?>">
                        <?= $available > 0 ? $available . ' available' : 'Not available' ?>
                    </span>
                    <?php if ($out): ?>
                        <div class="cell-sub"><?= implode(' &middot; ', $out) ?>
                            <?php /* A damaged unit was fixed: one click puts it back into the free units */ ?>
                            <?php if ($damaged > 0): ?>
                                &middot; <button type="button" class="link-inline text-nowrap" data-bs-toggle="modal" data-bs-target="#repairModal"
                                        data-id="<?= $id ?>" data-name="<?= e($i['name'] . ' (' . $i['equipment_code'] . ')') ?>">Mark repaired</button>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </td>
                <td><?= (int) $i['default_loan_days'] ?></td>
                <td>
                    <div class="d-flex flex-wrap gap-3 align-items-center">
                        <button type="button" class="btn btn-link p-0" data-bs-toggle="modal" data-bs-target="#equipmentModal" data-mode="edit"
                                data-id="<?= $id ?>"
                                data-code="<?= e($i['equipment_code']) ?>"
                                data-name="<?= e($i['name']) ?>"
                                data-category="<?= e($i['category']) ?>"
                                data-quantity="<?= (int) $i['quantity'] ?>"
                                data-damaged="<?= $damaged ?>"
                                data-condition="<?= e($i['condition_status']) ?>"
                                data-days="<?= (int) $i['default_loan_days'] ?>"
                                data-in-use="<?= e(EquipmentController::usageText($i)) ?>"
                                data-registered-by="<?= e(equipment_registered($i)) ?>"
                                data-updated="<?= e(last_updated($i['updated_by_name'] ?? null, $i['updated_at'] ?? null)) ?>"
                                title="Edit" aria-label="Edit"><?= icon('pencil') ?></button>
                        <?php /* Delete opens the confirm pop-up below; the server refuses items that have loan records */ ?>
                        <button type="button" class="btn btn-link btn-delete p-0" data-bs-toggle="modal" data-bs-target="#deleteModal"
                                data-id="<?= $id ?>"
                                data-name="<?= e($i['name'] . ' (' . $i['equipment_code'] . ')') ?>"
                                title="Delete" aria-label="Delete"><?= icon('trash') ?></button>
                        <?php if ($itemHolders): ?>
                            <button type="button" class="btn btn-link p-0" data-bs-toggle="modal" data-bs-target="#holdersModal"
                                    data-equipment="<?= e($i['name'] . ' (' . $i['equipment_code'] . ')') ?>"
                                    data-template="holders-<?= $id ?>" title="Who has it" aria-label="Who has it"><?= icon('eye') ?></button>
                            <?php /* Rows for the "Who has it" pop-up (app.js copies them in when the eye is clicked) */ ?>
                            <template id="holders-<?= $id ?>">
                                <?php foreach ($itemHolders as $h): $isLoan = $h['kind'] === 'loan'; ?>
                                    <tr>
                                        <td>
                                            <div class="fw-semibold"><?= e($h['full_name']) ?></div>
                                            <div class="cell-sub"><?= e($h['student_staff_id']) ?></div>
                                        </td>
                                        <td>
                                            <?php if ($isLoan): ?>
                                                <span class="status-pill <?= $h['status'] === 'Overdue' ? 'pill-overdue' : 'pill-onloan' ?>"><?= $h['status'] === 'Overdue' ? 'Overdue' : 'On Loan' ?></span>
                                            <?php else: ?>
                                                <span class="status-pill pill-reserved">Reserved</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="small"><?= $isLoan ? 'Due ' . e(fmt_due($h['due_date'], $h['issue_date'])) : 'Collect by ' . e(fmt_collect_by($h['collect_by'])) ?></td>
                                        <td class="text-end">
                                            <?php if ($isLoan): ?>
                                                <a href="<?= e(url('staff/loan?id=' . (int) $h['loan_id'])) ?>"><?= e($h['loan_code'] ?: 'Open') ?></a>
                                            <?php else: ?>
                                                <a href="<?= e(url('staff/reservations?q=' . urlencode($h['student_staff_id']))) ?>">View</a>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </template>
                        <?php endif; ?>
                    </div>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php
    // Page numbers under the table (shared pager, see views/partials/pagination.php)
    $pagerPath  = 'staff/equipment';
    $pagerQuery = ['q' => $q, 'category' => $category, 'availability' => $availability];
    require APP_ROOT . '/views/partials/pagination.php';
    ?>

</div>

<?php /* ===== 4. Register / Edit equipment pop-up. Opened by the Register button and the Edit icons (filled in by app.js);
        it also opens by itself, with the typed values and messages, when a save fails validation or needs the duplicate confirmation. ===== */ ?>
<div class="modal fade" id="equipmentModal" tabindex="-1" aria-labelledby="equipment-modal-title" aria-hidden="true"
     data-open="<?= $form['open'] ? '1' : '0' ?>" data-edit="<?= $isEdit ? '1' : '0' ?>" data-next-code="<?= e($nextCode) ?>">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <form class="modal-content modal-uniform needs-validation" action="<?= url('staff/equipment/save') ?>" method="POST" novalidate>
            <?= csrf_field() ?>
            <input type="hidden" name="equipment_id" id="equipment-id" value="<?= (int) $form['id'] ?>">

            <div class="modal-header">
                <h2 class="modal-title h5" id="equipment-modal-title"><?= $isEdit ? 'Edit Equipment' : 'Register Equipment' ?></h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <div class="modal-body">
                <?php /* Section 1: what the item is (no heading: the pop-up title already says Edit / Register Equipment) */ ?>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label for="equipment_code" class="form-label required">Equipment Code</label>
                        <input type="text" class="form-control <?= isset($err['code']) ? 'is-invalid' : '' ?>"
                               id="equipment_code" name="equipment_code" maxlength="30" required placeholder="e.g. EQ-021"
                               value="<?= e($form['code']) ?>">
                        <div class="invalid-feedback field-error">
                            <?= e($err['code'] ?? 'Please enter the equipment code.') ?>
                        </div>
                    </div>

                    <div class="col-md-6">
                        <label for="name" class="form-label required">Name</label>
                        <input type="text" class="form-control <?= isset($err['name']) ? 'is-invalid' : '' ?>"
                               id="name" name="name" maxlength="100" required placeholder="Enter equipment name"
                               value="<?= e($form['name']) ?>">
                        <div class="invalid-feedback field-error">
                            <?= e($err['name'] ?? 'Please enter the equipment name.') ?>
                        </div>
                    </div>

                    <div class="col-md-6">
                        <label for="category" class="form-label required">Category</label>
                        <select class="form-select <?= isset($err['category']) ? 'is-invalid' : '' ?>" id="category" name="category" required>
                            <option value="">Select a category</option>
                            <?php foreach ($categories as $c): ?>
                                <option value="<?= e($c) ?>" <?= $form['category'] === $c ? 'selected' : '' ?>><?= e($c) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <div class="invalid-feedback field-error">
                            <?= e($err['category'] ?? 'Please select a category.') ?>
                        </div>
                    </div>

                    <div class="col-md-6">
                        <label for="condition_status" class="form-label required">Condition</label>
                        <select class="form-select <?= isset($err['condition']) ? 'is-invalid' : '' ?>" id="condition_status" name="condition_status" required>
                            <?php foreach ($conditions as $c): ?>
                                <option value="<?= e($c) ?>" <?= $form['condition'] === $c ? 'selected' : '' ?>><?= e($c) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <div class="invalid-feedback field-error">
                            <?= e($err['condition'] ?? 'Please select the condition.') ?>
                        </div>
                    </div>

                </div>

                <?php /* Section 2: units and loan period. Units: how many the lab owns, and how many of them are damaged (damaged units are never lent) */ ?>
                <div class="row g-3 mt-1">
                    <div class="col-md-4">
                        <label for="quantity" class="form-label required">Quantity (units)</label>
                        <input type="number" class="form-control <?= isset($err['quantity']) ? 'is-invalid' : '' ?>"
                               id="quantity" name="quantity" min="1" max="<?= (int) $maxQuantity ?>" step="1" required
                               value="<?= e($form['quantity']) ?>">
                        <div class="invalid-feedback field-error">
                            <?= e($err['quantity'] ?? 'Enter the quantity as a whole number (1-' . (int) $maxQuantity . ').') ?>
                        </div>
                    </div>

                    <div class="col-md-4">
                        <label for="damaged_qty" class="form-label">Damaged Units</label>
                        <input type="number" class="form-control <?= isset($err['damaged']) ? 'is-invalid' : '' ?>"
                               id="damaged_qty" name="damaged_qty" min="0" max="<?= (int) $maxQuantity ?>" step="1"
                               value="<?= e($form['damaged']) ?>">
                        <div class="invalid-feedback field-error">
                            <?= e($err['damaged'] ?? 'Enter the damaged units as a whole number (0 or more).') ?>
                        </div>
                    </div>

                    <div class="col-md-4">
                        <label for="default_loan_days" class="form-label required">Loan Period (days)</label>
                        <input type="number" class="form-control <?= isset($err['days']) ? 'is-invalid' : '' ?>"
                               id="default_loan_days" name="default_loan_days" min="1" max="365" step="1" required
                               value="<?= e($form['days']) ?>">
                        <div class="invalid-feedback field-error">
                            <?= e($err['days'] ?? 'Enter the loan period as a whole number of days (1-365).') ?>
                        </div>
                    </div>

                    <div class="col-12 mt-2">
                        <div class="form-text mt-0">Damaged units are not lent. When a unit is fixed, use <strong>Mark repaired</strong> in the list (or lower the damaged number).</div>
                    </div>
                </div>

                <?php /* Section 3 (only when editing): read-only record details. app.js shows or hides this whole block.
                        Units now: a new item starts with every undamaged unit available. Registered By / Last Updated By: "Name · date, time" (older items show the name only). */ ?>
                <div class="<?= $isEdit ? '' : 'd-none' ?>" id="equipment-registered-wrap">
                    <div class="row g-3 mt-1">
                        <div class="col-md-6" id="equipment-availability-wrap">
                            <label for="availability_view" class="form-label">Units Now (set by the system)</label>
                            <input type="text" class="form-control" id="availability_view" disabled value="<?= e($form['in_use'] ?? '') ?>">
                        </div>
                        <div class="col-md-6">
                            <label for="registered_by" class="form-label">Registered By</label>
                            <input type="text" class="form-control" id="registered_by" disabled
                                   value="<?= e(($form['registered_by'] ?? '') !== '' ? $form['registered_by'] : 'Not recorded') ?>">
                        </div>
                        <?php /* Who last edited this item (Edit or Mark repaired) and when */ ?>
                        <div class="col-md-6">
                            <label for="updated_by" class="form-label">Last Updated By</label>
                            <input type="text" class="form-control" id="updated_by" disabled
                                   value="<?= e($form['updated'] ?? 'No edits recorded') ?>">
                        </div>
                    </div>
                </div>

                <?php /* Soft duplicate warning: same name + category already registered. Saving again confirms it.
                        app.js removes this block whenever the pop-up is opened fresh from a button. */ ?>
                <?php if (!empty($form['warning'])): ?>
                    <div id="equipment-warning">
                        <div class="alert alert-warning alert-icon py-2 small mt-4 mb-0" role="alert">
                            <span><?= e($form['warning']) ?></span>
                        </div>
                        <input type="hidden" name="confirm_duplicate" value="<?= e($form['confirm_key']) ?>">
                    </div>
                <?php endif; ?>
            </div>

            <div class="modal-footer">
                <button type="submit" class="btn btn-brand px-4" id="equipment-submit"><?= !empty($form['warning']) ? 'Register Anyway' : 'Save' ?></button>
                <button type="button" class="btn btn-outline-secondary px-4" data-bs-dismiss="modal">Cancel</button>
            </div>
        </form>
    </div>
</div>

<?php /* ===== 6. Delete confirm pop-up (filled in by app.js) ===== */ ?>
<div class="modal fade" id="deleteModal" tabindex="-1" aria-labelledby="deleteModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content modal-uniform">
            <form action="<?= url('staff/equipment/delete') ?>" method="POST">
                <?= csrf_field() ?>
                <input type="hidden" name="equipment_id" id="delete-equipment-id" value="">
                <div class="modal-header">
                    <h2 class="modal-title h5" id="deleteModalLabel">Delete Equipment</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p class="modal-lead mb-0">Are you sure you want to delete this equipment item?</p>
                </div>
                <div class="modal-footer">
                    <button type="submit" class="btn btn-danger px-4" id="delete-submit">Delete</button>
                    <button type="button" class="btn btn-outline-secondary px-4" data-bs-dismiss="modal">Cancel</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php /* ===== 6b. Mark repaired pop-up (app.js fills in the item) ===== */ ?>
<div class="modal fade js-fill-modal" id="repairModal" tabindex="-1" aria-labelledby="repairModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content modal-uniform">
            <form action="<?= url('staff/equipment/repaired') ?>" method="POST">
                <?= csrf_field() ?>
                <input type="hidden" name="equipment_id" data-fill="id" value="">
                <div class="modal-header">
                    <h2 class="modal-title h5" id="repairModalLabel">Mark as Repaired</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p class="modal-lead mb-2">Mark one damaged unit of <strong data-fill="name"></strong> as repaired?</p>
                    <p class="mb-0 text-muted">It will be available to lend again.</p>
                </div>
                <div class="modal-footer">
                    <button type="submit" class="btn btn-brand px-4" data-submit-once>Confirm</button>
                    <button type="button" class="btn btn-outline-secondary px-4" data-bs-dismiss="modal">Cancel</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php /* ===== 5. Who has it pop-up: every open loan and reservation of the clicked item (app.js copies in the rows) ===== */ ?>
<div class="modal fade" id="holdersModal" tabindex="-1" aria-labelledby="holdersModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content modal-uniform">
            <div class="modal-header">
                <h2 class="modal-title h5" id="holdersModalLabel">Who Has It</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="modal-lead mb-3" id="holders-equipment"></p>
                <div class="table-card">
                    <table class="table align-middle mb-0">
                        <thead><tr><th>Borrower</th><th>Status</th><th>Date</th><th class="text-end">Loan</th></tr></thead>
                        <tbody id="holders-body"></tbody>
                    </table>
                </div>
                <p class="form-text mb-0 mt-2">Open a loan to return or renew that unit.</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary px-4" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>
