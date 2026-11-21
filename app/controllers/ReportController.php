<?php
/**
 * REPORTS controller - Laboratory Staff only.
 *
 * Page: /staff/reports   View: app/views/staff/reports.php
 * Covers: FR24 all, active, returned, overdue and renewed reports with an optional date range; UC13.
 */
class ReportController extends Controller
{
    const PER_PAGE = 10;   // rows shown per page

    // Report types: key used in the URL => label (UC13 step 2)
    const TYPES = ['all' => 'All', 'active' => 'Active', 'returned' => 'Returned', 'overdue' => 'Overdue', 'renewals' => 'Renewed'];

    /* =====================================================================
     * REPORTS PAGE - filters + the generated report
     * ===================================================================== */

    public function index(): void
    {
        // Validate the filters (UC13 step 4); when they are fine, count and fetch one page of the report (step 5)
        $this->requireRole(User::ROLE_STAFF);

        $generated = isset($_GET['type']);                   // false on the first visit: only the filters are shown
        $t         = $_GET['type'] ?? 'all';
        $type      = (is_string($t) && isset(self::TYPES[$t])) ? $t : 'all';
        $from      = trim((string) ($_GET['from'] ?? ''));
        $to        = trim((string) ($_GET['to'] ?? ''));

        $errors = [];
        $rows   = [];
        $pager  = paginate(0, 1, self::PER_PAGE);

        if ($generated) {
            if ($type !== $t) {
                $errors['type'] = 'Please select a report type.';
            }
            foreach (['from' => $from, 'to' => $to] as $field => $value) {
                $d = DateTime::createFromFormat('Y-m-d', $value);
                if ($value !== '' && (!$d || $d->format('Y-m-d') !== $value)) {
                    $errors[$field] = 'Please enter a valid date.';
                }
            }
            if (!$errors && $from !== '' && $to !== '' && $to < $from) {
                $errors['to'] = 'End date cannot be earlier than the start date.';       // UC13 4a
            }

            if (!$errors) {
                $loans = new Loan();
                $loans->refreshoverdueStatus();              // so Active / Overdue reports are up to date (FR18)
                $pager = paginate($loans->countReport($type, $from, $to), (int) ($_GET['page'] ?? 1), self::PER_PAGE);
                $rows  = $loans->report($type, $from, $to, $pager['perPage'], $pager['offset']);
            }
        }

        $this->view('staff/reports', [
            'title'     => 'Loan Reports',
            'crumb'     => 'Reports',
            'active'    => 'reports',
            'user'      => Auth::user(),
            'types'     => self::TYPES,
            'type'      => $type,
            'from'      => $from,
            'to'        => $to,
            'errors'    => $errors,
            'ran'       => $generated && !$errors,
            'rows'      => $rows,
            'pager'     => $pager,
        ], 'staff');
    }
}
