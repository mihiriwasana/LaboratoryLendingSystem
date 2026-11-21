<?php
/**
 * ADMIN LAYOUT - sidebar + top bar wrapped around the admin page.
 * Used by: AdminController (passes 'admin' as the layout name).
 */

// Build the initials (e.g. "A. Fernando" -> "AF") shown in the avatar circle
$initials = '';
foreach (preg_split('/\s+/', trim($user['name'])) as $part) {
    $initials .= mb_strtoupper(mb_substr($part, 0, 1));
}
$initials = mb_substr($initials, 0, 2);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($title ?? '') ?> | Laboratory Lending System</title>
    <link href="<?= asset('vendor/bootstrap/bootstrap.min.css') ?>" rel="stylesheet">
    <link href="<?= asset('css/style.css') ?>" rel="stylesheet">
</head>
<body class="app-body">
<div class="app-shell">

    <!-- SIDEBAR: logo and navigation links -->

    <aside class="app-sidebar">
        <div class="sidebar-brand">
            <span class="sidebar-logo">&#127891;</span>
            <div>
                <div class="sidebar-brand-title">Lab Equipment</div>
                <div class="sidebar-brand-sub">Lending System</div>
            </div>
        </div>
        <nav class="sidebar-nav">
            <a href="<?= url('admin/dashboard') ?>" class="sidebar-link active">User Management</a>
        </nav>
    </aside>

    <!-- MAIN COLUMN -->
    <div class="app-main">
        <!-- TOP BAR: breadcrumb and the profile menu (name, role, Log Out) -->
        <header class="app-topbar">
            <nav aria-label="breadcrumb" class="small">
                <a href="<?= url('admin/dashboard') ?>" class="breadcrumb-home">Home</a> &rsaquo; <strong><?= e($crumb ?? 'User Management') ?></strong>
            </nav>
            <?php /* Profile menu: avatar + name open a small menu with Log Out (shared partial) */ ?>
            <?php $roleLabel = 'Administrator'; $avatarImage = 'admin.svg'; require APP_ROOT . '/views/partials/user_menu.php'; ?>
        </header>

        <!-- PAGE CONTENT: the admin page view is inserted here -->
        <main class="app-content">
            <?= $content ?>
        </main>
    </div>
</div>

<?php /* Success / Warning pop-up (filled in by app.js) */ require APP_ROOT . '/views/partials/flash_modal.php'; ?>
<script src="<?= asset('vendor/bootstrap/bootstrap.bundle.min.js') ?>"></script>
<script src="<?= asset('js/app.js') ?>"></script>
</body>
</html>
