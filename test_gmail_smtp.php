<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/gmail_smtp.php';

header('Content-Type: text/plain; charset=UTF-8');
header('X-Accel-Buffering: no');
while (ob_get_level() > 0) {
    @ob_end_flush();
}
ob_implicit_flush(true);

// Check configuration without disclosing addresses or credentials.
$gmailAddress = getenv('GMAIL_ADDRESS');
$gmailAppPassword = getenv('GMAIL_APP_PASSWORD');
$fromEmail = getenv('GMAIL_FROM_EMAIL');
$smtpPort = (int) (getenv('GMAIL_SMTP_PORT') ?: 587);
$allowedTestEmail = trim((string) (getenv('GMAIL_SMTP_TEST_RECIPIENT') ?: ''));
$gmailSmtpTestEnabled = filter_var(getenv('GMAIL_SMTP_TEST_ENABLED') ?: 'false', FILTER_VALIDATE_BOOLEAN);
$testRequested = array_key_exists('test_email', $_GET);
$testEmail = is_string($_GET['test_email'] ?? null) ? trim($_GET['test_email']) : '';
if ($testRequested && !$gmailSmtpTestEnabled) {
    http_response_code(503);
} elseif ($testRequested && ($allowedTestEmail === '' || strcasecmp($testEmail, $allowedTestEmail) !== 0)) {
    http_response_code(403);
}

echo "=== Gmail SMTP Setup Test ===\n\n";
echo "GMAIL_ADDRESS: " . ($gmailAddress ? "SET" : "NOT SET") . "\n";
echo "GMAIL_APP_PASSWORD: " . ($gmailAppPassword ? "SET" : "NOT SET") . "\n";
echo "GMAIL_FROM_EMAIL: " . ($fromEmail ? "SET" : "defaults to GMAIL_ADDRESS") . "\n";
echo "GMAIL_SMTP_PORT: " . $smtpPort . "\n\n";
echo "Gmail SMTP test sending: " . ($gmailSmtpTestEnabled ? "ENABLED" : "DISABLED") . "\n";
echo "Transport: direct TLS connection to smtp.gmail.com (no PHP mail() or sendmail required)\n\n";

// Test if we can send an email. Restrict this public endpoint to one configured recipient.
if ($testRequested && !$gmailSmtpTestEnabled) {
    echo "ERROR: No email was sent. SMTP testing is disabled.\n";
} elseif ($testRequested && ($allowedTestEmail === '' || strcasecmp($testEmail, $allowedTestEmail) !== 0)) {
    echo "ERROR: No email was sent. Configure GMAIL_SMTP_TEST_RECIPIENT and request only that exact address.\n";
} elseif ($testRequested && (!$gmailAddress || !$gmailAppPassword)) {
    echo "ERROR: Set GMAIL_ADDRESS and GMAIL_APP_PASSWORD in Vercel before testing.\n";
} elseif ($testRequested) {
    if (!filter_var($testEmail, FILTER_VALIDATE_EMAIL)) {
        echo "ERROR: GMAIL_SMTP_TEST_RECIPIENT must be a valid email address.\n";
    } else {
        echo "Sending test email to the configured test recipient.\n\n";
        flush();

        try {
            $result = gmail_smtp_send_email(
                $testEmail,
                'DASW - Gmail SMTP Test Email',
                '<h1>Test Email</h1><p>This is a test email from DASW to verify Gmail SMTP is working.</p>'
            );
            echo "SUCCESS: Email sent!\n";
            echo "Response: " . json_encode($result, JSON_PRETTY_PRINT) . "\n";
        } catch (Throwable $e) {
            echo "ERROR: " . $e->getMessage() . "\n";
        }
    }
} else {
    echo "To enable a restricted test, set GMAIL_SMTP_TEST_ENABLED=true and GMAIL_SMTP_TEST_RECIPIENT in Vercel, then request that exact address as test_email.\n";
    echo "Set GMAIL_ADDRESS and GMAIL_APP_PASSWORD; GMAIL_FROM_EMAIL is optional and defaults to GMAIL_ADDRESS.\n";
}

echo "\n=== End Test ===\n";
