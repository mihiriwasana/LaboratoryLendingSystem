<?php
/**
 * DAILY SCRIPT: emails every borrower whose loan is due tomorrow (or today, if yesterday's run was missed).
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

foreach ($loans->needingDueReminder() as $loanId) {
    $loan  = $loans->findDetails($loanId);
    $label = loan_ref($loanId) . ' to ' . $loan['borrower_email'] . ', due ' . $loan['due_date'];

    if (!filter_var(trim((string) $loan['borrower_email']), FILTER_VALIDATE_EMAIL)) {
        echo "SKIPPED (invalid email) $label\n";
        $skipped++;
    } elseif ($preview) {
        echo "WOULD SEND $label\n";
    } elseif (ReminderEmail::send($loan, ReminderEmail::DUE_SOON) === null) {
        echo "SENT $label\n";
        $sent++;
    } else {
        echo "FAILED $label\n";
        $failed++;
    }
}
echo date('Y-m-d H:i') . ($preview ? " Preview finished, nothing was sent.\n" : " Sent: $sent, Failed: $failed, Skipped: $skipped\n");
