<?php
/**
 * CORE: LoanEmail - the student's copy of what staff did on Loan Details.
 *
 * Used by: LoanController (Return, Return All, the return API, Renew, Renew All).
 *
 *   returnReceipt()        "Return receipt" - the items that came back (date, condition, received by),
 *                          and what is still on loan from the same issue.
 *   renewalConfirmation()  "Renewal confirmed" - each renewed item with its previous and new due date.
 *
 * ONE email per action (Return All / Renew All = one email for all items). The return or renewal is already saved
 * before the email is sent, so a failed email never undoes it: the caller only adds a short note to its message.
 * Each item in the email gets a row in the notifications log (type Return / Renewal).
 */
class LoanEmail
{
    const RETURN  = 'Return';
    const RENEWAL = 'Renewal';

    /**
     * @param int[] $loanIds the loans that were just returned (one issue)
     * @return string|null   a short note for the staff member's message (" A return receipt is being emailed to ..."); null = nothing to say
     */
    public static function returnReceipt(array $loanIds, ?array $staff): ?string
    {
        $loans = new Loan();
        $done  = array_values(array_filter(array_map(fn($id) => $loans->findDetails((int) $id), $loanIds)));
        if (!$done) {
            return null;
        }
        $first = $done[0];
        $email = trim((string) $first['borrower_email']);
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ' The borrower has no valid email address, so no receipt was sent.';
        }

        // What is still out from the same issue (old loans issued before Issue Nos have nothing else)
        $still = [];
        if ($first['batch_id']) {
            foreach ($loans->batchLoans((int) $first['batch_id']) as $l) {
                if ($l['status'] !== 'Returned') {
                    $still[] = $l;
                }
            }
        }

        $ref     = self::issueRef($first);
        $count   = count($done);
        $subject = 'Return Receipt: Laboratory Equipment' . ($first['batch_id'] ? ' – ' . $ref : '');
        $intro   = 'This is your return receipt from the University Laboratory. ' . ($count === 1 ? 'The item below was' : 'The ' . $count . ' items below were') . ' returned.';

        $rows = self::lines($done, fn($l) => [fmt_date_time($l['return_date']), $l['return_condition'] ?: '—']);
        $left = self::lines($still, fn($l) => [fmt_due($l['due_date'], $l['issue_date'])]);

        // Plain-text copy
        $text = 'Dear ' . $first['borrower_name'] . ",\n\n" . $intro . "\n\n" . $ref . ' (issued ' . fmt_date($first['issue_date']) . ")\n";
        foreach ($rows as $r) {
            $text .= '  - ' . $r['nos'] . '  ' . $r['item'] . ($r['qty'] > 1 ? ' x ' . $r['qty'] : '') . ', returned ' . $r['cols'][0] . ', condition ' . $r['cols'][1] . "\n";
        }
        if ($staff) {
            $text .= "Received by: " . $staff['name'] . "\n";
        }
        if ($left) {
            $text .= "\nStill on loan from " . $ref . ":\n";
            foreach ($left as $r) {
                $text .= '  - ' . $r['nos'] . '  ' . $r['item'] . ($r['qty'] > 1 ? ' x ' . $r['qty'] : '') . ', due ' . $r['cols'][0] . "\n";
            }
            $text .= "Please return these on or before their due dates.\n";
        } elseif ($first['batch_id']) {
            $text .= "\nAll items of " . $ref . " are now returned.\n";
        }
        $text .= "\nThank you,\nUniversity Laboratory";

