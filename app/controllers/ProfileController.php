<?php
/**
 * PROFILE controller - any logged-in user (Administrator, Laboratory Staff or Student).
 *
 * Page: GET /profile (opened from the "Profile" item in the top-bar menu).
 * Shows the signed-in person's own details, read-only, and lets them change their own password.
 * Staff details and passwords are in users; a student's are in their borrowers row.
 */
class ProfileController extends Controller
{
    const MIN_PASSWORD_LENGTH = 8;

    /* =====================================================================
     * PROFILE PAGE - show the signed-in person's details
     * ===================================================================== */

    public function index(array $pw = []): void
    {
        // Guests go to the login page; every role may open their own profile ($pw = Change Password pop-up state after a failed save)
        if (!Auth::check()) {
            flash('error', 'Please log in to continue.');
            $this->redirect('login');
        }

        $sessionUser = Auth::user();
        $isStudent   = $sessionUser['role'] === User::ROLE_STUDENT;
        $account     = $isStudent
            ? (new Borrower())->findById((int) $sessionUser['borrower_id'])
            : (new User())->findById((int) $sessionUser['id']);
        if (!$account) {
            $this->redirect('login');
        }

        $isAdmin = !$isStudent && $account['role'] === User::ROLE_ADMIN;
        $data = [
            'title'       => 'My Profile',
            'crumb'       => 'Profile',
            'active'      => 'profile',
            'user'        => $sessionUser,
            'account'     => $account,
            'isStudent'   => $isStudent,
            'isAdmin'     => $isAdmin,
            'roleLabel'   => $isStudent ? 'Student' : ($isAdmin ? 'Administrator' : 'Laboratory Staff'),
            'avatarImage' => $isStudent ? 'student.svg' : ($isAdmin ? 'admin.svg' : 'staff.svg'),
            'success'     => flash('success'),
            'error'       => flash('error'),
            'pwOpen'      => !empty($pw['open']),
            'pwErrors'    => $pw['errors'] ?? [],
        ];
        if ($isStudent) {
            // The student layout shows the name and student ID in the top bar
            $data['student'] = ['id' => $sessionUser['borrower_id'], 'student_id' => $sessionUser['student_id'], 'name' => $sessionUser['name']];
        }
        $this->view('profile/index', $data, $isStudent ? 'student' : ($isAdmin ? 'admin' : 'staff'));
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

        // Staff passwords are in users; a student's password is in their borrowers row
        $isStudent = Auth::user()['role'] === User::ROLE_STUDENT;
        $model     = $isStudent ? new Borrower() : new User();
        $id        = (int) ($isStudent ? Auth::user()['borrower_id'] : Auth::user()['id']);
        $current   = $_POST['current_password'] ?? '';
        $new       = $_POST['password'] ?? '';
        $confirm   = $_POST['password_confirm'] ?? '';

        // ---- server-side checks: each message is shown on its own field inside the pop-up ----
        $errors = [];
        if (!$model->passwordMatches($id, $current)) {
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

        if ($isStudent) {
            $model->setPassword($id, $new);
        } else {
            $model->resetPassword($id, $new);
        }
        flash('success', 'Password changed successfully.');
        $this->redirect('profile');
    }
}
