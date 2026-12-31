<?php
/**
 * STUDENT ACCOUNTS controller - students create their login; everyone can reset a forgotten password.
 * Everyone (Administrator, Laboratory Staff, Student) logs in on the same page with their email: see AuthController.
 * A student's login is their borrowers row: the email and password_hash there (staff accounts stay in users).
 *
 * Pages (views in app/views/student/):
 *   /student/register  - a new student: one borrowers row with their details and password
 *   /student/setup     - "Already registered at the lab?": a borrower staff registered sets a password
 *   /forgot-password   - anyone (student, staff or Administrator) sets a new password with an emailed code
 *   /student/verify    - all of these end here: type the emailed code, choose a password, logged in
 *   /student/home      - the student's equipment page
 */
class StudentAuthController extends Controller
{
    const MIN_PASSWORD_LENGTH = 8;
    const CODE_MINUTES        = 10;   // the emailed code works for this long
    const MAX_ATTEMPTS        = 5;    // wrong codes allowed before a new code is needed
    const RESEND_SECONDS      = 60;   // "Resend code" works once a minute

    /* =====================================================================
     * REGISTER - a new student
     * ===================================================================== */

    public function showRegister(): void
    {
        $this->guestOnly();
        $this->page('register', 'Student Registration', ['form' => $_SESSION['student_pending']['form'] ?? [], 'errors' => []]);
    }

    public function register(): void
    {
        $this->checkCsrf('student/register');
        $form = [
            'student_id' => trim($_POST['student_staff_id'] ?? ''),
            'name'       => trim($_POST['full_name'] ?? ''),
            'email'      => trim($_POST['email'] ?? ''),
            'contact'    => trim($_POST['contact_number'] ?? ''),
        ];

        // Server-side validation: the same rules as Manage Borrowers (FR05, NFR02); the email must be free for a login account too
        $errors = [];
        $model  = new Borrower();
        if ($form['student_id'] === '' || strlen($form['student_id']) > 20) {
            $errors['student_id'] = 'Please enter your student ID (max 20 characters).';
        } elseif ($model->idTaken($form['student_id'])) {
            $errors['student_id'] = 'This student ID already exists.';
        }
        if ($form['name'] === '' || strlen($form['name']) > 100) {
            $errors['name'] = 'Please enter your full name.';
        }
        if (!filter_var($form['email'], FILTER_VALIDATE_EMAIL) || strlen($form['email']) > 150) {
            $errors['email'] = 'Please enter a valid email address.';
        } elseif ($model->emailTaken($form['email']) || (new User())->emailTaken($form['email'])) {
            $errors['email'] = 'This email address is already registered.';
        }
        if (!preg_match('/^(0\d{9}|\+94\d{9})$/', $form['contact'])) {
            $errors['contact'] = 'Enter a valid contact number, e.g. 0771234567.';
        }
        if ($errors) {
            $this->page('register', 'Student Registration', ['form' => $form, 'errors' => $errors]);
            return;
        }
        $this->sendCode($form['email'], $form['name'], ['mode' => 'register', 'form' => $form], 'student/register');
    }

    /* =====================================================================
     * SETUP - a student staff registered at the lab creates their login account
     * ===================================================================== */

    public function showSetup(): void
    {
        $this->guestOnly();
        $this->page('setup', 'Activate Your Account', ['studentId' => flash('old_student_id')]);
    }

    public function setup(): void
    {
        $this->checkCsrf('student/setup');
        $studentId = trim($_POST['student_staff_id'] ?? '');
        $borrower  = (new Borrower())->findByStudentId($studentId);
        flash('old_student_id', $studentId);
        if (!$borrower) {
            $this->fail('student/setup', 'We could not find that student ID. If you are new, please register.');
        }
        if (!(int) $borrower['is_active']) {
            $this->fail('student/setup', 'Your account is inactive. Please contact the laboratory.');
        }
        if ($borrower['password_hash']) {
            $this->fail('student/setup', 'You already have an account. Log in with your email, or use "Forgot password?" on the login page.');
        }
        if ((new User())->emailTaken($borrower['email'])) {      // the email must not belong to a staff account as well
            $this->fail('student/setup', 'The email the laboratory has for you is already used by another account. Please contact the laboratory.');
        }
        // The code always goes to the email the laboratory already has, never to one typed here
        $this->sendCode($borrower['email'], $borrower['full_name'], ['mode' => 'activate', 'borrower_id' => (int) $borrower['borrower_id']], 'student/setup');
    }

    /* =====================================================================
     * FORGOT PASSWORD - everyone (students, staff and the Administrator) resets it with an emailed code
     * ===================================================================== */

    public function showForgot(): void
    {
        $this->guestOnly();
        $this->page('forgot', 'Forgot Password', ['email' => flash('old_email')]);
    }

