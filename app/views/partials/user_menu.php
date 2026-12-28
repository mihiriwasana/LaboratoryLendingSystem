<?php
/**
 * PARTIAL: profile menu in the top bar (FR03 log out).
 * The avatar, name and role are one clickable button; it opens a small menu with Profile and Log out.
 * Shared by layouts/staff.php, layouts/admin.php and layouts/student.php, so every page has the same header (NFR06).
 *
 * The including layout must set: $user (name), $roleLabel; it may set $avatarImage
 * (a file in public/assets/img/avatars/, default staff.svg; the administrator layout uses admin.svg).
 * If that picture does not exist, the person's initials are shown instead (see avatar_html() in helpers.php).
 * Log out stays a POST form with the CSRF token, so another website cannot log the user out.
 */
$avatarContent = avatar_html((string) $user['name'], pathinfo($avatarImage ?? 'staff.svg', PATHINFO_FILENAME));
?>
<div class="dropdown">
    <button type="button" class="profile-toggle" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Account menu">
        <span class="user-avatar"><?= $avatarContent ?></span>
        <span class="lh-sm text-start">
            <span class="d-block fw-semibold small"><?= e($user['name']) ?></span>
            <span class="d-block text-muted topbar-role"><?= e($roleLabel) ?></span>
        </span>
        <svg class="profile-chevron" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg>
    </button>

    <div class="dropdown-menu dropdown-menu-end profile-menu">
        <?php /* Profile opens the Profile page with the account details */ ?>
        <a class="dropdown-item profile-item" href="<?= url('profile') ?>"><?= icon('profile') ?>Profile</a>
        <div class="dropdown-divider"></div>
        <form action="<?= url('logout') ?>" method="POST" class="mb-0">
            <?= csrf_field() ?>
            <button type="submit" class="dropdown-item profile-logout"><?= icon('logout') ?>Log out</button>
        </form>
    </div>
</div>
