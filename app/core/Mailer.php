<?php
/**
 * CORE: Mailer - sends one email through the SMTP server using PHPMailer (UC10, FR19, NFR08).
 *
 * Used by: ReminderController (reminder emails), LoanController (issue slip), LoanEmail (return receipt, renewal confirmation),
 * StudentAuthController (account code), StudentReservationController (reservation confirmation).
 * later() sends an email after the page has reached the browser, so a slow mail server does not slow the page down.
 * SMTP settings (host, port, user, password, sender) live in app/config/env.php, which is excluded from Git (NFR01).
 */
class Mailer
{
    private static array $queue = [];      // emails waiting for the page to finish (see later())

    public static function send(string $toEmail, string $toName, string $subject, string $body, ?string $html = null): ?string
    {
        // Send one email: plain text, or HTML (with $body as the plain-text copy) when $html is given.
        // Returns null when the SMTP server accepted it, or a short error text when it did not.
        if (!defined('SMTP_HOST') || SMTP_HOST === '') {
            return 'Email settings are not configured.';
        }

        require_once APP_ROOT . '/lib/PHPMailer/Exception.php';
        require_once APP_ROOT . '/lib/PHPMailer/PHPMailer.php';
        require_once APP_ROOT . '/lib/PHPMailer/SMTP.php';

        $mail = new \PHPMailer\PHPMailer\PHPMailer(true);       // true = errors are thrown, so we can catch them
        try {
            $mail->isSMTP();
            $mail->Host       = SMTP_HOST;
            $mail->Port       = defined('SMTP_PORT') ? (int) SMTP_PORT : 587;
            $mail->SMTPAuth   = true;
            $mail->Username   = defined('SMTP_USER') ? SMTP_USER : '';
            $mail->Password   = defined('SMTP_PASS') ? SMTP_PASS : '';
            $mail->SMTPSecure = $mail->Port === 465
                ? \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS
                : \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
            $mail->Timeout    = 10;                             // give up after 10 seconds so the page never hangs
            $mail->CharSet    = 'UTF-8';

            $mail->setFrom(defined('SMTP_FROM') ? SMTP_FROM : SMTP_USER, defined('SMTP_FROM_NAME') ? SMTP_FROM_NAME : 'Laboratory');
            $mail->addAddress($toEmail, $toName);
            $mail->Subject = $subject;
            if ($html !== null) {
                $mail->isHTML(true);
                $mail->Body    = $html;
                $mail->AltBody = $body;                             // plain-text copy for mail programs that do not show HTML
            } else {
                $mail->Body = $body;
            }
            $mail->send();
            return null;
        } catch (\Throwable $e) {
            error_log('Email failed: ' . $e->getMessage());     // details go to the PHP error log, not to the screen
            return 'The email could not be sent.';
        }
    }

    public static function later(string $toEmail, string $toName, string $subject, string $body, ?string $html = null, ?callable $after = null): void
    {
        // Send the email once the page has reached the browser. Connecting to the mail server takes a few seconds, and
        // the action (issue, return, renew) is already saved, so the staff member does not need to wait for it.
        // $after(?string $problem) runs when the email has been sent or has failed, for example to write the log row.
        if (PHP_SAPI === 'cli') {                                   // scheduled script: no browser is waiting, so send now
            $problem = self::send($toEmail, $toName, $subject, $body, $html);
            if ($after) {
                $after($problem);
            }
            return;
        }
        if (!self::$queue) {
            register_shutdown_function([self::class, 'sendQueued']);
        }
        self::$queue[] = [$toEmail, $toName, $subject, $body, $html, $after];
    }

    public static function sendQueued(): void
    {
        // Runs when the page is finished: hand the whole response to the browser first, then send the waiting emails
        $out = '';
        while (ob_get_level() > 0) {
            $out = ob_get_clean() . $out;                           // collect everything still buffered, in order
        }
        if (!headers_sent()) {
            header('Content-Length: ' . strlen($out));              // tells the browser the page is complete
            header('Connection: close');
        }
        echo $out;
        flush();
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();                                  // free the session so the next page opens at once
        }
        ignore_user_abort(true);                                    // keep going even though the browser has moved on
        set_time_limit(120);

        foreach (self::$queue as [$toEmail, $toName, $subject, $body, $html, $after]) {
            $problem = self::send($toEmail, $toName, $subject, $body, $html);
            if ($after) {
                try {
                    $after($problem);
                } catch (\Throwable $e) {
                    error_log('After-email step failed: ' . $e->getMessage());
                }
            }
        }
        self::$queue = [];
    }
}
