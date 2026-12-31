<?php
/**
 * ISSUE LOAN controller - Laboratory Staff only.
 *
 * Page: /staff/issue-loan   View: app/views/staff/issue_loan.php
 * Covers: FR09 issue a loan, FR10 prevent invalid issues, FR11 record the loan; UC06; NFR02/NFR04/NFR09.
 * One Issue Equipment action can contain several items: each item becomes its own loan, all in one batch.
 */
class LoanController extends Controller
{
    // Condition a unit can come back in. Damaged adds 1 to the item's damaged count (see Loan::processReturn).
    const RETURN_CONDITIONS = ['Good', 'Fair', 'Damaged'];

    /* =====================================================================
     * ISSUE LOAN PAGE - show the form
     * ===================================================================== */

    public function issueForm(?array $form = null): void
    {
        // Show the Issue Loan form (or show it again with the typed values after an error)
        $this->requireRole(User::ROLE_STAFF);

        // 'items' = the equipment rows already chosen: [['id' => 3, 'due' => '2026-11-25'], ...]
        $form = $form ?? ['borrower_id' => 0, 'borrower_label' => '', 'items' => [], 'errors' => []];

        // Opened from the Reservations page (?borrower=ID): fill in the student and every item they reserved
        $fromReservation = false;
        if (!$form['borrower_id'] && (int) ($_GET['borrower'] ?? 0) > 0) {
            $borrower = (new Borrower())->findById((int) $_GET['borrower']);
            $reserved = $borrower ? (new Reservation())->reservedItemsForBorrower((int) $borrower['borrower_id']) : [];
            if ($reserved) {
                $fromReservation = true;
                $form['borrower_id']    = (int) $borrower['borrower_id'];
                $form['borrower_label'] = $borrower['full_name'] . ' (' . $borrower['student_staff_id'] . ')';
                // One row per reserved item, with the number of units reserved ('' due = the default due date)
                foreach (array_count_values($reserved) as $id => $count) {
                    $form['items'][] = ['id' => (int) $id, 'due' => '', 'qty' => $count];
                }
            }
        }

        $this->view('staff/issue_loan', [
            'title'     => 'Issue Equipment',
            'crumb'     => 'Issue Equipment',
            'active'    => 'issue',
            'user'      => Auth::user(),
            'equipment' => (new Equipment())->availableList((int) $form['borrower_id']),   // Available items, plus this borrower's reserved ones (UC06 step 3)
            'fromReservation' => $fromReservation,
            'today'     => date('Y-m-d'),
            'form'      => $form,
            'maxItems'  => Loan::MAX_ITEMS_PER_ISSUE,
            'maxLoans'  => Loan::MAX_LOANS_PER_BORROWER,
            // Items the chosen borrower holds now, so the page can stop the selection at their limit (0 when no borrower yet)
            'borrowerHeld' => $form['borrower_id'] > 0 ? (new Loan())->activeCountForBorrower((int) $form['borrower_id']) : 0,
            // Warning when the chosen borrower already has overdue loans (shown again after a failed save)
            'borrowerOverdue' => $form['borrower_id'] > 0 ? (new Loan())->overdueCountForBorrower((int) $form['borrower_id']) : 0,
            // Inactive borrower chosen (shown again after a failed save): the page blocks the equipment selection
            'borrowerInactive' => $form['borrower_id'] > 0 && !(new Borrower())->isActive((int) $form['borrower_id']),
            'slipBatch' => (int) flash('slip_batch'),            // set after an issue: the Print Slip button
            'success'   => flash('success'),
            'error'     => flash('error'),
        ], 'staff');
    }

    /* =====================================================================
     * ISSUE LOAN PAGE - save the loans
     * ===================================================================== */

