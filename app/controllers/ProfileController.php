<?php
/**
 * PROFILE controller - any logged-in user (Administrator or Laboratory Staff).
 *
 * Page: GET /profile (opened from the "Profile" item in the top-bar menu).
 * Shows the signed-in person's own account details, read-only.
 */
class ProfileController extends Controller
{
    const MIN_PASSWORD_LENGTH = 8;

    /* =====================================================================
     * PROFILE PAGE - show the signed-in person's account details
     * ===================================================================== */

    public function index(array $pw = []): void
    {
        // Guests go to the login page; both roles may open their own profile ($pw = Change Password pop-up state after a failed save)
        if (!Auth::check()) {
            flash('error', 'Please log in to continue.');
            $this->redirect('login');
        }

        $sessionUser = Auth::user();
        $account     = (new User())->findById((int) $sessionUser['id']);
        if (!$account) {
            $this->redirect('login');
        }

        $isAdmin = $account['role'] === User::ROLE_ADMIN;

        $this->view('profile/index', [
            'title'       => 'My Profile',
            'crumb'       => 'Profile',
            'active'      => 'profile',
            'user'        => $sessionUser,
            'account'     => $account,
            'roleLabel'   => $isAdmin ? 'Administrator' : 'Laboratory Staff',
            'avatarImage' => $isAdmin ? 'admin.svg' : 'staff.svg',
            'success'     => flash('success'),
            'error'       => flash('error'),
            'pwOpen'      => !empty($pw['open']),
            'pwErrors'    => $pw['errors'] ?? [],
        ], $isAdmin ? 'admin' : 'staff');
    }

    /* =====================================================================
     * CHANGE PASSWORD - the signed-in person changes their own password
     * ===================================================================== */

    public function changePassword(): void
    {
        // Check the current password and the new one, then store the new one hashed
        if (!Auth::check()) {
            flash('error', 'Please log in to continue.');
            $this->redirect('login');
        }
        if (!verify_csrf()) {
            flash('error', 'Your session has expired. Please try again.');
            $this->redirect('profile');
        }

        $userId  = (int) Auth::user()['id'];
        $current = $_POST['current_password'] ?? '';
        $new     = $_POST['password'] ?? '';
        $confirm = $_POST['password_confirm'] ?? '';
        $users   = new User();

        // ---- server-side checks: each message is shown on its own field inside the pop-up ----
        $errors = [];
        if (!$users->passwordMatches($userId, $current)) {
            $errors['current'] = 'The current password is incorrect.';
        }
        if (strlen($new) < self::MIN_PASSWORD_LENGTH) {
            $errors['new'] = 'Password must be at least ' . self::MIN_PASSWORD_LENGTH . ' characters.';
        } elseif ($new === $current) {
            $errors['new'] = 'The new password must be different from the current one.';
        }
        if ($new !== $confirm) {
            $errors['confirm'] = 'Passwords do not match.';
        }

        // ---- on errors: show the page again with the pop-up open (passwords are never sent back) ----
        if ($errors) {
            $this->index(['open' => true, 'errors' => $errors]);
            return;
        }

        $users->resetPassword($userId, $new);
        flash('success', 'Password changed successfully.');
        $this->redirect('profile');
    }
}
