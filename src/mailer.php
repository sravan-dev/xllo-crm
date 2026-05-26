<?php
declare(strict_types=1);

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception as PHPMailerException;

function send_smtp_mail($pdo, string $toEmail, string $toName, string $subject, string $htmlBody, ?string &$error = null): bool {
    $error = null;
    // Read SMTP settings
    $host = get_setting($pdo, 'smtp_host', '');
    $port = (int)(get_setting($pdo, 'smtp_port', '587') ?: 587);
    $user = get_setting($pdo, 'smtp_user', '');
    $pass = get_setting($pdo, 'smtp_pass', '');
    $secure = get_setting($pdo, 'smtp_secure', 'tls'); // tls|ssl|empty
    $fromEmail = get_setting($pdo, 'smtp_from_email', $user ?: 'no-reply@example.com');
    $fromName = get_setting($pdo, 'smtp_from_name', app_setting('app_title', 'PIXMATE CRM'));

    if (!class_exists(PHPMailer::class)) {
        $error = 'Mailer library not found. Please run composer require phpmailer/phpmailer';
        return false;
    }

    try {
        $mail = new PHPMailer(true);
        $mail->isSMTP();
        $mail->Host = $host;
        $mail->SMTPAuth = true;
        $mail->Username = $user;
        $mail->Password = $pass;
        if ($secure) { $mail->SMTPSecure = $secure; }
        $mail->Port = $port;
        $mail->CharSet = 'UTF-8';

        $mail->setFrom($fromEmail, $fromName);
        $mail->addAddress($toEmail, $toName ?: $toEmail);
        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body = $htmlBody;

        $mail->send();
        return true;
    } catch (PHPMailerException $e) {
        $error = $e->getMessage();
        return false;
    } catch (Throwable $e) {
        $error = $e->getMessage();
        return false;
    }
}
