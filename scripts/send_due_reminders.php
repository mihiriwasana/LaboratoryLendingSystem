<?php
/**
 * DAILY SCRIPT: emails every borrower whose loan is due tomorrow (or today, if yesterday's run was missed).
 * ONE email per borrower: all their items that are due are listed together, by Issue No (see ReminderEmail).
 *
 * Preview only, sends nothing:  C:\xampp\php\php.exe scripts\send_due_reminders.php --preview
 * Send the emails:              C:\xampp\php\php.exe scripts\send_due_reminders.php
 */
if (PHP_SAPI !== 'cli') {
    exit('This script runs from the command line only.');
}

define('APP_ROOT', dirname(__DIR__) . '/app');
require_once APP_ROOT . '/config/config.php';
require_once APP_ROOT . '/core/helpers.php';
spl_autoload_register(function ($class) {
    foreach (['core', 'models'] as $folder) {
        $file = APP_ROOT . "/$folder/$class.php";
        if (file_exists($file)) {
            require_once $file;
            return;
        }
    }
});

$preview = in_array('--preview', $argv, true);
$loans   = new Loan();
$sent = $failed = $skipped = 0;

// Put the loans that need a reminder together per borrower
$byBorrower = [];
foreach ($loans->needingDueReminder() as $loanId) {
    $loan = $loans->findDetails($loanId);
    $byBorrower[(int) $loan['borrower_id']][] = $loan;
}

foreach ($byBorrower as $group) {
    $first = $group[0];
    $label = implode(', ', array_map(fn($l) => loan_ref((int) $l['loan_id']), $group))
           . ' to ' . $first['borrower_email'] . ' (' . count($group) . (count($group) === 1 ? ' item' : ' items') . ' in one email)';

    if (!filter_var(trim((string) $first['borrower_email']), FILTER_VALIDATE_EMAIL)) {
        echo "SKIPPED (invalid email) $label\n";
        $skipped++;
    } elseif ($preview) {
        echo "WOULD SEND $label\n";
    } elseif (ReminderEmail::sendGroup($group, ReminderEmail::DUE_SOON) === null) {
        echo "SENT $label\n";
        $sent++;
    } else {
        echo "FAILED $label\n";
        $failed++;
    }
}
echo date('Y-m-d H:i') . ($preview ? " Preview finished, nothing was sent.\n" : " Emails sent: $sent, Failed: $failed, Skipped: $skipped\n");
