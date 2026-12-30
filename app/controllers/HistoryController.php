<?php
/**
 * BORROWER HISTORY controller - Laboratory Staff only.
 *
 * Page: /staff/history   View: app/views/staff/history.php
 * Covers: FR23 search a borrower and view their current, returned, renewed and overdue loans; UC12.
 * Before a borrower is chosen the page lists every borrower, the most recent issue first; the search narrows that list.
 */
class HistoryController extends Controller
{
    // Filter buttons above the table: key used in the URL => label
    const FILTERS = ['all' => 'All', 'current' => 'Active', 'overdue' => 'Overdue', 'returned' => 'Returned', 'renewed' => 'Renewed'];

    /* =====================================================================
     * BORROWER HISTORY PAGE - search a borrower, then show their loans
     * ===================================================================== */

    public function index(): void
    {
        // Find the borrower (?borrower=ID, or a search ?q=...) and list their loans with the chosen filter
        $this->requireRole(User::ROLE_STAFF);

        $loans     = new Loan();
        $borrowers = new Borrower();
        $loans->refreshoverdueStatus();          // keep Overdue statuses up to date (FR18)

        $q          = trim($_GET['q'] ?? '');
        $borrowerId = (int) ($_GET['borrower'] ?? 0);
        $f          = $_GET['filter'] ?? 'all';
        $filter     = (is_string($f) && isset(self::FILTERS[$f])) ? $f : 'all';

        // One count per tab (units). Renewed overlaps the others: a renewed loan is also Active, Overdue or Returned.
        $counts   = ['all' => 0, 'current' => 0, 'overdue' => 0, 'returned' => 0, 'renewed' => 0];
        $allRows  = [];
        $borrower = null;
        $matches  = [];
        if ($borrowerId > 0) {
            $borrower = $borrowers->findById($borrowerId);          // chosen from the Borrowers page or a match list
        } elseif ($q !== '') {
            $matches = $borrowers->lookup($q, 10);                  // UC12 step 2: search by name or student/staff ID
            if (count($matches) === 1) {
                $borrower = $borrowers->findById((int) $matches[0]['borrower_id']);
            }
        }

        if ($borrower) {
            // All loans of this borrower: counted for the summary tiles, and listed when the filter is "All"
            $allRows = $loans->historyForBorrower((int) $borrower['borrower_id'], 'all');
            $counts['all'] = count($allRows);
            foreach ($allRows as $row) {
                $counts['renewed'] += (int) $row['renewal_count'] > 0 ? 1 : 0;
                if ($row['status'] === 'Active')        { $counts['current']++; }
                elseif ($row['status'] === 'Overdue')   { $counts['overdue']++; }
                elseif ($row['status'] === 'Returned')  { $counts['returned']++; }
            }
        }

        // No borrower chosen yet: the list of borrowers, the one with the most recent issue first (filtered by the search, 10 a page)
        $list      = [];
        $listPager = null;
        if (!$borrower) {
            $listPager = paginate($borrowers->countWithLoanSummary($q), (int) ($_GET['page'] ?? 1), 10);
            $list      = $borrowers->withLoanSummary($q, $listPager['perPage'], $listPager['offset']);
        }

        $this->view('staff/history', [
            'title'    => 'Borrower History',
            'crumb'    => 'Borrower History',
            'active'   => 'history',
            'user'     => Auth::user(),
            'q'        => $q,
            'searched' => $q !== '' || $borrowerId > 0,
            'borrower' => $borrower,
            'list'      => $list,
            'listPager' => $listPager,
            'filters'  => self::FILTERS,
            'filter'   => $filter,
            'counts'   => $counts,
            'maxRenewals' => Loan::MAX_RENEWALS,
            'page'     => (int) ($_GET['page'] ?? 1),
            'rows'     => !$borrower ? [] : ($filter === 'all' ? $allRows : $loans->historyForBorrower((int) $borrower['borrower_id'], $filter)),
        ], 'staff');
    }
}