    public function issueSave(): void
    {
        // Validate on the server, then create one loan per item (UC06 steps 5-10)
        $this->requireRole(User::ROLE_STAFF);
        if (!verify_csrf()) {
            flash('error', 'Your session has expired. Please try again.');
            $this->redirect('staff/issue-loan');
        }

        $borrowerId = (int) ($_POST['borrower_id'] ?? 0);
        $ids        = $_POST['equipment_id'] ?? [];
        $dues       = $_POST['due_date'] ?? [];
        $qtys       = $_POST['qty'] ?? [];
        $today      = date('Y-m-d');          // the issue date always comes from the server

        $errors   = [];
        $borrower = $borrowerId > 0 ? (new Borrower())->findById($borrowerId) : null;
        if (!$borrower) {
            $errors['borrower'] = 'Please search for and select a registered borrower.';
        }

        // The chosen items, one row each: equipment id + due date + number of units (kept as typed so the form can be shown again)
        $rows = [];
        if (is_array($ids) && is_array($dues)) {
            foreach (array_values($ids) as $i => $id) {
                $rows[] = ['id' => (int) $id, 'due' => trim((string) ($dues[$i] ?? '')),
                           'qty' => (int) (is_array($qtys) ? ($qtys[$i] ?? 1) : 1)];
            }
        }

        $units = array_sum(array_column($rows, 'qty'));
        if (!$rows) {
            $errors['equipment'] = 'Please select the equipment to issue.';
        } elseif ($units > Loan::MAX_ITEMS_PER_ISSUE) {
            $errors['equipment'] = 'You can issue at most ' . Loan::MAX_ITEMS_PER_ISSUE . ' units at a time.';
        }

        // Each item: it must exist, appear only once, have 1 or more units, and a valid due date (not before today, not too far ahead)
        $items = [];                                   // equipment_id => ['due' => date, 'qty' => units]
        $equipmentModel = new Equipment();
        foreach ($rows as $row) {
            $equipment = $row['id'] > 0 ? $equipmentModel->findById($row['id']) : null;
            if (!$equipment) {
                $errors['equipment'] = 'Please select the equipment to issue.';
                continue;
            }
            if (isset($items[$row['id']])) {
                $errors['equipment'] = 'Each item can be added only once. Change its quantity instead.';
                continue;
            }
            if ($row['qty'] < 1) {
                $errors['equipment'] = 'Enter a quantity of 1 or more for ' . $equipment['name'] . '.';
            }

            $latest = date('Y-m-d', strtotime($today . ' +' . ((int) $equipment['default_loan_days'] + Loan::MAX_EXTENSION_DAYS) . ' days'));
            $due    = $row['due'];
            $d      = DateTime::createFromFormat('Y-m-d', $due);
            if (!$d || $d->format('Y-m-d') !== $due) {
                $errors['due'] = 'Please choose a due date for every item.';
            } elseif ($due < $today) {
                $errors['due'] = 'Due date cannot be earlier than the issue date.';
            } elseif ($due > $latest) {
                $errors['due'] = 'Due date is too far ahead for ' . $equipment['name'] . '. The latest allowed date is ' . date('j M Y', strtotime($latest)) . '.';
            }
            $items[$row['id']] = ['due' => $due, 'qty' => $row['qty']];
        }

        // Block the issue (FR10 / NFR09) - only when the fields above are fine
        if (!$errors) {
            $loanIds = [];
            $problem = (new Loan())->issueMany($borrowerId, $items, (int) Auth::user()['id'], $loanIds);
            if ($problem === null) {
                // Every issue is a batch: email the slip to the borrower and offer a printable copy
                $batchId = (int) ((new Loan())->findDetails($loanIds[0])['batch_id'] ?? 0);
                $slip    = $batchId > 0 ? $this->slipData($batchId) : null;
                $note    = $slip ? $this->emailIssueSlip($slip) : '';
                if ($slip) {
                    flash('slip_batch', (string) $batchId);          // the success pop-up gets a "Print Slip" button
                }
                flash('success', 'Equipment issued successfully.' . $note);
                $this->redirect('staff/loan?id=' . (int) $loanIds[0]);   // open the details of this issue (the Success pop-up shows there)
            }
            $errors['general'] = $problem;
        }

        // On errors: show the form again with what was typed
        $this->issueForm([
            'borrower_id'    => $borrower ? $borrowerId : 0,
            'borrower_label' => $borrower ? $borrower['full_name'] . ' (' . $borrower['student_staff_id'] . ')' : '',
            'items'          => $rows,
            'errors'         => $errors,
        ]);
    }


    /* =====================================================================
     * ISSUE SLIP - printable page and the email sent after an issue
     * ===================================================================== */

