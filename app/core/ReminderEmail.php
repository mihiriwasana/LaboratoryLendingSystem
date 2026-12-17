<?php
/**
 * CORE: ReminderEmail - writes, sends and logs one reminder email (UC10, FR19, FR21).
 *
 * Used by: ReminderController (Send Reminder button) and scripts/send_due_reminders.php (daily automatic email).
 */
class ReminderEmail
{
    const OVERDUE  = 'Overdue';    // the due date has passed
    const DUE_SOON = 'DueSoon';    // advance reminder, before the due date

    public static function send(array $loan, string $type, ?array $staff = null): ?string
    {
        // $loan comes from Loan::findDetails(). $staff is the logged-in user, or null for the automatic email.
        // Returns null when sent, or a short error text. Sent and Failed attempts are both logged.
        $item = $loan['equipment_name'] . ' (' . $loan['equipment_code'] . ')';
        $days = (int) $loan['days_overdue'];            // above 0 = days late, below 0 = days left

        if ($type === self::OVERDUE) {
            $subject = 'Overdue equipment reminder: ' . $item;
            $intro   = 'This is a reminder from the University Laboratory that the following equipment is overdue:';
            $extra   = 'Days overdue: ' . $days . "\n";
            $request = 'Please return the equipment to the laboratory as soon as possible.';
        } else {
            $when    = self::dueText(-$days);
            $subject = 'Equipment due ' . $when . ': ' . $item;
            $intro   = 'This is a reminder from the University Laboratory that the following equipment is due ' . $when . ':';
            $extra   = '';
            $request = 'Please return or renew it on or before the due date.';
        }

        $body = 'Dear ' . $loan['borrower_name'] . ",\n\n"
              . $intro . "\n\n"
              . 'Equipment: ' . $item . "\n"
              . 'Due date: ' . fmt_date($loan['due_date']) . "\n"
              . $extra . "\n"
              . $request . "\n\n"
              . "Thank you,\n" . ($staff ? $staff['name'] . "\nLaboratory Staff" : 'University Laboratory');

        $email   = trim((string) $loan['borrower_email']);
        $problem = Mailer::send($email, $loan['borrower_name'], $subject, $body);

        (new Notification())->log((int) $loan['loan_id'], $staff ? (int) $staff['id'] : null, $type,
            $loan['due_date'], $email, $problem === null ? 'Sent' : 'Failed');
        return $problem;
    }

    public static function dueText(int $daysLeft): string
    {
        // 0 = "today", 1 = "tomorrow", 3 = "in 3 days"
        return $daysLeft <= 0 ? 'today' : ($daysLeft === 1 ? 'tomorrow' : 'in ' . $daysLeft . ' days');
    }
}
