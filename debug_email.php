<?php
// Debug script for email sending
require_once __DIR__ . '/src/db.php';
require_once __DIR__ . '/src/helpers.php'; // Assuming send_smtp_mail is here?

echo "Testing email...\n";

// Mock user and pdo if needed
if (!isset($pdo)) {
    echo "PDO not found via include, trying global.\n";
    global $pdo;
}

$to = 'srahvan@hotmail.com';
$subject = 'Test Email from Debug Script';
$message = 'This is a test.';

echo "Attempting mail()...\n";
$sent = @mail($to, $subject, $message);
echo "mail() result: " . ($sent ? "TRUE" : "FALSE") . "\n";

if (!$sent) {
    echo "mail() failed. Checking send_smtp_mail()...\n";
    if (function_exists('send_smtp_mail')) {
        echo "send_smtp_mail exists. Attempting...\n";
        $error = null;
        $smtpSent = send_smtp_mail($pdo, $to, 'Debug User', $subject, $message, $error);
        echo "send_smtp_mail result: " . ($smtpSent ? "TRUE" : "FALSE") . "\n";
        if (!$smtpSent) {
            echo "SMTP Error: " . $error . "\n";
        }
    } else {
        echo "send_smtp_mail function does NOT exist.\n";
    }
}
?>
