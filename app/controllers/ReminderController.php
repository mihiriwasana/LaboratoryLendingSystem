<?php
/**
 * SEND REMINDER controller - Laboratory Staff only.
 *
 * Pop-up on: /staff/dashboard (Loans to Follow Up)   Action: POST /staff/reminder/send
 * Covers: FR19 staff-triggered reminder email, FR20 duplicate warning (cooldown), FR21 log each attempt;
 *         UC10; NFR08 email failure handling.
 *
 * One dashboard row = one borrower (Overdue tab), or one borrower and one due date (Due in N Days tab).
 * Send Reminder on that row sends ONE email that lists only those items, grouped by Issue No.
 */
class ReminderController extends Controller
{
    /* =====================================================================
     * SEND REMINDER - email the borrower about the items of one row and log the attempt
     * ===================================================================== */

    public function send(): void
    {
        // Check the items are still overdue / due soon, warn about a reminder already sent today, send ONE email, log each item
        $this->requireRole(User::ROLE_STAFF);
        if (!verify_csrf()) {
            flash('error', 'Your session has expired. Please try again.');
            $this->redirect('staff/dashboard');
        }

        // The loans of the clicked row ("12,13,14"), and which tab it was on
        $ids       = array_values(array_unique(array_filter(array_map('intval', explode(',', (string) ($_POST['loan_ids'] ?? ''))))));
        $type      = ($_POST['type'] ?? '') === ReminderEmail::DUE_SOON ? ReminderEmail::DUE_SOON : ReminderEmail::OVERDUE;
        $confirmed = ($_POST['confirm_duplicate'] ?? '') === '1';

        $loans = new Loan();
        $loans->refreshoverdueStatus();
        $first = $ids ? $loans->findDetails($ids[0]) : null;
        if (!$first) {
            flash('error', 'That loan could not be found.');
            $this->redirect('staff/dashboard');
        }

        // Keep only the row's loans that are still in the same state (one may have been returned or renewed since the page loaded)
        $group = array_values(array_filter($loans->outstandingForBorrower((int) $first['borrower_id']), function ($l) use ($ids, $type) {
            if (!in_array((int) $l['loan_id'], $ids, true)) {
                return false;
            }
            return $type === ReminderEmail::OVERDUE
                ? $l['status'] === 'Overdue'
                : $l['status'] === 'Active' && -(int) $l['days_overdue'] <= StaffDashboardController::DUE_SOON_DAYS;
        }));
        if (!$group) {
            flash('error', 'Reminders can only be sent for loans that are overdue or due soon.');
            $this->redirect('staff/dashboard');
        }

        // UC13 2a: the borrower must have a valid email address; nothing is sent or logged otherwise
        if (!filter_var(trim((string) $first['borrower_email']), FILTER_VALIDATE_EMAIL)) {
            flash('error', $first['borrower_name'] . ' has a missing or invalid email address. Please update the borrower record (Borrowers page) and try again.');
            $this->redirect('staff/dashboard');
        }

        // FR20 cooldown: a reminder was already Sent today for one of these items - only send again when the staff member confirmed it
        $status    = (new Notification())->statusByLoan($type);
        $sentToday = array_filter($group, fn($l) => reminded_today($status[(int) $l['loan_id']] ?? null));
        if (!$confirmed && $sentToday) {
            flash('error', 'A reminder was already sent today for ' . (count($sentToday) === count($group) ? 'these items' : count($sentToday) . ' of these items') . '. Please confirm if you want to send another.');
            $this->redirect('staff/dashboard');
        }

        // UC10 steps 3-4: write, send and log the email (FR21 / NFR08: Sent or Failed is recorded for each loan either way)
        // Sent in the background (after the dashboard has reloaded), so the staff member does not wait for the mail server.
        // Last Reminder shows Sent or Failed once it has gone; a refresh of the dashboard shows it.
        $problem = ReminderEmail::sendGroup($group, $type, Auth::user(), true);

        if ($problem === null) {
            flash('success', 'Reminder is being sent to ' . $first['borrower_email'] . '.');
        } else {
            flash('error', 'The email could not be sent. The attempt was recorded as Failed. Please try again later.');
        }
        $this->redirect('staff/dashboard');
    }
}
