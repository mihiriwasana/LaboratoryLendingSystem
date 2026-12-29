<?php /* ENTER CODE page: the emailed code and a new password (StudentAuthController::showVerify) */ ?>
<div class="login-page"><div class="login-box">
    <?php $heading = 'Enter Your Code'; $subtitle = 'We sent a 6-digit code to ' . $email . '. It works for ' . $minutes . ' minutes.'; require APP_ROOT . '/views/partials/student_card_top.php'; ?>
    <form action="<?= url('student/verify') ?>" method="POST" class="needs-validation" novalidate>
        <?= csrf_field() ?>
        <div class="mb-3">
            <label for="code" class="form-label">Code</label>
            <input type="text" class="form-control" id="code" name="code" inputmode="numeric" pattern="\d{6}" maxlength="6"
                   autocomplete="one-time-code" required autofocus>
            <div class="invalid-feedback">Please enter the 6-digit code.</div>
        </div>
        <div class="mb-3">
            <label for="password" class="form-label">New Password</label>
            <input type="password" class="form-control" id="password" name="password" minlength="8" autocomplete="new-password" required>
            <div class="invalid-feedback">Password must be at least 8 characters.</div>
        </div>
        <div class="mb-3">
            <label for="password_confirm" class="form-label">Confirm Password</label>
            <input type="password" class="form-control" id="password_confirm" name="password_confirm" minlength="8" autocomplete="new-password" required>
            <div class="invalid-feedback">Please type the password again.</div>
        </div>
        <button type="submit" class="btn btn-brand w-100">Save and Log In</button>
    </form>
    <div class="student-links">
        <form action="<?= url('student/verify/resend') ?>" method="POST">
            <?= csrf_field() ?>
            <button type="submit" class="btn btn-link p-0">Resend code</button>
        </form>
        <a href="<?= url($start) ?>">Start again</a>
    </div>
</div></div>
