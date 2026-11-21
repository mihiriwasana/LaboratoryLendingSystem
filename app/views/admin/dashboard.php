<?php
/**
 * ADMIN PAGE view (shown by AdminController::dashboard), inside layouts/admin.php.
 *
 * Sections, top to bottom:
 *   1. Page heading + alert messages
 *   2. Summary cards (Total / Active / Inactive)
 *   3. Search box + "Add User" button
 *   4. User table (Edit, Deactivate/Activate, Reset Password)
 *   5. Add / Edit user pop-up (modal)
 *   6. Reset Password pop-up (modal)
 */
$isEdit = $form['id'] > 0;
$err = $form['errors'];
?>
<?php /* ===== 1. Page heading + alert messages ===== */ ?>
<h1 class="page-title">User Management</h1>
<p class="page-subtitle">Manage Laboratory Staff accounts</p>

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

<?php /* ===== 2. Summary cards ===== */ ?>
<div class="row g-3 mb-4">
    <div class="col-md-4"><div class="stat-card stat-total">
        <div class="stat-label">Total Users</div><div class="stat-value"><?= $counts['total'] ?></div>
    </div></div>
    <div class="col-md-4"><div class="stat-card stat-active">
        <div class="stat-label">Active</div><div class="stat-value"><?= $counts['active'] ?></div>
    </div></div>
    <div class="col-md-4"><div class="stat-card stat-inactive">
        <div class="stat-label">Inactive</div><div class="stat-value"><?= $counts['inactive'] ?></div>
    </div></div>
</div>

<?php /* ===== 3. Search box + Add button ===== */ ?>
<div class="d-flex flex-wrap gap-2 justify-content-between mb-3">
    <form action="<?= url('admin/dashboard') ?>" method="GET" class="d-flex gap-2 flex-grow-1" style="max-width: 560px;">
        <input type="search" id="staff-search" name="q" class="form-control" placeholder="Search by name or email"
              autocomplete="off" value="<?= e($search) ?>" aria-label="Search users">
        <button type="submit" class="btn btn-outline-secondary px-5">Search</button>
    </form>
    <button type="button" class="btn btn-brand px-4" data-bs-toggle="modal" data-bs-target="#staffModal" data-mode="add">+ Add User</button>
</div>

<?php /* ===== 4. Staff table ===== */ ?>
<div class="table-card mb-4">
    <table id ="staff-table" class="table table-hover align-middle mb-0">
        <thead>
            <tr><th>Full Name</th><th>Email</th><th>User Role</th><th>Status</th><th>Actions</th></tr>
        </thead>
        <tbody>
        <?php if (!$accounts): ?>
            <tr><td colspan="5" class="text-center text-muted py-4">
                <?= $search !== '' ? 'No user accounts match your search.' : 'No user accounts yet. Click "Add User" to create one.' ?>
            </td></tr>
        <?php endif; ?>
        <?php foreach ($accounts as $s): ?>
            <tr data-search="<?= e(strtolower($s['full_name'] . ' ' . $s['email'])) ?>">
                <td><?= e($s['full_name']) ?></td>
                <td><?= e($s['email']) ?></td>
                <td><?= $s['role'] === User::ROLE_ADMIN ? 'Administrator' : 'Laboratory Staff' ?></td>
                <td>
                    <?php /* Status toggle: green = Active, grey = Inactive. Clicking it opens the confirm pop-up; the switch only changes once the change is confirmed and saved. */ ?>
                    <div class="d-flex align-items-center gap-2">
                        <button type="button" class="status-switch <?= $s['is_active'] ? 'is-on' : '' ?>" role="switch"
                                aria-checked="<?= $s['is_active'] ? 'true' : 'false' ?>"
                                data-bs-toggle="modal" data-bs-target="#statusModal"
                                data-user-id="<?= (int) $s['user_id'] ?>"
                                data-user-name="<?= e($s['full_name']) ?>"
                                data-active="<?= $s['is_active'] ? '1' : '0' ?>"
                                title="<?= $s['is_active'] ? 'Click to deactivate' : 'Click to activate' ?>"
                                aria-label="<?= e($s['full_name']) ?>: <?= $s['is_active'] ? 'Active' : 'Inactive' ?>. Click to change."></button>
                        <span class="status-switch-label <?= $s['is_active'] ? 'text-active' : 'text-inactive' ?>"><?= $s['is_active'] ? 'Active' : 'Inactive' ?></span>
                    </div>
                </td>
                <td>
                    <div class="d-flex flex-wrap gap-3 align-items-center">
                        <button type="button" class="btn btn-link p-0" data-bs-toggle="modal" data-bs-target="#staffModal"
                                data-mode="edit"
                                data-user-id="<?= (int) $s['user_id'] ?>"
                                data-user-name="<?= e($s['full_name']) ?>"
                                data-user-email="<?= e($s['email']) ?>" title="Edit" aria-label="Edit"><?= icon('pencil') ?></button>

                        <button type="button" class="btn btn-link p-0 " data-bs-toggle="modal"
                                data-bs-target="#resetModal"
                                data-user-id="<?= (int) $s['user_id'] ?>"
                                data-user-name="<?= e($s['full_name']) ?>" title="Reset Password" aria-label="Reset Password"><?= icon('key') ?></button>
                    </div>
                </td>
            </tr>
        <?php endforeach; ?>
        <tr id="no-match-row" hidden>
            <td colspan="5" class="text-center text-muted py-4">No user accounts match your search.</td>
        </tr>
        </tbody>
    </table>