    public function forgot(): void
    {
        $this->checkCsrf('forgot-password');
        $email = trim($_POST['email'] ?? '');
        $valid = filter_var($email, FILTER_VALIDATE_EMAIL);
        flash('old_email', $email);

        // Staff and the Administrator (users table): an inactive account is refused, an active one gets a code
        $user = $valid ? (new User())->findByEmail($email) : null;
        if ($user) {
            if (!$user['is_active']) {
                $this->fail('forgot-password', 'Your account is inactive. Contact the Administrator.');
            }
            $this->sendCode($user['email'], $user['full_name'], ['mode' => 'reset_staff', 'user_id' => (int) $user['user_id']], 'forgot-password');
        }

        // Students (borrowers table)
        $borrower = $valid ? (new Borrower())->findByEmail($email) : null;
        if (!$borrower) {
            $this->fail('forgot-password', 'We could not find an account with that email. New students can register below.');
        }
        if (!(int) $borrower['is_active']) {
            $this->fail('forgot-password', 'Your account is inactive. Please contact the laboratory.');
        }
        // A borrower who never set a password can use this too: it works the same as "Already registered at the lab?"
        $this->sendCode($borrower['email'], $borrower['full_name'], ['mode' => 'reset', 'borrower_id' => (int) $borrower['borrower_id']], 'forgot-password');
    }

    /* =====================================================================
     * VERIFY - check the emailed code, save the password and log the student in
     * ===================================================================== */

    public function showVerify(): void
    {
        $this->guestOnly();
        $pending = $this->pendingOrRestart();
        $this->page('verify', 'Enter Your Code', ['email' => $this->maskEmail($pending['email']), 'minutes' => self::CODE_MINUTES,
                                                  'start' => $pending['start']]);
    }

    public function resend(): void
    {
        // "Resend code": a new code to the same email; it replaces the old one and resets the wrong-code count
        $this->checkCsrf('student/verify');
        $pending = $_SESSION['student_pending'] ?? null;
        if (!$pending) {
            $this->fail('login', 'Please start again to get a new code.');
        }
        $wait = self::RESEND_SECONDS - (time() - ($pending['sent_at'] ?? 0));
        if ($wait > 0) {
            $this->fail('student/verify', 'Please wait ' . $wait . ' seconds before asking for a new code.');
        }
        $details = array_intersect_key($pending, array_flip(['mode', 'form', 'borrower_id', 'user_id', 'name']));
        $this->sendCode($pending['email'], $pending['name'] ?? '', $details, $pending['start'], true);
    }

    public function verify(): void
    {
        $this->checkCsrf('student/verify');
        $pending  = $this->pendingOrRestart();
        $password = $_POST['password'] ?? '';

        if (strlen($password) < self::MIN_PASSWORD_LENGTH) {
            $this->fail('student/verify', 'Password must be at least ' . self::MIN_PASSWORD_LENGTH . ' characters.');
        }
        if ($password !== ($_POST['password_confirm'] ?? '')) {
            $this->fail('student/verify', 'The two passwords do not match.');
        }
        if (!password_verify(trim($_POST['code'] ?? ''), $pending['code_hash'])) {
            if (++$_SESSION['student_pending']['attempts'] >= self::MAX_ATTEMPTS) {
                unset($_SESSION['student_pending']);
                $this->fail($pending['start'], 'Too many wrong codes. Please start again to get a new code.');
            }
            $this->fail('student/verify', 'That code is not correct. Please check your email and try again.');
        }
        unset($_SESSION['student_pending']);

        // Staff or Administrator: save the new password in users and open their own dashboard
        if ($pending['mode'] === 'reset_staff') {
            $this->resetStaffPassword((int) $pending['user_id'], $password);
        }

        // Save the password in the student's borrowers row; each step returns [problem message or null, borrower_id]
        [$problem, $borrowerId] = match ($pending['mode']) {
            'register' => $this->createNewStudent($pending['form'], $password),
            'activate' => $this->setBorrowerPassword($pending['borrower_id'], $password, true),
            default    => $this->setBorrowerPassword($pending['borrower_id'], $password, false),
        };
        if ($problem !== null) {
            $this->fail($pending['start'], $problem);
        }

        $borrower = (new Borrower())->findById($borrowerId);
        if (!$borrower) {
            $this->fail('login', 'Your record could not be found. Please contact the laboratory.');
        }
        Auth::loginStudent($borrower);
        flash('success', $pending['mode'] === 'reset' ? 'Your new password is saved and you are logged in.' : 'Your account is ready and you are logged in.');
        $this->redirect(Auth::homePath(User::ROLE_STUDENT));
    }

    private function resetStaffPassword(int $userId, string $password): void
    {
        // Forgotten password of a staff or Administrator account (checked again: it may have been deactivated meanwhile)
        $users = new User();
        $user  = $users->findById($userId);
        if (!$user) {
            $this->fail('forgot-password', 'Your account could not be found. Please contact the Administrator.');
        }
        if (!$user['is_active']) {
            $this->fail('forgot-password', 'Your account is inactive. Contact the Administrator.');
        }
        $users->resetPassword($userId, $password);
        Auth::login($user);
        flash('success', 'Your new password is saved and you are logged in.');
        $this->redirect(Auth::homePath($user['role']));
    }

