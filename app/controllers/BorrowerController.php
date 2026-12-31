<?php
/**
 * MANAGE BORROWERS controller - Laboratory Staff only.
 *
 * Page: /staff/borrowers   View: app/views/staff/borrowers.php
 * Covers: FR05 register, FR06 view, FR07 search, FR08 edit; NFR02/NFR04 security.
 */
class BorrowerController extends Controller
{
    const PER_PAGE = 10;   // rows shown per page


    /* =====================================================================
     * MANAGE BORROWERS PAGE - show list (+ Add / Edit form when requested)
     * ===================================================================== */

    public function index(?array $form = null): void
    {
        // Show the borrower table; open the form for ?add=1, ?edit=ID, or after a failed save
        $this->requireRole(User::ROLE_STAFF);

        $model  = new Borrower();
        $search = trim($_GET['q'] ?? '');
        $page   = (int) ($_GET['page'] ?? 1);   // which page of results (1 = first)
        $status = in_array($_GET['status'] ?? '', ['active', 'inactive'], true) ? $_GET['status'] : '';   // '' = all borrowers

        // Pagination: count the matching rows, then fetch only this page's rows
        $total = $model->countSearch($search, $status);
        $pager = paginate($total, $page, self::PER_PAGE);

        // Default: form closed
        $form = $form ?? ['open' => false, 'id' => 0, 'student_id' => '', 'name' => '',
                          'email' => '', 'contact' => '', 'errors' => []];

        if ($form['open'] === false && isset($_GET['add'])) {
            $form['open'] = true;
        }
        if ($form['open'] === false && isset($_GET['edit'])) {
            $b = $model->findById((int) $_GET['edit']);
            if ($b) {
                $form = ['open' => true, 'id' => (int) $b['borrower_id'],
                         'student_id' => $b['student_staff_id'], 'name' => $b['full_name'],
                         'email' => $b['email'], 'contact' => (string) $b['contact_number'], 'errors' => [],
                         'registered_by' => borrower_registered($b),
                         'updated' => last_updated($b['updated_by_name'] ?? null, $b['updated_at'] ?? null)];
            }
        }

        $this->view('staff/borrowers', [
            'title'     => 'Manage Borrowers',
            'crumb'     => 'Borrowers',
            'active'    => 'borrowers',
            'user'      => Auth::user(),
            'borrowers' => $model->search($search, $pager['perPage'], $pager['offset'], $status),
            'pager'     => $pager,
            'search'    => $search,
            'status'    => $status,
            'form'      => $form,
            'success'   => flash('success'),
            'error'     => flash('error'),
        ], 'staff');
    }

    /* =====================================================================
     * MANAGE BORROWERS PAGE - save (register or edit)
     * ===================================================================== */

