<?php /* STUDENT REGISTRATION page (StudentAuthController::showRegister) */ ?>
<?php
// name in the form => [label, key in $form and $errors, input type, max length, default message]
$fields = [
    'student_staff_id' => ['Student ID',     'student_id', 'text',  20,  'Please enter your student ID.'],
    'full_name'        => ['Full Name',      'name',       'text',  100, 'Please enter your full name.'],
    'email'            => ['Email',          'email',      'email', 150, 'Please enter a valid email address.'],
    'contact_number'   => ['Contact Number', 'contact',    'tel',   12,  'Enter a valid contact number, e.g. 0771234567.'],
];
?>
<div class="login-page"><div class="login-box">
    <?php $heading = 'Register'; $subtitle = 'We will email you a code to confirm your address'; require APP_ROOT . '/views/partials/student_card_top.php'; ?>
    <form action="<?= url('student/register') ?>" method="POST" class="needs-validation" novalidate>
        <?= csrf_field() ?>
        <?php foreach ($fields as $name => [$label, $key, $type, $max, $message]): ?>
            <div class="mb-3">
                <label for="<?= $name ?>" class="form-label required"><?= $label ?></label>
                <input type="<?= $type ?>" class="form-control <?= isset($errors[$key]) ? 'is-invalid' : '' ?>" id="<?= $name ?>" name="<?= $name ?>"
                       maxlength="<?= $max ?>" value="<?= e($form[$key] ?? '') ?>" <?= $key === 'contact' ? 'pattern="(0\d{9}|\+94\d{9})"' : '' ?> required>
                <div class="invalid-feedback"><?= e($errors[$key] ?? $message) ?></div>
            </div>
        <?php endforeach; ?>
        <button type="submit" class="btn btn-brand w-100">Send Code</button>
    </form>
    <div class="student-links">
        <a href="<?= url('student/setup') ?>">Already registered at the lab? Activate your account</a>
        <a href="<?= url('login') ?>">Already have an account? Log in</a>
    </div>
</div></div>