    public function slip(): void
    {
        // Printable Equipment Issue Slip for one issue (all items issued together)
        $this->requireRole(User::ROLE_STAFF);
        $slip = $this->slipData((int) ($_GET['batch'] ?? 0));
        if (!$slip) {
            flash('error', 'That issue could not be found.');
            $this->redirect('staff/issue-loan');
        }
        $this->view('staff/issue_slip', ['title' => 'Issue Slip ' . $slip['issue_ref'], 'slip' => $slip], 'print');
    }

    private function slipData(int $batchId): ?array
    {
        // Everything the slip needs, from the loans of one issue (null when the issue does not exist)
        $items = $batchId > 0 ? (new Loan())->batchLoans($batchId) : [];
        if (!$items) {
            return null;
        }
        $first = $items[0];

        // One slip line per item and due date: units of the same item due on the same day are shown once with their quantity
        // (e.g. "Biker 500 ml, Qty 2, Loan-047, Loan-048")
        $lines = [];
        foreach ($items as $it) {
            $key = $it['equipment_id'] . '|' . $it['due_date'];
            if (!isset($lines[$key])) {
                $lines[$key] = $it + ['qty' => 0, 'loan_refs' => []];
            }
            $lines[$key]['qty']++;
            $lines[$key]['loan_refs'][] = loan_ref((int) $it['loan_id']);
        }

        return [
            'issue_ref'        => batch_ref($batchId),
            'borrower_name'    => $first['borrower_name'],
            'student_staff_id' => $first['student_staff_id'],
            'borrower_email'   => $first['borrower_email'],
            'issued_by_name'   => $first['issued_by_name'],
            'issued_at'        => fmt_date_time($first['issue_date']),
            'items'            => $items,                  // one row per unit (loan)
            'lines'            => array_values($lines),    // grouped, for the slip table
            'total_units'      => count($items),
        ];
    }

    private function emailIssueSlip(array $slip): string
    {
        // Email the slip to the borrower. The issue is already saved, so a problem here only adds a short note to the message.
        $to = trim((string) $slip['borrower_email']);
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return ' The borrower has no valid email address, so no receipt was sent.';
        }

        ob_start();
        require APP_ROOT . '/views/partials/issue_slip.php';        // the same slip that is printed
        $html = ob_get_clean();

        $text = "Dear " . $slip['borrower_name'] . ",\n\nThe following equipment was issued to you (" . $slip['issue_ref'] . ", " . $slip['issued_at'] . "):\n\n";
        foreach ($slip['lines'] as $it) {
            $text .= '- ' . loan_nos($it['loan_refs']) . ': ' . $it['equipment_name'] . ' (' . $it['equipment_code'] . '), Qty ' . $it['qty'] . ', due ' . fmt_due($it['due_date'], $it['issue_date']) . "\n";
        }
        $text .= 'Total: ' . $slip['total_units'] . ($slip['total_units'] === 1 ? ' unit' : ' units') . "\n";
        $text .= "\nPlease return each item to the laboratory on or before its due date.\n\nUniversity Laboratory";

