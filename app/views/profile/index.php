<?php
/**
 * PROFILE view (shown by ProfileController::index), inside layouts/staff.php, layouts/admin.php or layouts/student.php.
 *
 * Sections, top to bottom:
 *   1. Heading + alert messages
 *   2. Account details card (avatar, name, role, then the detail rows) + Change Password button
 *   3. Change Password pop-up (current, new, confirm)
 */
?>
<?php /* ===== 1. Heading ===== */ ?>
<h1 class="page-title">My Profile</h1>
<p class="page-subtitle">Your account details</p>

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

<?php /* ===== 2. Account details card ===== */ ?>
<div class="form-card profile-card">
    <div class="d-flex align-items-center gap-3 mb-4">
        <span class="user-avatar user-avatar-xl"><?= avatar_html((string) $account['full_name'], pathinfo($avatarImage, PATHINFO_FILENAME)) ?></span>
        <div>
            <div class="h5 mb-0"><?= e($account['full_name']) ?></div>
            <div class="text-muted small"><?= e($roleLabel) ?></div>
        </div>
    </div>

    <?php if ($isStudent): /* Student: the details from their borrower record */ ?>
    <dl class="row mb-0 profile-details">
        <dt class="col-sm-4">Full Name</dt>
        <dd class="col-sm-8"><?= e($account['full_name']) ?></dd>

        <dt class="col-sm-4">Student ID</dt>
        <dd class="col-sm-8"><?= e($account['student_staff_id']) ?></dd>

        <dt class="col-sm-4">Email</dt>
        <dd class="col-sm-8"><?= e($account['email']) ?></dd>

        <dt class="col-sm-4">Contact Number</dt>
        <dd class="col-sm-8"><?= e($account['contact_number']) ?></dd>

        <dt class="col-sm-4">Role</dt>
        <dd class="col-sm-8"><?= e($roleLabel) ?></dd>

        <dt class="col-sm-4">Registered On</dt>
        <dd class="col-sm-8 mb-0"><?= e(fmt_date((string) $account['registered_at'])) ?> <span class="text-muted small">(<?= $account['created_by'] ? 'at the laboratory' : 'online' ?>)</span></dd>
    </dl>
    <?php else: /* Administrator / Laboratory Staff: their user account */ ?>
    <dl class="row mb-0 profile-details">
        <dt class="col-sm-4">Full Name</dt>
        <dd class="col-sm-8"><?= e($account['full_name']) ?></dd>

        <dt class="col-sm-4">Email</dt>
        <dd class="col-sm-8"><?= e($account['email']) ?></dd>

        <dt class="col-sm-4">Role</dt>
        <dd class="col-sm-8"><?= e($roleLabel) ?></dd>

        <dt class="col-sm-4">Account Status</dt>
        <dd class="col-sm-8">
            <span class="status-pill <?= $account['is_active'] ? 'pill-available' : 'pill-overdue' ?>"><?= $account['is_active'] ? 'Active' : 'Inactive' ?></span>
        </dd>

        <dt class="col-sm-4">Member Since</dt>
        <dd class="col-sm-8 mb-0"><?= e(fmt_date((string) $account['created_at'])) ?></dd>
    </dl>
    <?php endif; ?>

    <div class="mt-4">
        <button type="button" class="btn btn-brand px-4" data-bs-toggle="modal" data-bs-target="#changePwModal">Change Password</button>
    </div>
    <?php /* Who can change the details: the laboratory for students, the Administrator for staff (the Administrator needs no note) */ ?>
    <?php if ($isStudent): ?>
        <p class="small text-muted mt-3 mb-0">To change your name, email or contact number, please contact the laboratory.</p>
    <?php elseif (!$isAdmin): ?>
        <p class="small text-muted mt-3 mb-0">To change your name or email, please contact the Administrator.</p>
    <?php endif; ?>
</div>

<?php /* ===== 3. Change Password pop-up ===== */ ?>
<?php $pwErr = $pwErrors; ?>
<div class="modal fade" id="changePwModal" tabindex="-1" aria-labelledby="changePwModalLabel" aria-hidden="true" data-open="<?= $pwOpen ? '1' : '0' ?>">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content modal-uniform needs-validation" action="<?= url('profile/change-password') ?>" method="POST" novalidate>
            <?= csrf_field() ?>
            <div class="modal-header">
                <h2 class="modal-title h5" id="changePwModalLabel">Change Password</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="modal-lead mb-3">Enter your current password, then choose a new one.</p>

                <div class="mb-3">
                    <label for="cp-current" class="form-label required">Current Password</label>
                    <div class="password-field">
                        <input type="password" class="form-control <?= isset($pwErr['current']) ? 'is-invalid' : '' ?>" id="cp-current" name="current_password"
                               required autocomplete="current-password" placeholder="Enter your current password">
                        <button type="button" class="password-toggle" data-toggle-password="cp-current" aria-label="Show password" title="Show password">
                            <span class="pw-show"><?= icon('eye') ?></span><span class="pw-hide d-none"><?= icon('eye-off') ?></span>
                        </button>
                        <div class="invalid-feedback field-error"><?= e($pwErr['current'] ?? 'Please enter your current password.') ?></div>
                    </div>
                </div>

                <div class="mb-3">
                    <label for="cp-new" class="form-label required">New Password</label>
                    <div class="password-field">
                        <input type="password" class="form-control <?= isset($pwErr['new']) ? 'is-invalid' : '' ?>" id="cp-new" name="password"
                               minlength="8" required autocomplete="new-password" placeholder="Create a new password">
                        <button type="button" class="password-toggle" data-toggle-password="cp-new" aria-label="Show password" title="Show password">
                            <span class="pw-show"><?= icon('eye') ?></span><span class="pw-hide d-none"><?= icon('eye-off') ?></span>
                        </button>
                        <div class="invalid-feedback field-error"><?= e($pwErr['new'] ?? 'Password must be at least 8 characters.') ?></div>
                    </div>
                </div>

                <div>
                    <label for="cp-confirm" class="form-label required">Confirm New Password</label>
                    <div class="password-field">
                        <input type="password" class="form-control <?= isset($pwErr['confirm']) ? 'is-invalid' : '' ?>" id="cp-confirm" name="password_confirm"
                               required autocomplete="new-password" placeholder="Re-enter your new password">
                        <button type="button" class="password-toggle" data-toggle-password="cp-confirm" aria-label="Show password" title="Show password">
                            <span class="pw-show"><?= icon('eye') ?></span><span class="pw-hide d-none"><?= icon('eye-off') ?></span>
                        </button>
                        <div class="invalid-feedback field-error" id="cp-confirm-feedback"><?= e($pwErr['confirm'] ?? 'Please re-enter the new password.') ?></div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="submit" class="btn btn-brand px-4">Change Password</button>
                <button type="button" class="btn btn-outline-secondary px-4" data-bs-dismiss="modal">Cancel</button>
            </div>
        </form>
    </div>
</div>
