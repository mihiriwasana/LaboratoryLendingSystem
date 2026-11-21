<?php
/**
 * MANAGE EQUIPMENT view (shown by EquipmentController::index), inside layouts/staff.php.
 *
 * Sections, top to bottom:
 *   1. Heading + alert messages
 *   2. Filters (category, availability, search) + "Register Equipment" button
 *   3. Equipment table (Edit / View Loan)
 *   4. Register / Edit equipment pop-up
 *   5. Loan Details pop-up (modal) for items on loan
 */
$isEdit = $form['id'] > 0;
$err = $form['errors'];
?>
<?php /* ===== 1. Heading + alert messages ===== */ ?>
<h1 class="page-title">Manage Laboratory Equipment</h1>
<p class="page-subtitle">Availability is updated by the system when items are issued or returned</p>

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
            <option value="Overdue" <?= $availability === 'Overdue' ? 'selected' : '' ?>>Overdue</option>
        </select>
    </form>
    <button type="button" class="btn btn-brand px-4" data-bs-toggle="modal" data-bs-target="#equipmentModal" data-mode="add">+ Register Equipment</button>
</div>

<?php /* ===== 3. Equipment table ===== */ ?>
<div class="table-card mb-4">
    <table id="equipment-table" class="table table-hover align-middle mb-0">
        <thead>
            <tr><th>Code</th><th>Name</th><th>Category</th><th>Condition</th><th>Availability</th>
                <th>Current Holder</th><th>Loan Days</th><th>Actions</th></tr>
        </thead>
        <tbody>
        <?php if (!$items): ?>
            <tr><td colspan="8" class="text-center text-muted py-4">
                <?= ($q !== '' || $category !== '' || $availability !== '')
                    ? 'No equipment matches your search or filters.'
                    : 'No equipment yet. Click "Register Equipment" to add one.' ?>
            </td></tr>
        <?php endif; ?>
        <?php foreach ($items as $i): $onLoan = $i['availability_status'] === 'OnLoan'; ?>
            <tr>
                <td><?= e($i['equipment_code']) ?></td>
                <td><?= e($i['name']) ?></td>
                <td><?= e($i['category']) ?></td>
                <td><?= e($i['condition_status']) ?></td>
                <td>
                    <span class="status-pill <?= $onLoan ? 'pill-onloan' : 'pill-available' ?>">
                        <?= $onLoan ? 'On Loan' : 'Available' ?>
                    </span>
                </td>
                <td><?= $onLoan && $i['holder_name'] ? e($i['holder_name']) : '' ?></td>
                <td><?= (int) $i['default_loan_days'] ?></td>
                <td>
                    <div class="d-flex flex-wrap gap-3 align-items-center">
                        <button type="button" class="btn btn-link p-0" data-bs-toggle="modal" data-bs-target="#equipmentModal" data-mode="edit"
                                data-id="<?= (int) $i['equipment_id'] ?>"
                                data-code="<?= e($i['equipment_code']) ?>"
                                data-name="<?= e($i['name']) ?>"
                                data-category="<?= e($i['category']) ?>"
                                data-condition="<?= e($i['condition_status']) ?>"
                                data-days="<?= (int) $i['default_loan_days'] ?>"
                                data-availability="<?= e($i['availability_status']) ?>"
                                data-registered-by="<?= e($i['registered_by_name'] ?? '') ?>"
                                title="Edit" aria-label="Edit"><?= icon('pencil') ?></button>
                        <?php /* Delete opens the confirm pop-up below; the server refuses items that have loan records */ ?>
                        <button type="button" class="btn btn-link btn-delete p-0" data-bs-toggle="modal" data-bs-target="#deleteModal"
                                data-id="<?= (int) $i['equipment_id'] ?>"
                                data-name="<?= e($i['name'] . ' (' . $i['equipment_code'] . ')') ?>"
                                title="Delete" aria-label="Delete"><?= icon('trash') ?></button>
                        <?php if ($onLoan && $i['holder_name']): ?>
                            <button type="button" class="btn btn-link p-0" data-bs-toggle="modal" data-bs-target="#loanModal"
                                    data-equipment="<?= e($i['name'] . ' (' . $i['equipment_code'] . ')') ?>"
                                    data-holder="<?= e($i['holder_name'] . ' (' . $i['holder_id'] . ')') ?>"
                                    data-issued="<?= e(fmt_date_time($i['issue_date'])) ?>"
                                    data-due="<?= e(fmt_due($i['due_date'], $i['issue_date'])) ?>"
                                    data-status="<?= e($i['loan_status']) ?>"
                                    data-loan-url="<?= e(url('staff/loan?id=' . (int) $i['loan_id'])) ?>" title="View Loan" aria-label="View Loan"><?= icon('eye') ?></button>                        <?php endif; ?>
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
            <input type="hidden" name="availability" id="equipment-availability" value="<?= e($form['availability']) ?>">

            <div class="modal-header">
                <h2 class="modal-title h5" id="equipment-modal-title"><?= $isEdit ? 'Edit Equipment' : 'Register Equipment' ?></h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <div class="modal-body">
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

                    <div class="col-md-6">
                        <label for="default_loan_days" class="form-label required">Default Loan Period (days)</label>
                        <input type="number" class="form-control <?= isset($err['days']) ? 'is-invalid' : '' ?>"
                               id="default_loan_days" name="default_loan_days" min="1" max="365" step="1" required
                               value="<?= e($form['days']) ?>">
                        <div class="invalid-feedback field-error">
                            <?= e($err['days'] ?? 'Enter the loan period as a whole number of days (1-365).') ?>
                        </div>
                    </div>

                    <?php /* Availability is read-only and only shown when editing (a new item always starts as Available) */ ?>
                    <div class="col-md-6 <?= $isEdit ? '' : 'd-none' ?>" id="equipment-availability-wrap">
                        <label for="availability_view" class="form-label">Availability (set by the system)</label>
                        <input type="text" class="form-control" id="availability_view" disabled
                               value="<?= $form['availability'] === 'OnLoan' ? 'On Loan' : 'Available' ?>">
                    </div>

                    <?php /* Who registered this item (read-only; only when editing; "Not recorded" for older rows) */ ?>
                    <div class="col-md-6 <?= $isEdit ? '' : 'd-none' ?>" id="equipment-registered-wrap">
                        <label for="registered_by" class="form-label">Registered By</label>
                        <input type="text" class="form-control" id="registered_by" disabled
                               value="<?= e(($form['registered_by'] ?? '') !== '' ? $form['registered_by'] : 'Not recorded') ?>">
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

<?php /* ===== 5. Loan Details pop-up (filled in by app.js) ===== */ ?>
<div class="modal fade" id="loanModal" tabindex="-1" aria-labelledby="loanModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title h5" id="loanModalLabel">Loan Details</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <dl class="row mb-0">
                    <dt class="col-sm-4">Equipment</dt><dd class="col-sm-8" id="loan-equipment"></dd>
                    <dt class="col-sm-4">Borrower</dt><dd class="col-sm-8" id="loan-holder"></dd>
                    <dt class="col-sm-4">Issued on</dt><dd class="col-sm-8" id="loan-issued"></dd>
                    <dt class="col-sm-4">Due date</dt><dd class="col-sm-8" id="loan-due"></dd>
                    <dt class="col-sm-4">Loan status</dt><dd class="col-sm-8 mb-0" id="loan-status"></dd>
                </dl>
            </div>
            <div class="modal-footer">
                <?php /* Opens the full Loan Details page (return / renew); the link is set by app.js */ ?>
                <a id="loan-open" href="#" class="btn btn-brand px-4">Open Loan Details</a>
                <button type="button" class="btn btn-outline-secondary px-4" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>
