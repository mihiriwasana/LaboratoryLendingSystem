<?php
/**
 * MANAGE BORROWERS view (shown by BorrowerController::index), inside layouts/staff.php.
 *
 * Sections, top to bottom:
 *   1. Heading + alert messages
 *   2. Search box + "Register Borrower" button
 *   3. Borrower table (Edit / History)
 *   4. Register / Edit borrower pop-up
 *   5. Delete confirm pop-up
 */
$isEdit = $form['id'] > 0;
$err = $form['errors'];
?>
<?php /* ===== 1. Heading + alert messages ===== */ ?>
<h1 class="page-title">Manage Borrowers</h1>
<p class="page-subtitle">Register and update students and staff who borrow equipment</p>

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

<?php /* ===== 2. Search box + Register button ===== */ ?>
<div class="d-flex flex-wrap gap-2 justify-content-between mb-3">
        <form action="<?= url('staff/borrowers') ?>" method="GET" class="d-flex gap-2 flex-grow-1" style="max-width: 560px;">
        <input type="search" name="q" class="form-control" data-auto-search
               placeholder="Search by name or student/staff ID" autocomplete="off"
               value="<?= e($search) ?>" aria-label="Search borrowers">
        <?php if ($search !== ''): ?>
            <a href="<?= url('staff/borrowers') ?>" class="btn btn-outline-secondary px-4 d-flex align-items-center">Reset</a>
        <?php endif; ?>
    </form>

    <button type="button" class="btn btn-brand px-4" data-bs-toggle="modal" data-bs-target="#borrowerModal" data-mode="add">+ Register Borrower</button>
</div>

<?php /* ===== 3. Borrower table ===== */ ?>
<div class="table-card mb-4">
    <table id="borrower-table" class="table table-hover align-middle mb-0">
        <thead>
            <tr><th>Student/Staff ID</th><th>Full Name</th><th>Email</th><th>Contact Number</th><th>Actions</th></tr>
        </thead>
        <tbody>
        <?php if (!$borrowers): ?>
            <tr><td colspan="5" class="text-center text-muted py-4">
                <?= $search !== '' ? 'No borrowers match your search.' : 'No borrowers yet. Click "Register Borrower" to add one.' ?>
            </td></tr>
        <?php endif; ?>
        <?php foreach ($borrowers as $b): ?>
            <tr>
                <td><?= e($b['student_staff_id']) ?></td>
                <td><?= e($b['full_name']) ?></td>
                <td><?= e($b['email']) ?></td>
                <td><?= e($b['contact_number'])?> </td>
                <td>
                    <div class="d-flex flex-wrap gap-3 align-items-center">
                        <button type="button" class="btn btn-link p-0" data-bs-toggle="modal" data-bs-target="#borrowerModal" data-mode="edit"
                                data-id="<?= (int) $b['borrower_id'] ?>"
                                data-student-id="<?= e($b['student_staff_id']) ?>"
                                data-name="<?= e($b['full_name']) ?>"
                                data-email="<?= e($b['email']) ?>"
                                data-contact="<?= e((string) $b['contact_number']) ?>"
                                data-registered-by="<?= e($b['registered_by_name'] ?? '') ?>"
                                title="Edit" aria-label="Edit"><?= icon('pencil') ?></button>
                        <?php /* History opens the Borrower History page (UC12) */ ?>
                        <a class="btn btn-link p-0" href="<?=url ('staff/history?borrower='.(int) $b['borrower_id']) ?>" title="History" aria-label="History"><?= icon('history') ?></a>
                        <?php /* Delete opens the confirm pop-up below; the server refuses borrowers who have loan records */ ?>
                        <button type="button" class="btn btn-link btn-delete p-0" data-bs-toggle="modal" data-bs-target="#deleteBorrowerModal"
                                data-id="<?= (int) $b['borrower_id'] ?>"
                                data-name="<?= e($b['full_name'] . ' (' . $b['student_staff_id'] . ')') ?>"
                                title="Delete" aria-label="Delete"><?= icon('trash') ?></button>
                    </div>
                </td>
            </tr>
        <?php endforeach; ?>
      
        </tbody>
    </table>
    <?php
    // Page numbers under the table (shared pager, see views/partials/pagination.php)
    $pagerPath  = 'staff/borrowers';
    $pagerQuery = ['q' => $search];
    require APP_ROOT . '/views/partials/pagination.php';
    ?>

</div>

<?php /* ===== 4. Register / Edit borrower pop-up. Opened by the Register button and the Edit icons (filled in by app.js);
        it also opens by itself, with the typed values and error messages, when a save fails validation. ===== */ ?>