    private function createNewStudent(array $f, string $password): array
    {
        // New student: one borrowers row with their details and password (checked again: someone may have taken them meanwhile)
        $model = new Borrower();
        if ($model->idTaken($f['student_id'])) {
            return ['This student ID is already registered.', 0];
        }
        if ($model->emailTaken($f['email']) || (new User())->emailTaken($f['email'])) {
            return ['This email address is already registered.', 0];
        }
        return [null, $model->registerOnline($f['student_id'], $f['name'], $f['email'], $f['contact'], $password)];
    }

    private function setBorrowerPassword(int $borrowerId, string $password, bool $firstTime): array
    {
        // Activate (first password for a borrower staff registered) or reset (forgotten password)
        $model    = new Borrower();
        $borrower = $model->findById($borrowerId);
        if (!$borrower) {
            return ['Your record could not be found. Please contact the laboratory.', 0];
        }
        if (!(int) $borrower['is_active']) {      // checked again: staff may have deactivated them while the code was on its way
            return ['Your account is inactive. Please contact the laboratory.', 0];
        }
        if ($firstTime && $borrower['password_hash']) {
            return ['You already have an account. Log in with your email, or use "Forgot password?".', 0];
        }
        $model->setPassword($borrowerId, $password);
        return [null, $borrowerId];
    }

    /* =====================================================================
     * HOME - the student's equipment page: search and reserve
     * ===================================================================== */

    public function home(): void
    {
        $student = $this->requireStudent();

        // Filters from the URL (only accept known values). Students see available items only, because only those can be reserved.
        $q        = trim($_GET['q'] ?? '');
        $category = in_array($_GET['category'] ?? '', EquipmentController::CATEGORIES, true) ? $_GET['category'] : '';

        $model = new Equipment();
        $pager = paginate($model->countForStudents($q, $category), (int) ($_GET['page'] ?? 1));

        $this->view('student/home', [
            'title'       => 'Equipment',
            'active'      => 'equipment',
            'student'     => $student,
            'items'       => $model->listForStudents($q, $category, $pager['perPage'], $pager['offset']),
            'pager'       => $pager,
            'q'           => $q,
            'category'    => $category,
            'categories'  => EquipmentController::CATEGORIES,
            'maxReserved' => Reservation::MAX_PER_STUDENT,
            'reservedNow' => (new Reservation())->activeCountForStudent((int) $student['id']),   // limits the quantity a student can choose
            'error'       => flash('error'),
            'success'     => flash('success'),
        ], 'student');
    }

    /* =====================================================================
     * Helpers
     * ===================================================================== */

    private function page(string $view, string $title, array $data): void
    {
        $this->view('student/' . $view, $data + [
            'title'   => $title,
            'error'   => flash('error'),
            'success' => flash('success'),
        ], 'auth');
    }

    private function fail(string $path, string $message): void
    {
        flash('error', $message);
        $this->redirect($path);
    }

    private function checkCsrf(string $path): void
    {
        if (!verify_csrf()) {
            $this->fail($path, 'Your session has expired. Please try again.');
        }
    }

    private function guestOnly(): void
    {
        // Someone already logged in goes to their own home page
        if (Auth::check()) {
            $this->redirect(Auth::homePath(Auth::user()['role']));
        }
    }

    private function sendCode(string $email, string $name, array $details, string $backTo, bool $resent = false): void
    {
        // Email a 6-digit code. Only its hash is kept, in the session, until the student types it
        $code  = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $body  = 'Dear ' . $name . ",\n\n"
               . 'Your code for the University Laboratory system is: ' . $code . "\n\n"
               . 'It works for ' . self::CODE_MINUTES . " minutes. If you did not ask for this code, please ignore this email.\n\n"
               . "Thank you,\nUniversity Laboratory";
        $problem = Mailer::send($email, $name, 'Your laboratory account code', $body);

        $_SESSION['student_pending'] = $details + [
            'email'     => $email,
            'name'      => $name,             // kept for "Resend code"
            'start'     => $backTo,           // where to start again if the code expires or is wrong too often
            'code_hash' => password_hash($code, PASSWORD_DEFAULT),
            'expires'   => time() + self::CODE_MINUTES * 60,
            'sent_at'   => time(),
            'attempts'  => 0,
        ];
        if ($problem !== null) {
            $this->fail($resent ? 'student/verify' : $backTo, $problem . ' Please try again later.');
        }
        if ($resent) {
            flash('success', 'We sent a new code to your email.');
        }
        $this->redirect('student/verify');
    }

    private function pendingOrRestart(): array
    {
        // The registration, activation or reset waiting for its code; start again if there is none or it is too old
        $pending = $_SESSION['student_pending'] ?? null;
        if (!$pending || time() > $pending['expires']) {
            unset($_SESSION['student_pending']);
            $this->fail($pending['start'] ?? 'login', 'Your code has expired. Please start again to get a new one.');
        }
        return $pending;
    }

    private function maskEmail(string $email): string
    {
        // nimal@example.com becomes n***@example.com
        return substr($email, 0, 1) . '***' . strstr($email, '@');
    }
}
