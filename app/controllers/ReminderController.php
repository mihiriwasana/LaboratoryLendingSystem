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
        if ($loan['status'] !== 'Overdue') {                    // UC10 precondition
            flash('error', 'Reminders can only be sent for overdue loans.');
            $this->redirect('staff/dashboard');
        }

        // UC13 2a: the borrower must have a valid email address; nothing is sent or logged otherwise
        if (!filter_var(trim((string) $loan['borrower_email']), FILTER_VALIDATE_EMAIL)) {
            flash('error', $loan['borrower_name'] . ' has a missing or invalid email address. Please update the borrower record (Borrowers page) and try again.');
            $this->redirect('staff/dashboard');
        }

        // FR20: a reminder was already Sent today - only send again when the staff member confirmed it
        $notifications = new Notification();
        if (!$confirmed && $notifications->sentToday($loanId)) {
            flash('error', 'A reminder was already sent for this loan today. Please confirm if you want to send another.');
            $this->redirect('staff/dashboard');
        }

        // UC10 step 3: compose the email (borrower name, equipment, due date, days overdue)
        $staff   = Auth::user();
        $subject = 'Overdue equipment reminder: ' . $loan['equipment_name'] . ' (' . $loan['equipment_code'] . ')';
        $body    = "Dear " . $loan['borrower_name'] . ",\n\n"
                 . "This is a reminder from the University Laboratory that the following equipment is overdue:\n\n"
                 . "Equipment: " . $loan['equipment_name'] . " (" . $loan['equipment_code'] . ")\n"
                 . "Due date: " . $loan['due_date'] . "\n"
                 . "Days overdue: " . (int) $loan['days_overdue'] . "\n\n"
                 . "Please return the equipment to the laboratory as soon as possible.\n\n"
                 . "Thank you,\n" . $staff['name'] . "\nLaboratory Staff";

        // UC10 step 4: send it. FR21 / NFR08: record Sent or Failed, and keep the system working either way
        $problem = Mailer::send($loan['borrower_email'], $loan['borrower_name'], $subject, $body);
        $notifications->log($loanId, (int) $staff['id'], $loan['borrower_email'], $problem === null ? 'Sent' : 'Failed');

        if ($problem === null) {
            flash('success', 'Reminder sent to ' . $loan['borrower_email'] . '.');
        } else {
            flash('error', 'The email could not be sent. The attempt was recorded as Failed. Please try again later.');
        }
        $this->redirect('staff/dashboard');
    }
}
