<?php
/**
 * LOGIN PAGE view (shown by AuthController::showLogin) - one login for everyone.
 * Administrators, Laboratory Staff and Students log in with their email; each goes to their own pages.
 * Sections: page background (faint lab photo), login card (heading, alert messages, login form, register link).
 */
?>
<div class="login-page">

    <?php /* ===== Icon used in the card (the faint background photo is set in style.css) ===== */ ?>
    <svg width="0" height="0" style="position:absolute" aria-hidden="true" focusable="false">
        <symbol id="i-flask" viewBox="0 0 24 24"><path d="M9 3h6M10 3v6L5 19a2 2 0 0 0 1.8 3h10.4A2 2 0 0 0 19 19l-5-10V3M7.5 15h9"/></symbol>
    </svg>

    <?php /* ===== Login card ===== */ ?>
    <div class="login-box">
        <div class="login-logo" aria-hidden="true"><svg class="login-logo-icon"><use href="#i-flask"/></svg></div>
        <p class="login-eyebrow">University Laboratory Equipment Lending Management System</p>
        <h1 class="login-heading">Login</h1>
        <p class="login-subtitle">Log in with your email and password</p>

        <?php /* Alert messages: error (red) and success (green) with close button */ ?>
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

        <?php /* Login form */ ?>
        <form action="<?= url('login') ?>" method="POST" class="needs-validation" novalidate>
            <?= csrf_field() ?>

            <div class="mb-3">
                <label for="email" class="form-label">Email</label>
                <input type="email" class="form-control" id="email" name="email"
                       placeholder="name@university.lk" value="<?= e($oldEmail) ?>"
                       required autofocus>
                <div class="invalid-feedback">Please enter a valid email address.</div>
            </div>

            <div class="mb-1">
                <label for="password" class="form-label">Password</label>
                <input type="password" class="form-control" id="password" name="password"
                       placeholder="Enter your password" required>
                <div class="invalid-feedback">Please enter your password.</div>
            </div>

            <p class="forgot-text text-end mb-3"><a href="<?= url('forgot-password') ?>">Forgot password?</a></p>

            <button type="submit" class="btn btn-brand w-100">Log In</button>
        </form>

        <?php /* Only students can create an account themselves (staff accounts are created by the Administrator) */ ?>
        <p class="login-register">New student? <a href="<?= url('student/register') ?>">Register</a></p>
    </div>
</div>
