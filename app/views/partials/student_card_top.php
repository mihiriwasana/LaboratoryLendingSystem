<?php /* Top of every student portal card: logo, heading, subtitle and messages. Needs $heading and $subtitle */ ?>
<div class="login-logo" aria-hidden="true"><svg class="login-logo-icon" viewBox="0 0 24 24"><path d="M9 3h6M10 3v6L5 19a2 2 0 0 0 1.8 3h10.4A2 2 0 0 0 19 19l-5-10V3M7.5 15h9"/></svg></div>
<p class="login-eyebrow">University Laboratory Equipment Lending Management System</p>
<h1 class="login-heading"><?= e($heading) ?></h1>
<p class="login-subtitle"><?= e($subtitle) ?></p>
<?php foreach (['danger' => $error, 'success' => $success] as $type => $message): if (!$message) continue; ?>
    <div class="alert alert-<?= $type ?> alert-icon alert-dismissible fade show py-2 small" role="alert">
        <span><?= e($message) ?></span>
        <button type="button" class="btn-close small" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
<?php endforeach; ?>