        // Sent after the page has reached the browser (Mailer::later), so issuing is not slowed down by the mail server
        Mailer::later($to, $slip['borrower_name'], 'Issue Receipt: Laboratory Equipment – ' . $slip['issue_ref'], $text, $html);
        return ' A receipt is being emailed to ' . $to . '.';
    }

    /* =====================================================================
     * ISSUE LOAN PAGE - borrower type-ahead (returns JSON for app.js)
     * ===================================================================== */

    public function borrowerLookup(): void
    {
        // Up to 8 borrowers matching the typed name or student/staff ID (at least 2 characters), or the full list when nothing is typed
        $this->requireRole(User::ROLE_STAFF);

        $term = trim($_GET['q'] ?? '');
        // Empty search = the full list for the drop-down (first 50 by name); otherwise at least 2 characters
        $rows = $term === '' ? (new Borrower())->lookup('', 50) : (strlen($term) >= 2 ? (new Borrower())->lookup($term) : []);

        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($rows);
        exit;
    }

    /* =====================================================================
     * ISSUE RECORDS PAGE - every issue, newest first, each opening its Loan Details
     * ===================================================================== */

    const RECORDS_PER_PAGE = 10;   // issues shown per page

    public function records(): void
    {
        // List the issues (one row per Issue Equipment action) with an optional search; click a row for Loan Details
        $this->requireRole(User::ROLE_STAFF);

        $loans = new Loan();
        $loans->refreshoverdueStatus();                       // keep the Overdue counts up to date (FR18)

        $q     = trim((string) ($_GET['q'] ?? ''));
        $pager = paginate($loans->countIssueRecords($q), (int) ($_GET['page'] ?? 1), self::RECORDS_PER_PAGE);

        $this->view('staff/issue_records', [
            'title'   => 'Equipment Loan Details',
            'crumb'   => 'Equipment Loan Details',
            'active'  => 'records',                           // no sidebar item: the page is reached from Quick Actions
            'user'    => Auth::user(),
            'q'       => $q,
            'records' => $loans->issueRecords($q, $pager['perPage'], $pager['offset']),
            'pager'   => $pager,
        ], 'staff');
    }

    /* =====================================================================
     * LOAN DETAILS PAGE - the issue (common details), its equipment rows with Return / Renew, and Renewal History
     * ===================================================================== */

    public function details(): void
    {
        // Show the issue this loan belongs to: the common details once, then every item with its Return / Renew buttons (UC07/UC08)
        $this->requireRole(User::ROLE_STAFF);

        $loans = new Loan();
        $loans->refreshoverdueStatus();          // make sure Active loans past their due date show as Overdue (FR18)

        $loanId = (int) ($_GET['id'] ?? $_POST['loan_id'] ?? 0);
        $loan   = $loans->findDetails($loanId);
        if (!$loan) {
            flash('error', 'That loan could not be found.');
            $this->redirect('staff/dashboard');
        }

        // Items issued together; a loan from before batches existed (or a single item) is just one row
        $items = $loan['batch_id'] ? $loans->batchLoans((int) $loan['batch_id']) : [$loan];
        foreach ($items as &$item) {
            $item['renew_block'] = $loans->renewBlockReason($item);     // null = it can be renewed
            $item['next_due']    = (new DateTime($item['due_date']))->modify('+' . (int) $item['default_loan_days'] . ' days')->format('Y-m-d');
        }
        unset($item);

        $this->view('staff/loan_details', [
            'title'       => 'Loan Details',
            'crumb'       => 'Loan Details',
            'active'      => 'records',
            'user'        => Auth::user(),
            'loan'        => $loan,                                     // the loan that was opened (highlighted in the table)
            'items'       => $items,
            'renewals'    => $loans->renewalsForLoans(array_column($items, 'loan_id')),
            'maxRenewals' => Loan::MAX_RENEWALS,
            'conditions'  => self::RETURN_CONDITIONS,
            'today'       => date('Y-m-d'),
            'slipBatch'   => (int) flash('slip_batch'),                // set right after an issue: the Print Slip button
            'success'     => flash('success'),
            'error'       => flash('error'),
        ], 'staff');
    }

    /* =====================================================================
     * LOAN DETAILS PAGE - process the return (UC07)
     * ===================================================================== */

    public function processReturn(): void
    {
        // Validate the return date and condition, then close the loan (FR12, FR13)
        $this->requireRole(User::ROLE_STAFF);
        $loanId = (int) ($_POST['loan_id'] ?? 0);
        if (!verify_csrf()) {
            flash('error', 'Your session has expired. Please try again.');
            $this->redirect('staff/loan?id=' . $loanId);
        }

        $loans = new Loan();
        $loan  = $loans->findDetails($loanId);
        if (!$loan) {
            flash('error', 'That loan could not be found.');
            $this->redirect('staff/dashboard');
        }

        $returnDate = trim($_POST['return_date'] ?? '');
        $condition  = $_POST['condition_status'] ?? '';

        $errors = $this->returnErrors($loan, $returnDate, $condition);

        // "Return All": every item of this issue that is still out (the server works out the list, so it cannot be changed in the browser)
        $returnAll = ($_POST['return_all'] ?? '') === '1';
        $ids = [$loanId];
        if ($returnAll) {
            $items = $loan['batch_id'] ? $loans->batchLoans((int) $loan['batch_id']) : [$loan];
            $ids   = array_map('intval', array_column(array_filter($items, fn($it) => $it['status'] !== 'Returned'), 'loan_id'));
            if (!$ids) {
                $errors['general'] = 'Return failed. All the items of this issue have already been returned.';
            }
        }

        if (!$errors) {
            $problem = $loans->processReturnMany($ids, $returnDate, $condition, (int) Auth::user()['id']);
            if ($problem === null) {
                $n    = count($ids);
                $note = LoanEmail::returnReceipt($ids, Auth::user()) ?? '';      // the borrower's return receipt (one email)
                flash('success', ($n === 1 ? 'Equipment returned successfully.' : $n . ' items returned successfully.') . $note);
                $this->redirect('staff/loan?id=' . $loanId);
            }
            $errors['general'] = $problem;       // e.g. the loan was already returned
        }
        // On errors (the pop-up already checks the fields, so this is rare): show the first message on the page
        flash('error', reset($errors));
        $this->redirect('staff/loan?id=' . $loanId);
    }

    private function returnErrors(array $loan, string $returnDate, string $condition): array
    {
        // The return rules shared by the page form and the JSON endpoint: valid date (FR12) and a known condition
        $errors = [];
        $d = DateTime::createFromFormat('Y-m-d', $returnDate);
        if (!$d || $d->format('Y-m-d') !== $returnDate) {
            $errors['return_date'] = 'Please choose the return date.';
        } elseif ($returnDate < substr($loan['issue_date'], 0, 10)) {
            $errors['return_date'] = 'Return date cannot be earlier than the issue date.';     // FR12
        } elseif ($returnDate > date('Y-m-d')) {
            $errors['return_date'] = 'Return date cannot be later than today.';
        }
        if (!in_array($condition, self::RETURN_CONDITIONS, true)) {
            $errors['condition_status'] = 'Please select the returned condition.';
        }
        return $errors;
    }

    /* =====================================================================
     * JSON API - return a loan: POST /staff/api/loan/return
     * Body (JSON): { "loan_id": 21, "return_date": "2026-11-28", "condition_status": "Good" }
     * Needs a staff session and the CSRF token (header X-CSRF-Token, or "csrf_token" in the body).
     * Always answers JSON: 200 returned, 400 bad JSON, 401 not logged in, 403 wrong role or bad token,
     * 404 loan not found, 409 already returned, 422 invalid fields.
     * ===================================================================== */

    public function apiReturn(): void
    {
        // Same rules as the Return pop-up, but JSON in and JSON out (no redirects)
        if (!Auth::check()) {
            $this->json(401, ['success' => false, 'message' => 'Please log in to continue.']);
        }
        if (Auth::user()['role'] !== User::ROLE_STAFF) {
            $this->json(403, ['success' => false, 'message' => 'Only laboratory staff can return equipment.']);
        }

        $body = json_decode((string) file_get_contents('php://input'), true);
        if (!is_array($body)) {
            $this->json(400, ['success' => false, 'message' => 'The request body must be valid JSON.']);
        }

        // CSRF: the token from the header or the body must match the session token
        $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($body['csrf_token'] ?? '');
        if (!is_string($token) || !hash_equals($_SESSION['csrf_token'] ?? '', $token)) {
            $this->json(403, ['success' => false, 'message' => 'Your session has expired. Please try again.']);
        }

        $rawId      = $body['loan_id'] ?? 0;
        $loanId     = (is_int($rawId) || (is_string($rawId) && ctype_digit($rawId))) ? (int) $rawId : 0;
        $returnDate = is_string($body['return_date'] ?? null) ? trim($body['return_date']) : '';
        $condition  = is_string($body['condition_status'] ?? null) ? $body['condition_status'] : '';

        $loans = new Loan();
        $loan  = $loanId > 0 ? $loans->findDetails($loanId) : null;
        if (!$loan) {
            $this->json(404, ['success' => false, 'message' => 'That loan could not be found.']);
        }

        $errors = $this->returnErrors($loan, $returnDate, $condition);
        if ($errors) {
            $this->json(422, ['success' => false, 'message' => 'Validation failed.', 'errors' => $errors]);
        }

        $problem = $loans->processReturn($loanId, $returnDate, $condition, (int) Auth::user()['id']);
        if ($problem !== null) {
            $this->json(409, ['success' => false, 'message' => $problem]);     // e.g. already returned
        }
        LoanEmail::returnReceipt([$loanId], Auth::user());                // the borrower's return receipt, the same as the page
        $this->json(200, [
            'success' => true,
            'message' => 'Equipment returned successfully.',
            'data'    => ['loan_id' => $loanId, 'status' => 'Returned', 'return_date' => $returnDate, 'condition_status' => $condition],
        ]);
    }

    private function json(int $status, array $payload): void
    {
        // Send a JSON answer with an HTTP status code and stop
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($payload);
        exit;
    }

    /* =====================================================================
     * LOAN DETAILS PAGE - renew the loan (UC08)
     * ===================================================================== */

    public function renew(): void
    {
        // Renew an eligible loan: the model re-checks eligibility inside the transaction (FR14, FR15)
        $this->requireRole(User::ROLE_STAFF);
        $loanId = (int) ($_POST['loan_id'] ?? 0);
        if (!verify_csrf()) {
            flash('error', 'Your session has expired. Please try again.');
            $this->redirect('staff/loan?id=' . $loanId);
        }

        $loans   = new Loan();
        $before  = $loans->findDetails($loanId);       // the due date before the renewal, for the email
        $problem = $loans->renew($loanId, (int) Auth::user()['id']);

        if ($problem !== null) {
            flash('error', $problem);
        } else {
            $note = $before ? (LoanEmail::renewalConfirmation([$loanId => $before['due_date']], Auth::user()) ?? '') : '';
            flash('success', 'Equipment renewed successfully.' . $note);
        }
        $this->redirect('staff/loan?id=' . $loanId);
    }

    public function renewAll(): void
    {
        // Renew All on Loan Details: renew every unit of this issue that can be renewed (each by its own loan period),
        // skip the ones that cannot (overdue, limit reached) and say which. Each unit is renewed and logged on its own,
        // using the same checks as the single Renew button.
        $this->requireRole(User::ROLE_STAFF);
        $loanId = (int) ($_POST['loan_id'] ?? 0);
        if (!verify_csrf()) {
            flash('error', 'Your session has expired. Please try again.');
            $this->redirect('staff/loan?id=' . $loanId);
        }

        $loans = new Loan();
        $loans->refreshoverdueStatus();                 // a unit that became overdue since the page was opened is skipped
        $loan  = $loans->findDetails($loanId);
        if (!$loan) {
            flash('error', 'That loan could not be found.');
            $this->redirect('staff/dashboard');
        }
        $items = $loan['batch_id'] ? $loans->batchLoans((int) $loan['batch_id']) : [$loan];

        $renewed = 0;
        $skipped = [];                                  // reason => number of units
        $prevDue = [];                                  // loan_id => due date before the renewal (for the email)
        foreach ($items as $it) {
            if ($it['status'] === 'Returned') {
                continue;                               // already back: not part of Renew All
            }
            $problem = $loans->renewBlockReason($it) ?? $loans->renew((int) $it['loan_id'], (int) Auth::user()['id']);
            if ($problem === null) {
                $renewed++;
                $prevDue[(int) $it['loan_id']] = $it['due_date'];
            } else {
                $reason = preg_replace('/^Renewal failed\. /', '', $problem);
                $skipped[$reason] = ($skipped[$reason] ?? 0) + 1;
            }
        }

        $notes = '';
        foreach ($skipped as $reason => $n) {
            $notes .= ' ' . $n . ($n === 1 ? ' unit' : ' units') . ' could not be renewed: ' . $reason;
        }
        if ($renewed > 0) {
            $notes .= LoanEmail::renewalConfirmation($prevDue, Auth::user()) ?? '';   // ONE confirmation email for all renewed units
        }
        if ($renewed === 0) {
            flash('error', 'Renewal failed. None of these items could be renewed. ' . implode(' ', array_keys($skipped)));
        } else {
            flash('success', $renewed . ($renewed === 1 ? ' unit' : ' units') . ' renewed successfully.' . $notes);
        }
        $this->redirect('staff/loan?id=' . $loanId);
    }
}
