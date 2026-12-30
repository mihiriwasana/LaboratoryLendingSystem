<?php /* STUDENT LAYOUT - sidebar and top bar around the student pages (same design as the staff layout). Needs $student, $active and $title */ ?>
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
    <aside class="app-sidebar">
        <div class="sidebar-brand">
            <span class="sidebar-logo">&#127891;</span>
            <div>
                <div class="sidebar-brand-title">Lab Equipment</div>
                <div class="sidebar-brand-sub">Student Portal</div>
            </div>
        </div>
        <?php
        // Sidebar menu: key => [label, page path, icon drawing]
        $menu = [
            'equipment'    => ['Equipment', 'student/home', '<path d="M9 3h6"/><path d="M10 3v6L4.5 19a1.5 1.5 0 0 0 1.3 2h12.4a1.5 1.5 0 0 0 1.3-2L14 9V3"/>'],
            'reservations' => ['My Reservations', 'student/reservations', '<rect x="4" y="5" width="16" height="16" rx="2"/><path d="M8 3v4M16 3v4M4 10h16"/><path d="M9 15l2 2 4-4"/>'],
            'loans'        => ['My Loans', 'student/loans', '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>'],
        ];
        ?>
        <nav class="sidebar-nav">
            <?php foreach ($menu as $key => [$label, $path, $drawing]): ?>
                <a href="<?= url($path) ?>" class="sidebar-link <?= $active === $key ? 'active' : '' ?>">
                    <svg class="sidebar-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><?= $drawing ?></svg>
                    <span><?= e($label) ?></span>
                </a>
            <?php endforeach; ?>
        </nav>
    </aside>

    <div class="app-main">
        <?php /* TOP BAR: breadcrumb and the same profile menu as staff (avatar, name, Profile, Log out) */ ?>
        <header class="app-topbar">
            <nav aria-label="breadcrumb" class="small">
                <a href="<?= url('student/home') ?>" class="breadcrumb-home">Home</a> &rsaquo; <strong><?= e($title ?? 'Equipment') ?></strong>
            </nav>
            <?php
            $user        = ['name' => $student['name']];
            $roleLabel   = 'Student · ' . $student['student_id'];
            $avatarImage = 'student.svg';      // no picture file yet, so the student's initials are shown
            require APP_ROOT . '/views/partials/user_menu.php';
            ?>
        </header>
        <main class="app-content">
            <?= $content ?>
        </main>
    </div>
</div>

<?php /* Success / Warning pop-up (filled in by app.js), same as the staff pages */ require APP_ROOT . '/views/partials/flash_modal.php'; ?>
<script src="<?= asset('vendor/bootstrap/bootstrap.bundle.min.js') ?>"></script>
<script src="<?= asset('js/app.js') ?>"></script>
</body>
</html>
