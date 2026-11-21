<?php
/**
 * CORE: Mailer - sends one email through the SMTP server using PHPMailer (UC10, FR19, NFR08).
 *
 * Used by: ReminderController (overdue reminder emails), LoanController (issue slip email).
 * SMTP settings (host, port, user, password, sender) live in app/config/env.php, which is excluded from Git (NFR01).
 */
class Mailer
{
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
}
