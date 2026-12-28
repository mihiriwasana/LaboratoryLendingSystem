<?php /* ACTIVATE ACCOUNT page: a student staff registered at the lab creates their login (StudentAuthController::showSetup) */ ?>
<div class="login-page"><div class="login-box">
    <?php $heading = 'Activate Your Account'; $subtitle = 'Registered at the lab already? Enter your student ID and we will send a code to the email the laboratory has for you'; require APP_ROOT . '/views/partials/student_card_top.php'; ?>
    <form action="<?= url('student/setup') ?>" method="POST" class="needs-validation" novalidate>
        <?= csrf_field() ?>
        <div class="mb-3">
            <label for="student_staff_id" class="form-label">Student ID</label>
            <input type="text" class="form-control" id="student_staff_id" name="student_staff_id" maxlength="20"
                   value="<?= e($studentId) ?>" required autofocus>
            <div class="invalid-feedback">Please enter your student ID.</div>
        </div>
        <button type="submit" class="btn btn-brand w-100">Send Code</button>
    </form>
    <div class="student-links">
        <a href="<?= url('student/register') ?>">New student? Register</a>
        <a href="<?= url('login') ?>">Back to login</a>
    </div>
</div></div>