</div>

<?php /* ===== 5. Add / Edit user pop-up. Opened by the Add button and the Edit icons (filled in by app.js);
        it also opens by itself, with the typed values and error messages, when a save fails validation. ===== */ ?>
<div class="modal fade" id="staffModal" tabindex="-1" aria-labelledby="staff-modal-title" aria-hidden="true"
     data-open="<?= $form['open'] ? '1' : '0' ?>" data-edit="<?= $isEdit ? '1' : '0' ?>">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <form class="modal-content modal-uniform needs-validation" action="<?= url('admin/staff/save') ?>" method="POST" novalidate>
            <?= csrf_field() ?>
            <input type="hidden" name="user_id" id="staff-user-id" value="<?= (int) $form['id'] ?>">

            <div class="modal-header">
                <h2 class="modal-title h5" id="staff-modal-title"><?= $isEdit ? 'Edit User Account' : 'Add User Account' ?></h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label for="full_name" class="form-label required">Full Name</label>
                        <input type="text" class="form-control <?= isset($err['full_name']) ? 'is-invalid' : '' ?>"
                               id="full_name" name="full_name" maxlength="100" required
                               value="<?= e($form['name']) ?>">
                        <div class="invalid-feedback field-error">
                            <?= e($err['full_name'] ?? 'Please enter the full name.') ?>
                        </div>
                    </div>

                    <div class="col-md-6">
                        <label for="email" class="form-label required">Email address</label>
                        <input type="email" class="form-control <?= isset($err['email']) ? 'is-invalid' : '' ?>"
                               id="email" name="email" maxlength="150" required
                               value="<?= e($form['email']) ?>">
                        <div class="invalid-feedback field-error">
                            <?= e($err['email'] ?? 'Please enter a valid email address.') ?>
                        </div>
                    </div>

                    <?php /* Role: chosen when adding only (hidden and switched off when editing; an account keeps its role) */ ?>
                    <div class="col-md-6 <?= $isEdit ? 'd-none' : '' ?>" id="staff-role-wrap">
                        <label for="role" class="form-label required">User Role</label>
                        <select class="form-select <?= isset($err['role']) ? 'is-invalid' : '' ?>" id="role" name="role" required
                                <?= $isEdit ? 'disabled' : '' ?>>
                            <option value="<?= User::ROLE_STAFF ?>" <?= $form['role'] === User::ROLE_STAFF ? 'selected' : '' ?>>Laboratory Staff</option>
                            <option value="Manager" disabled>Manager</option>
                        </select>
                        <div class="invalid-feedback field-error"><?= e($err['role'] ?? 'Please select the user role.') ?></div>
                    </div>

                    <?php /* Initial password: only when adding (hidden and switched off when editing) */ ?>
                    <div class="col-md-6 <?= $isEdit ? 'd-none' : '' ?>" id="staff-password-wrap">
                        <label for="password" class="form-label required">Initial Password</label>
                        <input type="password" class="form-control <?= isset($err['password']) ? 'is-invalid' : '' ?>"
                               id="password" name="password" minlength="8" required autocomplete="new-password"
                               <?= $isEdit ? 'disabled' : '' ?>>
                        <div class="invalid-feedback field-error">
                            <?= e($err['password'] ?? 'Password must be at least 8 characters.') ?>
                        </div>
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

