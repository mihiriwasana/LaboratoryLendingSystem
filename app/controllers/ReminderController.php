<?php
/**
 * SEND REMINDER controller - Laboratory Staff only.
 *
 * Pop-up on: /staff/dashboard (Overdue Loans table)   Action: POST /staff/reminder/send
 * Covers: FR19 staff-triggered overdue email, FR20 duplicate warning, FR21 log each attempt;
 *         UC10; NFR08 email failure handling.
 */
class ReminderController extends Controller
{
    /* =====================================================================
     * SEND REMINDER - email the borrower about an overdue loan and log the attempt
     * ===================================================================== */

    public function send(): void
    {
        // Check the loan is overdue, warn about a duplicate, send the email, then log Sent or Failed (UC10)
        $this->requireRole(User::ROLE_STAFF);
        if (!verify_csrf()) {
            flash('error', 'Your session has expired. Please try again.');
            $this->redirect('staff/dashboard');
        }

        $loanId    = (int) ($_POST['loan_id'] ?? 0);
        $confirmed = ($_POST['confirm_duplicate'] ?? '') === '1';

        $loans = new Loan();
        $loans->refreshoverdueStatus();
        $loan = $loans->findDetails($loanId);

        if (!$loan) {
            flash('error', 'That loan could not be found.');
            $this->redirect('staff/dashboard');
        }
        // The loan decides the type: Overdue, or DueSoon when it is due within the next few days
        $daysLeft = -(int) $loan['days_overdue'];
        if ($loan['status'] === 'Overdue') {                    // UC10 precondition
            $type = ReminderEmail::OVERDUE;
        } elseif ($loan['status'] === 'Active' && $daysLeft <= StaffDashboardController::DUE_SOON_DAYS) {
            $type = ReminderEmail::DUE_SOON;
        } else {
            flash('error', 'Reminders can only be sent for loans that are overdue or due soon.');
            $this->redirect('staff/dashboard');
        }

        // UC13 2a: the borrower must have a valid email address; nothing is sent or logged otherwise
        if (!filter_var(trim((string) $loan['borrower_email']), FILTER_VALIDATE_EMAIL)) {
            flash('error', $loan['borrower_name'] . ' has a missing or invalid email address. Please update the borrower record (Borrowers page) and try again.');
            $this->redirect('staff/dashboard');
        }

        // FR20: a reminder was already Sent today - only send again when the staff member confirmed it
        $status = (new Notification())->statusByLoan($type)[$loanId] ?? null;
        if (!$confirmed && reminded_today($status)) {
            flash('error', 'A reminder was already sent for this loan today. Please confirm if you want to send another.');
            $this->redirect('staff/dashboard');
        }

        // UC10 steps 3-4: write, send and log the email (FR21 / NFR08: Sent or Failed is recorded either way)
        $problem = ReminderEmail::send($loan, $type, Auth::user());

        if ($problem === null) {
            flash('success', 'Reminder sent to ' . $loan['borrower_email'] . '.');
        } else {
            flash('error', 'The email could not be sent. The attempt was recorded as Failed. Please try again later.');
        }
        $this->redirect('staff/dashboard');
    }
}
