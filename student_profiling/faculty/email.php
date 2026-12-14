<?php
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require_once __DIR__ . '/../vendor/autoload.php';

// Define a compatible sendEmail() only if not already defined.
// Signature matches the one used in config.php to avoid redeclare/signature conflicts.
if (!function_exists('sendEmail')) {
    /**
     * @param string $toEmail
     * @param string $toName
     * @param string $subject
     * @param string $htmlBody
     * @param string $textBody
     * @param string|null $err (by-ref) error message on failure
     */
    function sendEmail(string $toEmail, string $toName, string $subject, string $htmlBody, string $textBody = '', ?string &$err = null): bool
    {
        $mail = new PHPMailer(true);
        try {
            $mail->isSMTP();
            $mail->SMTPAuth   = true;
            $mail->CharSet    = 'UTF-8';
            // Use constants if defined (from config.php), fallback to Gmail defaults
            $host = defined('SMTP_HOST') ? SMTP_HOST : 'smtp.gmail.com';
            $port = defined('SMTP_PORT') ? SMTP_PORT : 587;
            $user = defined('SMTP_USERNAME') ? SMTP_USERNAME : '';
            $pass = defined('SMTP_PASSWORD') ? SMTP_PASSWORD : '';

            $mail->Host       = $host;
            $mail->Port       = $port;
            $mail->Username   = $user;
            $mail->Password   = $pass;
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;

            // Sender defaults
            $fromEmail = defined('SMTP_USERNAME') ? SMTP_USERNAME : 'no-reply@example.test';
            $fromName  = defined('site_name') ? site_name : 'System';
            $mail->setFrom($fromEmail, $fromName);
            $mail->addReplyTo($fromEmail, 'No Reply');
            $mail->addAddress($toEmail, $toName);

            $mail->isHTML(true);
            $mail->Subject = $subject;
            $mail->Body    = $htmlBody;
            $mail->AltBody = $textBody ?: strip_tags($htmlBody);

            $mail->send();
            return true;
        } catch (Exception $e) {
            $err = $mail->ErrorInfo;
            error_log('Email sending failed: ' . $mail->ErrorInfo);
            return false;
        }
    }
}
?>