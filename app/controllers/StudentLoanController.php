<?php
/**
 * STUDENT LOANS controller - a logged-in student sees the equipment they borrowed (read-only).
 *
 * Page: GET /student/loans   View: app/views/student/loans.php (inside layouts/student.php)
 * Only the logged-in student's own loans are shown: the borrower comes from the login session, never from the URL.
 * Returns and renewals are still done by Laboratory Staff at the lab.
 */
class StudentLoanController extends Controller
{
    public function index(): void
    {
        $student = $this->requireStudent();

        $loans = new Loan();
        $loans->refreshoverdueStatus();          // keep Overdue statuses up to date (FR18)

        // Same filter tabs as the staff Borrower History page
        $f      = $_GET['filter'] ?? 'all';
        $filter = (is_string($f) && isset(HistoryController::FILTERS[$f])) ? $f : 'all';

        $allRows = $loans->historyForBorrower((int) $student['id'], 'all');
        // One count per tab (units). Renewed overlaps the others: a renewed loan is also Active, Overdue or Returned.
        $counts  = ['all' => count($allRows), 'current' => 0, 'overdue' => 0, 'returned' => 0, 'renewed' => 0];
        foreach ($allRows as $row) {
            $counts['renewed'] += (int) $row['renewal_count'] > 0 ? 1 : 0;
            if ($row['status'] === 'Active')       { $counts['current']++; }
            elseif ($row['status'] === 'Overdue')  { $counts['overdue']++; }
            elseif ($row['status'] === 'Returned') { $counts['returned']++; }
        }

        // ?loan=ID (from a Collected reservation): show all, open that loan's issue and highlight its line.
        // Only a loan in this student's own list is used; anything else is ignored.
        $focus = (int) ($_GET['loan'] ?? 0);
        if ($focus > 0 && in_array($focus, array_map(fn($r) => (int) $r['loan_id'], $allRows), true)) {
            $filter = 'all';
        } else {
            $focus = 0;
        }

        // The view groups them by Issue No and puts issues with an overdue item first
        $rows = $filter === 'all' ? $allRows : $loans->historyForBorrower((int) $student['id'], $filter);

        $this->view('student/loans', [
            'title'       => 'My Loans',
            'active'      => 'loans',
            'student'     => $student,
            'filters'     => HistoryController::FILTERS,
            'filter'      => $filter,
            'counts'      => $counts,
            'rows'        => $rows,
            'focusLoan'   => $focus,
            'page'        => (int) ($_GET['page'] ?? 1),
            'maxRenewals' => Loan::MAX_RENEWALS,
            'error'       => flash('error'),
            'success'     => flash('success'),
        ], 'student');
    }
}