    public function save(): void
    {
        // Validate, check the ID is unique, then insert or update (FR05, FR08)
        $this->requireRole(User::ROLE_STAFF);
        if (!verify_csrf()) {
            flash('error', 'Your session has expired. Please try again.');
            $this->redirect('staff/borrowers');
        }

        $id        = (int) ($_POST['borrower_id'] ?? 0);
        $studentId = trim($_POST['student_staff_id'] ?? '');
        $name      = trim($_POST['full_name'] ?? '');
        $email     = trim($_POST['email'] ?? '');
        $contact   = trim($_POST['contact_number'] ?? '');

        // ---- server-side validation (never trust the browser) ----
        $errors = [];
        $model  = new Borrower();

        if ($studentId === '' || strlen($studentId) > 20) {
            $errors['student_id'] = 'Please enter the student/staff ID (max 20 characters).';
        } elseif ($model->idTaken($studentId, $id)) {
            $errors['student_id'] = 'This student/staff ID is already registered.';   // uniqueness (FR05)
        }
        if ($name === '' || strlen($name) > 100) {
            $errors['name'] = 'Please enter the full name.';
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 150) {
            $errors['email'] = 'Please enter a valid email address.';
        } elseif ($model->emailTaken($email, $id)) {
            $errors['email'] = 'This email is already used by another borrower.';      // students log in with it, so it must be unique
        } elseif ((new User())->emailTaken($email)) {
            $errors['email'] = 'This email belongs to a staff account. Please use another email.';   // one email = one person on the login page
        }
        // Sri Lankan number: 10 digits starting with 0 (0771234567) or +94 followed by 9 digits
        if (!preg_match('/^(0\d{9}|\+94\d{9})$/', $contact)) {
            $errors['contact'] = 'Enter a valid contact number, e.g. 0771234567.';
        }

        // ---- on errors: redisplay the form with what was typed ----
        if ($errors) {
            $existing = $id > 0 ? $model->findById($id) : null;   // keep the read-only record details in the reopened Edit pop-up
            $this->index(['open' => true, 'id' => $id, 'student_id' => $studentId, 'name' => $name,
                          'email' => $email, 'contact' => $contact, 'errors' => $errors,
                          'registered_by' => $existing ? borrower_registered($existing) : '',
                          'updated' => last_updated($existing['updated_by_name'] ?? null, $existing['updated_at'] ?? null)]);
            return;
        }

        // ---- save ----
       // $contact = $contact === '' ? null : $contact;   // contact number is optional
        if ($id > 0) {
            $model->update($id, $studentId, $name, $email, $contact, (int) Auth::user()['id']);   // remember who edited the borrower
            flash('success', 'Borrower updated successfully.');
        } else {
            $model->create($studentId, $name, $email, $contact, (int) Auth::user()['id']);   // remember who registered the borrower
            flash('success', 'Borrower registered successfully.');
        }
        $this->redirect('staff/borrowers');
    }

    /* =====================================================================
     * MANAGE BORROWERS PAGE - delete (only borrowers who never borrowed)
     * ===================================================================== */

    public function delete(): void
    {
        // Delete one borrower; refused when they have any loan history so past loan records stay complete
        $this->requireRole(User::ROLE_STAFF);
        if (!verify_csrf()) {
            flash('error', 'Your session has expired. Please try again.');
            $this->redirect('staff/borrowers');
        }

        $model    = new Borrower();
        $borrower = $model->findById((int) ($_POST['borrower_id'] ?? 0));

        if (!$borrower) {
            flash('error', 'That borrower could not be found.');
        } elseif ($model->hasLoans((int) $borrower['borrower_id'])) {
            flash('error', 'Delete failed. This borrower has loan records and cannot be deleted.');
        } elseif ((new Reservation())->activeCountForStudent((int) $borrower['borrower_id']) > 0) {
            flash('error', 'Delete failed. This borrower has equipment reserved. Cancel the reservations first.');
        } else {
            $model->delete((int) $borrower['borrower_id']);
            flash('success', 'Borrower deleted successfully.');
        }
        $this->redirect('staff/borrowers');
    }

    /* =====================================================================
     * MANAGE BORROWERS PAGE - activate / deactivate
     * ===================================================================== */

    public function toggleStatus(): void
    {
        // Flip a borrower between Active and Inactive. Inactive borrowers cannot get new loans, reserve or log in;
        // the loans they already have stay as they are (they must still be returned, and reminders still go out)
        $this->requireRole(User::ROLE_STAFF);
        if (!verify_csrf()) {
            flash('error', 'Your session has expired. Please try again.');
            $this->redirect('staff/borrowers');
        }

        $model    = new Borrower();
        $borrower = $model->findById((int) ($_POST['borrower_id'] ?? 0));

        if (!$borrower) {
            flash('error', 'That borrower could not be found.');
            $this->redirect('staff/borrowers');
        }

        $activate = !(int) $borrower['is_active'];
        // Reserved equipment would stay blocked for a borrower who can no longer collect it
        if (!$activate && (new Reservation())->activeCountForStudent((int) $borrower['borrower_id']) > 0) {
            flash('error', 'Deactivate failed. This borrower has equipment reserved. Cancel the reservations first.');
            $this->redirect('staff/borrowers');
        }

        $model->setActive((int) $borrower['borrower_id'], $activate, (int) Auth::user()['id']);   // remember who changed it
        flash('success', $activate ? 'Borrower activated successfully.' : 'Borrower deactivated successfully.');
        $this->redirect('staff/borrowers');
    }
}
