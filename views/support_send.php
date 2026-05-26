<?php
declare(strict_types=1);

header('Content-Type: application/json');

try {
    $user = current_user();
    if (!$user) {
        throw new RuntimeException('Unauthorized');
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new RuntimeException('Invalid request method');
    }

    $name = trim($_POST['name'] ?? '');
    $subject = trim($_POST['subject'] ?? '');
    $message = trim($_POST['message'] ?? '');

    if (empty($subject) || empty($message)) {
        throw new RuntimeException('Subject and message are required');
    }

    // Get user details for context
    $userEmail = $user['email'] ?? 'unknown@example.com';
    $userRole = $user['role'] ?? 'user';

    // Prepare email content
    $to = 'srahvan@hotmail.com';
    $emailSubject = '[CRM Support] ' . $subject;

    $emailBody = "
<html>
<head>
    <style>
        body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; }
        .container { max-width: 600px; margin: 0 auto; padding: 20px; }
        .header { background: #6c63ff; color: white; padding: 20px; border-radius: 5px 5px 0 0; }
        .content { background: #f9f9f9; padding: 20px; border: 1px solid #ddd; }
        .info { background: white; padding: 15px; margin: 10px 0; border-left: 4px solid #6c63ff; }
        .footer { text-align: center; padding: 15px; color: #666; font-size: 12px; }
    </style>
</head>
<body>
    <div class='container'>
        <div class='header'>
            <h2>🆘 New Support Request</h2>
        </div>
        <div class='content'>
            <div class='info'>
                <strong>From:</strong> {$name}<br>
                <strong>Email:</strong> {$userEmail}<br>
                <strong>Role:</strong> " . ucfirst($userRole) . "<br>
                <strong>Time:</strong> " . date('Y-m-d H:i:s') . "
            </div>
            <div class='info'>
                <strong>Subject:</strong><br>
                {$subject}
            </div>
            <div class='info'>
                <strong>Message:</strong><br>
                " . nl2br(htmlspecialchars($message)) . "
            </div>
        </div>
        <div class='footer'>
            This message was sent from the CRM Support System
        </div>
    </div>
</body>
</html>
";

    // Email headers
    $headers = [
        'MIME-Version: 1.0',
        'Content-type: text/html; charset=UTF-8',
        'From: CRM Support <noreply@crm.local>',
        'Reply-To: ' . $userEmail,
        'X-Mailer: PHP/' . phpversion()
    ];

    // Try to send email using mail() function
    $sent = mail($to, $emailSubject, $emailBody, implode("\r\n", $headers));

    if (!$sent) {
        // If mail() fails, try using the send_smtp_mail function if available
        require_once __DIR__ . '/../src/mailer.php';
        
        if (function_exists('send_smtp_mail')) {
            global $pdo;
            $error = null;
            $sent = send_smtp_mail($pdo, $to, 'Support Team', $emailSubject, $emailBody, $error);

            if (!$sent) {
                throw new RuntimeException('Failed to send email: ' . ($error ?? 'Unknown error'));
            }
        } else {
            throw new RuntimeException('Email service unavailable');
        }
    }

    echo json_encode([
        'success' => true,
        'message' => 'Your support request has been sent successfully! We\'ll get back to you soon.'
    ]);

} catch (Throwable $e) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
}