<div class="modal fade" id="borrowerModal" tabindex="-1" aria-labelledby="borrower-modal-title" aria-hidden="true"
     data-open="<?= $form['open'] ? '1' : '0' ?>" data-edit="<?= $isEdit ? '1' : '0' ?>">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <form class="modal-content modal-uniform needs-validation" action="<?= url('staff/borrowers/save') ?>" method="POST" novalidate>
            <?= csrf_field() ?>
            <input type="hidden" name="borrower_id" id="borrower-id" value="<?= (int) $form['id'] ?>">

            <div class="modal-header">
                <h2 class="modal-title h5" id="borrower-modal-title"><?= $isEdit ? 'Edit Borrower' : 'Register Borrower' ?></h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label for="student_staff_id" class="form-label required">Student/Staff ID</label>
                        <input type="text" class="form-control <?= isset($err['student_id']) ? 'is-invalid' : '' ?>"
                               id="student_staff_id" name="student_staff_id" maxlength="20" required autocomplete="off"
                               value="<?= e($form['student_id']) ?>">
                        <div class="invalid-feedback field-error">
                            <?= e($err['student_id'] ?? 'Please enter the student/staff ID.') ?>
                        </div>
                    </div>

                    <div class="col-md-6">
                        <label for="full_name" class="form-label required">Full Name</label>
                        <input type="text" class="form-control <?= isset($err['name']) ? 'is-invalid' : '' ?>"
                               id="full_name" name="full_name" maxlength="100" required placeholder="Enter full name" autocomplete="off"
                               value="<?= e($form['name']) ?>">
                        <div class="invalid-feedback field-error">
                            <?= e($err['name'] ?? 'Please enter the full name.') ?>
                        </div>
                    </div>

                    <div class="col-md-6">
                        <label for="email" class="form-label required">Email address</label>
                        <input type="email" class="form-control <?= isset($err['email']) ? 'is-invalid' : '' ?>"
                               id="email" name="email" maxlength="150" required placeholder="name@university.lk" autocomplete="off"
                               value="<?= e($form['email']) ?>">
                        <div class="invalid-feedback field-error">
                            <?= e($err['email'] ?? 'Please enter a valid email address.') ?>
                        </div>
                    </div>

                    <div class="col-md-6">
                        <label for="contact_number" class="form-label required">Contact Number</label>
                        <input type="text" class="form-control <?= isset($err['contact']) ? 'is-invalid' : '' ?>"
                               id="contact_number" name="contact_number" maxlength="12" required pattern="(0[0-9]{9}|\+94[0-9]{9})" placeholder="e.g. 0711234567" autocomplete="off"
                               value="<?= e($form['contact']) ?>">
                        <div class="invalid-feedback field-error">
                            <?= e($err['contact'] ?? 'Enter a valid contact number, e.g. 0771234567.') ?>
                        </div>
                    </div>

                    <?php /* Who registered this borrower (read-only; only when editing; "Not recorded" for older rows) */ ?>
                    <div class="col-md-6 <?= $isEdit ? '' : 'd-none' ?>" id="borrower-registered-wrap">
                        <label for="registered_by" class="form-label">Registered By</label>
                        <input type="text" class="form-control" id="registered_by" disabled
                               value="<?= e(($form['registered_by'] ?? '') !== '' ? $form['registered_by'] : 'Not recorded') ?>">
                    </div>
                </div>
            </div>

            <div class="modal-footer">
                <button type="submit" class="btn btn-brand px-4">Save</button>
                <button type="button" class="btn btn-outline-secondary px-4" data-bs-dismiss="modal">Cancel</button>
            </div>
        </form>
    </div>
</div>

<?php /* ===== 5. Delete confirm pop-up (filled in by app.js) ===== */ ?>
<div class="modal fade" id="deleteBorrowerModal" tabindex="-1" aria-labelledby="deleteBorrowerLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content modal-uniform">
            <form action="<?= url('staff/borrowers/delete') ?>" method="POST">
                <?= csrf_field() ?>
                <input type="hidden" name="borrower_id" id="delete-borrower-id" value="">
                <div class="modal-header">
                    <h2 class="modal-title h5" id="deleteBorrowerLabel">Delete Borrower</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p class="modal-lead mb-0">Are you sure you want to delete this borrower?</p>
                </div>
                <div class="modal-footer">
                    <button type="submit" class="btn btn-danger px-4" id="delete-borrower-submit">Delete</button>
                    <button type="button" class="btn btn-outline-secondary px-4" data-bs-dismiss="modal">Cancel</button>
                </div>
            </form>
        </div>
    </div>
</div>
