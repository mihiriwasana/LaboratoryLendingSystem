<?php /* FORGOT PASSWORD page (StudentAuthController::showForgot): everyone (students, staff, Administrator) gets a code by email */ ?>
<div class="login-page"><div class="login-box">
    <?php $heading = 'Forgot Password'; $subtitle = "We'll email you a code to reset your password."; require APP_ROOT . '/views/partials/student_card_top.php'; ?>
    <form action="<?= url('forgot-password') ?>" method="POST" class="needs-validation" novalidate>
        <?= csrf_field() ?>
        <div class="mb-3">
            <label for="email" class="form-label">Email</label>
            <input type="email" class="form-control" id="email" name="email" maxlength="150" placeholder="name@university.lk"
                   value="<?= e($email) ?>" required autofocus>
            <div class="invalid-feedback">Please enter a valid email address.</div>
        </div>
        <button type="submit" class="btn btn-brand w-100">Send Code</button>
    </form>
    <div class="student-links">
        <a href="<?= url('student/register') ?>">New student? Register</a>
        <a href="<?= url('login') ?>">Back to login</a>
    </div>
</div></div>
