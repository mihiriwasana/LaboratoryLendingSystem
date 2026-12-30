<?php
/**
 * STAFF DASHBOARD controller - Laboratory Staff home page (placeholder until the UI is built).
 *
 * Page: /staff/dashboard   View: app/views/staff/dashboard.php
 * (The administrator's page is AdminController -> /admin/dashboard.)
 */
class StaffDashboardController extends Controller
{
    // "Due soon" = due from today up to this many days ahead (FR17): 1 = today and tomorrow, the loans the 8 AM reminder email is about.
    const DUE_SOON_DAYS = 1;

    public function dashboard(): void
    {
        // Show the staff dashboard; only logged-in Laboratory Staff are allowed
        $this->requireRole(User::ROLE_STAFF);

        $loans = new Loan();
        $equipment = new Equipment();

        //update active loans  that are past their due date to overdue (FR16)
        $loans->refreshoverdueStatus();

        // Units across all equipment (an item with quantity 5 counts as 5): available / on loan / reserved / damaged
        $units = $equipment->unitTotals();

        $this->view('staff/dashboard', [
            'title' => 'Staff Dashboard',
            'crumb' => 'Dashboard',
            'active' => 'dashboard',   // highlights Dashboard in the staff sidebar
            'user'  => Auth::user(),
            //summary cards
            'availableCount' => $units['available'],
            'onLoanCount'    => $units['on_loan'],
            'reservedCount'  => $units['reserved'],
            'damagedCount'   => $units['damaged'],
            'overdueCount'   => $loans->countByStatus('Overdue'),
            'dueSoonCount'   => $loans->countDueSoon(self::DUE_SOON_DAYS),
            //bar chart: issued / returned per day for the last 7 days
            'activity'       => $loans->activityLastDays(7),
            //tables
            'overdueLoans' => $loans->overdueList(),
            'dueSoonLoans' => $loans->dueSoonList(self::DUE_SOON_DAYS),
            //Reminder status of each loan: shown in the Last Reminder column and used for the duplicate warning (FR20)
            'overdueReminders' => (new Notification())->statusByLoan(ReminderEmail::OVERDUE),
            'dueSoonReminders' => (new Notification())->statusByLoan(ReminderEmail::DUE_SOON),
            'success'       => flash('success'),
            'error'         => flash('error'),


    ],'staff'); //staff <layout-staff class="php"></layout-staff>
    }
}