<?php /* ===== 6. Reset Password pop-up (filled in by app.js) ===== */ ?>
<div class="modal fade" id="resetModal" tabindex="-1" aria-labelledby="resetModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content modal-uniform needs-validation" action="<?= url('admin/staff/reset-password') ?>" method="POST" novalidate>
            <?= csrf_field() ?>
            <input type="hidden" name="user_id" id="reset-user-id">
            <div class="modal-header">
                <h2 class="modal-title h5" id="resetModalLabel">Reset Password</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="modal-lead mb-3">Enter a new password for this user.</p>

                <div class="mb-3">
                    <label for="reset-password" class="form-label required">New Password</label>
                    <div class="password-field">
                        <input type="password" class="form-control" id="reset-password" name="password"
                               minlength="8" required autocomplete="new-password" placeholder="Create a new password">
                        <button type="button" class="password-toggle" data-toggle-password="reset-password" aria-label="Show password" title="Show password">
                            <span class="pw-show"><?= icon('eye') ?></span><span class="pw-hide d-none"><?= icon('eye-off') ?></span>
                        </button>
                        <div class="invalid-feedback field-error">Password must be at least 8 characters.</div>
                    </div>
                </div>

                <div>
                    <label for="reset-password-confirm" class="form-label required">Confirm New Password</label>
                    <div class="password-field">
                        <input type="password" class="form-control" id="reset-password-confirm" name="password_confirm"
                               required autocomplete="new-password" placeholder="Re-enter your new password">
                        <button type="button" class="password-toggle" data-toggle-password="reset-password-confirm" aria-label="Show password" title="Show password">
                            <span class="pw-show"><?= icon('eye') ?></span><span class="pw-hide d-none"><?= icon('eye-off') ?></span>
                        </button>
                        <div class="invalid-feedback field-error" id="reset-confirm-feedback">Please re-enter the new password.</div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="submit" class="btn btn-brand px-4">Reset Password</button>
                <button type="button" class="btn btn-outline-secondary px-4" data-bs-dismiss="modal">Cancel</button>
            </div>
        </form>
    </div>
</div>

<?php /* ===== 7. Activate / Deactivate pop-up (filled in by app.js) ===== */ ?>
<div class="modal fade" id="statusModal" tabindex="-1" aria-labelledby="statusModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content modal-uniform" action="<?= url('admin/staff/status') ?>" method="POST">
            <?= csrf_field() ?>
            <input type="hidden" name="user_id" id="status-user-id">
            <div class="modal-header">
                <h2 class="modal-title h5" id="statusModalLabel"><span id="status-title">Deactivate</span> User Account</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="modal-lead mb-0" id="status-message"></p>
            </div>
            <div class="modal-footer">
                <button type="submit" class="btn btn-brand px-4" id="status-submit">Deactivate</button>
                <button type="button" class="btn btn-outline-secondary px-4" data-bs-dismiss="modal">Cancel</button>
            </div>
        </form>
    </div>
</div>

