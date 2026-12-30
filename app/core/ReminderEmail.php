<?php
/**
 * CORE: ReminderEmail - writes, sends and logs reminder emails (UC10, FR19, FR21).
 *
 * Used by: ReminderController (Send Reminder button) and scripts/send_due_reminders.php (daily automatic email).
 *
 * ONE email per borrower, never one per item. It lists ONLY the items the reminder is about (due soon, or overdue),
 * grouped by Issue No so the borrower can match them to their issue slip. Items that are not due are not mentioned.
 * Each loan in the email gets its own row in the notifications log.
 */
class ReminderEmail
{
    const OVERDUE  = 'Overdue';    // the due date has passed
    const DUE_SOON = 'DueSoon';    // advance reminder, before the due date

    /**
     * @param array $due  the loans to remind about (rows like Loan::findDetails), all for ONE borrower
     * @param bool  $background true = send after the page has reached the browser (Send Reminder button), so the
     *                          staff member does not wait for the mail server; the result then shows only in the log
     * @return string|null null when sent (or queued), or a short error text. Sent and Failed attempts are both logged.
     */
    public static function sendGroup(array $due, string $type, ?array $staff = null, bool $background = false): ?string
    {
        if (!$due) {
            return 'There is nothing to remind about.';
        }
        $first   = reset($due);
        $name    = $first['borrower_name'];
        $email   = trim((string) $first['borrower_email']);
        $count   = count($due);

        // The due items, grouped by Issue No (same item + same due date = one line with a Qty)
        $issues = [];
        foreach ($due as $l) {
            $ik = $l['batch_id'] ? 'B' . $l['batch_id'] : 'OLD';                     // old loans issued before Issue Nos: one group
            $issues[$ik]['ref']    = $l['batch_id'] ? batch_ref((int) $l['batch_id']) : 'Other items';
            $issues[$ik]['issued'] = min($issues[$ik]['issued'] ?? $l['issue_date'], $l['issue_date']);
            $issues[$ik]['batch']  = (bool) $l['batch_id'];
            $lk = $l['equipment_id'] . '|' . $l['due_date'];
            $issues[$ik]['lines'][$lk]['item']    = $l['equipment_name'] . ' (' . $l['equipment_code'] . ')';
            $issues[$ik]['lines'][$lk]['due']     = $l['due_date'];
            $issues[$ik]['lines'][$lk]['days']    = (int) $l['days_overdue'];
            $issues[$ik]['lines'][$lk]['codes'][] = $l['loan_code'] ?: loan_ref((int) $l['loan_id']);
        }
        uasort($issues, fn($a, $b) => strcmp($a['issued'], $b['issued']));      // oldest issue first
        foreach ($issues as &$g) {
            uasort($g['lines'], fn($a, $b) => strcmp($a['due'], $b['due']));      // inside an issue: earliest due date first
        }
        unset($g);
        // Subject ends with the Issue Nos, e.g. " – Issue-006" (up to two, then "and more"), so the borrower can match it to the issue slip
        $refs   = array_values(array_filter(array_map(fn($g) => $g['batch'] ? $g['ref'] : '', $issues)));
        $refTxt = $refs ? ' – ' . implode(', ', array_slice($refs, 0, 2)) . (count($refs) > 2 ? ' and more' : '') : '';

        // Wording
        $itemsWord = $count === 1 ? '1 item' : $count . ' items';
        if ($type === self::OVERDUE) {
            $subject = 'Overdue Notice: Laboratory Equipment' . $refTxt;
            $intro   = 'This is a reminder from the University Laboratory that ' . ($count === 1 ? 'the item below is' : 'the ' . $itemsWord . ' below are') . ' overdue.';
            $request = 'Please return ' . ($count === 1 ? 'it' : 'them') . ' to the laboratory as soon as possible.';
        } else {
            $days    = array_unique(array_map(fn($l) => -(int) $l['days_overdue'], $due));
            sort($days);
            // "tomorrow", "today and tomorrow", or "soon" when the items fall on more than two days
            $when    = count($days) <= 2 ? implode(' and ', array_map(fn($d) => self::dueText((int) $d), $days)) : 'soon';
            $subject = 'Due Date Reminder: Laboratory Equipment' . $refTxt;      // when it is due is in the email itself
            $intro   = 'This is a reminder from the University Laboratory that ' . ($count === 1 ? 'the item below is' : 'the ' . $itemsWord . ' below are') . ' due ' . $when . '.';
            $request = 'Please return or renew ' . ($count === 1 ? 'it' : 'them') . ' on or before the due date.';
        }
        $mark = function (array $line) use ($type): string {
            // The note next to each item: "OVERDUE, 4 days late" or "DUE TOMORROW"
            return $type === self::OVERDUE
                ? 'OVERDUE, ' . $line['days'] . ($line['days'] === 1 ? ' day' : ' days') . ' late'
                : 'DUE ' . strtoupper(self::dueText(-$line['days']));
        };
        $sign = $staff ? $staff['name'] . "\nLaboratory Staff" : 'University Laboratory';

        // Plain-text copy
        $text = 'Dear ' . $name . ",\n\n" . $intro . "\n\n";
        foreach ($issues as $g) {
            $text .= $g['ref'] . ($g['batch'] ? ' (issued ' . fmt_date($g['issued']) . ')' : '') . "\n";
            foreach ($g['lines'] as $line) {
                $qty   = count($line['codes']);
                $text .= '  - ' . loan_nos($line['codes']) . '  ' . $line['item'] . ($qty > 1 ? ' x ' . $qty : '')
                       . ', due ' . fmt_date($line['due']) . '  [' . $mark($line) . "]\n";
            }
            $text .= "\n";
        }
        $text .= $request . "\n\nThank you,\n" . $sign;

        // HTML copy: one small table per issue
        $color = $type === self::OVERDUE ? '#b42318' : '#9a6700';
        $bg    = $type === self::OVERDUE ? '#fdecea' : '#fff6db';
        $html  = '<div style="font-family:Arial,Helvetica,sans-serif;font-size:14px;color:#1f2a2c;">'
               . '<p>Dear ' . e($name) . ',</p><p>' . e($intro) . '</p>';
        foreach ($issues as $g) {
            $html .= '<p style="margin:18px 0 6px;"><strong>' . e($g['ref']) . '</strong>' . ($g['batch'] ? ' <span style="color:#6b7678;">&middot; issued ' . e(fmt_date($g['issued'])) . '</span>' : '') . '</p>'
                   . '<table cellpadding="6" cellspacing="0" style="border-collapse:collapse;width:100%;max-width:620px;border:1px solid #dfe6e7;">'
                   . '<tr style="background:#f3f8f8;text-align:left;"><th>Loan No</th><th>Equipment</th><th>Qty</th><th>Due Date</th><th></th></tr>';
            foreach ($g['lines'] as $line) {
                $style = ' style="background:' . $bg . ';"';
                $html .= '<tr' . $style . '><td style="border-top:1px solid #dfe6e7;">' . e(loan_nos($line['codes'])) . '</td>'
                       . '<td style="border-top:1px solid #dfe6e7;">' . e($line['item']) . '</td>'
                       . '<td style="border-top:1px solid #dfe6e7;">' . count($line['codes']) . '</td>'
                       . '<td style="border-top:1px solid #dfe6e7;">' . e(fmt_date($line['due'])) . '</td>'
                       . '<td style="border-top:1px solid #dfe6e7;color:' . $color . ';">' . e($mark($line)) . '</td></tr>';
            }
            $html .= '</table>';
        }
        $html .= '<p>' . e($request) . '</p><p>Thank you,<br>' . nl2br(e($sign)) . '</p></div>';

        // FR21: one log row per reminded loan, so each loan shows "Sent today" on the dashboard
        $logAll = function (?string $problem) use ($due, $staff, $type, $email) {
            $log = new Notification();
            foreach ($due as $l) {
                $log->log((int) $l['loan_id'], $staff ? (int) $staff['id'] : null, $type, $l['due_date'], $email, $problem === null ? 'Sent' : 'Failed');
            }
        };
        if ($background) {
            Mailer::later($email, $name, $subject, $text, $html, $logAll);   // logged once the mail server has answered
            return null;
        }
        $problem = Mailer::send($email, $name, $subject, $text, $html);
        $logAll($problem);
        return $problem;
    }

    public static function send(array $loan, string $type, ?array $staff = null): ?string
    {
        // One loan only (kept for older callers): the same email with a single item
        return self::sendGroup([$loan], $type, $staff);
    }

    public static function dueText(int $daysLeft): string
    {
        // 0 = "today", 1 = "tomorrow", 3 = "in 3 days"
        return $daysLeft <= 0 ? 'today' : ($daysLeft === 1 ? 'tomorrow' : 'in ' . $daysLeft . ' days');
    }
}
