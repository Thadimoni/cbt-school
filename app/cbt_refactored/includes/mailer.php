<?php
/**
 * Outbound email helper (SMTP via PHPMailer). Configuration comes entirely
 * from the environment — see the SMTP_* keys in .env.example.
 *
 * Requires `composer install` to have been run (vendor/autoload.php).
 */

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception as PHPMailerException;

/**
 * Send the admin password-reset email. Returns true on success.
 * Failures are logged, never shown to the visitor (we don't want to leak
 * whether an account/email exists via error messages).
 */
function send_password_reset_email(string $toEmail, string $toName, string $resetLink): bool
{
    $autoload = __DIR__ . '/../vendor/autoload.php';
    if (!is_file($autoload)) {
        error_log('mailer.php: vendor/autoload.php missing — run `composer install`.');
        return false;
    }
    require_once $autoload;

    if (!class_exists(PHPMailer::class)) {
        error_log('mailer.php: PHPMailer not installed — run `composer install`.');
        return false;
    }

    $mail = new PHPMailer(true);

    try {
        $mail->isSMTP();
        $mail->Host       = env('SMTP_HOST', '');
        $mail->SMTPAuth   = true;
        $mail->Username   = env('SMTP_USER', '');
        $mail->Password   = env('SMTP_PASS', '');
        $secure           = strtolower(env('SMTP_SECURE', 'tls')); // 'tls' or 'ssl'
        $mail->SMTPSecure = $secure === 'ssl' ? PHPMailer::ENCRYPTION_SMTPS : PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = (int) env('SMTP_PORT', 587);

        $mail->setFrom(env('SMTP_FROM', 'no-reply@example.com'), env('SMTP_FROM_NAME', 'CBT System'));
        $mail->addAddress($toEmail, $toName);

        $mail->isHTML(true);
        $mail->Subject = 'Reset your admin password';
        $safeLink = htmlspecialchars($resetLink, ENT_QUOTES, 'UTF-8');
        $mail->Body = "
            <p>A password reset was requested for your admin account.</p>
            <p><a href=\"{$safeLink}\">Click here to set a new password</a></p>
            <p>This link expires in 30 minutes and can only be used once.
            If you didn't request this, you can safely ignore this email.</p>
        ";
        $mail->AltBody = "A password reset was requested for your admin account.\n"
            . "Open this link within 30 minutes to set a new password:\n{$resetLink}\n\n"
            . "If you didn't request this, you can ignore this email.";

        $mail->send();
        return true;
    } catch (PHPMailerException $e) {
        error_log('mailer.php: failed to send reset email: ' . $mail->ErrorInfo);
        return false;
    }
}