        // HTML copy
        $html = self::open($first['borrower_name'], $intro)
              . self::heading($ref, $first['issue_date'])
              . self::table(['Loan No', 'Equipment', 'Qty', 'Returned On', 'Condition'], $rows, '#e8f5ec')
              . ($staff ? '<p style="margin:8px 0 0;color:#6b7678;">Received by: ' . e($staff['name']) . '</p>' : '');
        if ($left) {
            $html .= '<p style="margin:18px 0 6px;"><strong>Still on loan from ' . e($ref) . '</strong></p>'
                   . self::table(['Loan No', 'Equipment', 'Qty', 'Due Date'], $left, '#ffffff')
                   . '<p>Please return these on or before their due dates.</p>';
        } elseif ($first['batch_id']) {
            $html .= '<p style="margin-top:14px;">All items of ' . e($ref) . ' are now returned.</p>';
        }
        $html .= self::close();

        return self::sendAndLog($done, self::RETURN, $staff, $email, $first['borrower_name'], $subject, $text, $html, 'A return receipt');
    }

    /**
     * @param array $previousDue loan_id => due date before the renewal, for the loans that were just renewed (one issue)
     * @return string|null       a short note for the staff member's message (" A renewal confirmation is being emailed to ..."); null = nothing to say
     */
    public static function renewalConfirmation(array $previousDue, ?array $staff): ?string
    {
        $loans = new Loan();
        $done  = [];
        foreach ($previousDue as $id => $prev) {
            $l = $loans->findDetails((int) $id);
            if ($l) {
                $done[] = $l + ['previous_due' => $prev];
            }
        }
        if (!$done) {
            return null;
        }
        $first = $done[0];
        $email = trim((string) $first['borrower_email']);
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ' The borrower has no valid email address, so no confirmation was sent.';
        }

        $ref     = self::issueRef($first);
        $count   = count($done);
        $max     = Loan::MAX_RENEWALS;
        $subject = 'Renewal Confirmation: Laboratory Equipment' . ($first['batch_id'] ? ' – ' . $ref : '');
        $intro   = ($count === 1 ? 'The loan of the item below was' : 'The loans of the ' . $count . ' items below were') . ' renewed. Please note the new due ' . ($count === 1 ? 'date.' : 'dates.');

        $rows = self::lines($done, fn($l) => [
            fmt_due($l['previous_due'], $l['issue_date']),
            fmt_due($l['due_date'], $l['issue_date']),
            $l['renewal_count'] . ' of ' . $max . ((int) $l['renewal_count'] >= $max ? ' (no more renewals)' : ''),
        ]);

        // Plain-text copy
        $text = 'Dear ' . $first['borrower_name'] . ",\n\n" . $intro . "\n\n" . $ref . ' (issued ' . fmt_date($first['issue_date']) . ")\n";
        foreach ($rows as $r) {
            $text .= '  - ' . $r['nos'] . '  ' . $r['item'] . ($r['qty'] > 1 ? ' x ' . $r['qty'] : '')
                   . ', new due date ' . $r['cols'][1] . ' (was ' . $r['cols'][0] . '), renewals ' . $r['cols'][2] . "\n";
        }
        if ($staff) {
            $text .= "Renewed by: " . $staff['name'] . "\n";
        }
        $text .= "\nPlease return each item on or before its new due date.\n\nThank you,\nUniversity Laboratory";

        // HTML copy
        $html = self::open($first['borrower_name'], $intro)
              . self::heading($ref, $first['issue_date'])
              . self::table(['Loan No', 'Equipment', 'Qty', 'Previous Due Date', 'New Due Date', 'Renewals'], $rows, '#e8f2f7', 4)
              . ($staff ? '<p style="margin:8px 0 0;color:#6b7678;">Renewed by: ' . e($staff['name']) . '</p>' : '')
              . '<p>Please return each item on or before its new due date.</p>'
              . self::close();

        return self::sendAndLog($done, self::RENEWAL, $staff, $email, $first['borrower_name'], $subject, $text, $html, 'A renewal confirmation');
    }

    /* ---------- shared pieces ---------- */

    private static function issueRef(array $l): string
    {
        return $l['batch_id'] ? batch_ref((int) $l['batch_id']) : ($l['loan_code'] ?: loan_ref((int) $l['loan_id']));
    }

    private static function lines(array $loans, callable $cols): array
    {
        // Units of the same item with the same values = one line with a Qty and a Loan No range ("Loan-047 – 048")
        $lines = [];
        foreach ($loans as $l) {
            $c  = $cols($l);
            $lk = $l['equipment_id'] . '|' . implode('|', $c);
            $lines[$lk]['item']    = $l['equipment_name'] . ' (' . $l['equipment_code'] . ')';
            $lines[$lk]['cols']    = $c;
            $lines[$lk]['codes'][] = $l['loan_code'] ?: loan_ref((int) $l['loan_id']);
        }
        foreach ($lines as &$line) {
            sort($line['codes'], SORT_NATURAL);
            $line['nos'] = loan_nos($line['codes']);
            $line['qty'] = count($line['codes']);
        }
        unset($line);
        return array_values($lines);
    }

    private static function open(string $name, string $intro): string
    {
        return '<div style="font-family:Arial,Helvetica,sans-serif;font-size:14px;color:#1f2a2c;">'
             . '<p>Dear ' . e($name) . ',</p><p>' . e($intro) . '</p>';
    }

    private static function heading(string $ref, string $issued): string
    {
        return '<p style="margin:18px 0 6px;"><strong>' . e($ref) . '</strong> <span style="color:#6b7678;">&middot; issued ' . e(fmt_date($issued)) . '</span></p>';
    }

    private static function table(array $heads, array $rows, string $bg, int $boldCol = -1): string
    {
        // One small table: Loan No, Equipment, Qty, then the extra columns of each line ($boldCol = index of a column to show in bold)
        $cell = 'border-top:1px solid #dfe6e7;';
        $html = '<table cellpadding="6" cellspacing="0" style="border-collapse:collapse;width:100%;max-width:680px;border:1px solid #dfe6e7;">'
              . '<tr style="background:#f3f8f8;text-align:left;">';
        foreach ($heads as $h) {
            $html .= '<th>' . e($h) . '</th>';
        }
        $html .= '</tr>';
        foreach ($rows as $r) {
            $html .= '<tr style="background:' . $bg . ';"><td style="' . $cell . '">' . e($r['nos']) . '</td>'
                   . '<td style="' . $cell . '">' . e($r['item']) . '</td><td style="' . $cell . '">' . $r['qty'] . '</td>';
            foreach ($r['cols'] as $i => $c) {
                $html .= '<td style="' . $cell . ($i + 3 === $boldCol ? 'font-weight:bold;' : '') . '">' . e($c) . '</td>';
            }
            $html .= '</tr>';
        }
        return $html . '</table>';
    }

    private static function close(): string
    {
        return '<p>Thank you,<br>University Laboratory</p></div>';
    }

    private static function sendAndLog(array $loans, string $type, ?array $staff, string $email, string $name, string $subject, string $text, string $html, string $what): string
    {
        // The email is sent after the page has reached the browser (Mailer::later), so the return / renewal is not slowed down.
        // A failed email shows as "Failed" on the Notifications page.
        Mailer::later($email, $name, $subject, $text, $html, function (?string $problem) use ($loans, $type, $staff, $email) {
            // Log one row per item. If the database has not been updated yet (add_activity_emails.sql), the email is
            // still sent and the return / renewal stays saved; only the log row is skipped.
            try {
                $log = new Notification();
                foreach ($loans as $l) {
                    $log->log((int) $l['loan_id'], $staff ? (int) $staff['id'] : null, $type, $l['due_date'], $email, $problem === null ? 'Sent' : 'Failed');
                }
            } catch (PDOException $e) {
                error_log('Activity email log skipped: ' . $e->getMessage());
            }
        });
        // Shown in the Success pop-up, the same way as the issue receipt and the reminder ("... is being emailed to name@...")
        return ' ' . $what . ' is being emailed to ' . $email . '.';
    }
}
