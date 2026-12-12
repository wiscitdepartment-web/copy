<?php
declare(strict_types=1);

/**
 * Gmail SMTP email helper for sending employee credentials
 * Connects directly to Gmail so it works without a local sendmail binary.
 */

function gmail_smtp_expect_response($connection, array $expectedCodes): string
{
    $response = '';
    $responseCode = null;

    for ($lineNumber = 0; $lineNumber < 100; $lineNumber++) {
        $line = fgets($connection, 515);
        if ($line === false) {
            $metadata = stream_get_meta_data($connection);
            throw new RuntimeException(!empty($metadata['timed_out'])
                ? 'Timed out waiting for Gmail SMTP.'
                : 'Gmail SMTP closed the connection unexpectedly.');
        }

        if (!preg_match('/^(\d{3})([- ])/', $line, $matches)) {
            throw new RuntimeException('Gmail SMTP returned an invalid response.');
        }
        $code = (int) $matches[1];
        if ($responseCode !== null && $responseCode !== $code) {
            throw new RuntimeException('Gmail SMTP returned an inconsistent response.');
        }
        $responseCode = $code;
        $response .= $line;

        if ($matches[2] === ' ') {
            if (!in_array($responseCode, $expectedCodes, true)) {
                throw new RuntimeException('Gmail SMTP rejected a command (' . $responseCode . '): ' . trim($response));
            }
            return $response;
        }
    }

    throw new RuntimeException('Gmail SMTP response contained too many lines.');
}

function gmail_smtp_command($connection, string $command, array $expectedCodes): string
{
    if (preg_match('/[\r\n\0]/', $command)) {
        throw new RuntimeException('Invalid Gmail SMTP command.');
    }

    $message = $command . "\r\n";
    $written = 0;
    while ($written < strlen($message)) {
        $length = fwrite($connection, substr($message, $written));
        if ($length === false || $length === 0) {
            throw new RuntimeException('Could not write to Gmail SMTP.');
        }
        $written += $length;
    }

    return gmail_smtp_expect_response($connection, $expectedCodes);
}

function gmail_smtp_clean_header(string $value, string $name): string
{
    if (preg_match('/[\r\n\0]/', $value)) {
        throw new RuntimeException('Invalid ' . $name . ' email header.');
    }

    return trim($value);
}

function gmail_smtp_plain_text(string $html): string
{
    $html = preg_replace('/<(br|\/p|\/div|\/li|\/h[1-6])\b[^>]*>/i', "\n", $html) ?? $html;
    return trim(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
}

function gmail_smtp_resolve_from_email(string $configuredFrom, string $authenticatedAddress): string
{
    $authenticatedAddress = trim($authenticatedAddress);
    if (!filter_var($authenticatedAddress, FILTER_VALIDATE_EMAIL)) {
        throw new RuntimeException('GMAIL_ADDRESS must be a valid Gmail or Google Workspace email address.');
    }

    $configuredFrom = trim($configuredFrom);
    if ($configuredFrom === '' || !filter_var($configuredFrom, FILTER_VALIDATE_EMAIL)) {
        return $authenticatedAddress;
    }

    return $configuredFrom;
}

function gmail_smtp_build_message(string $to, string $from, string $fromName, string $subject, string $htmlContent, array $options = []): string
{
    foreach (['to' => $to, 'from' => $from] as $name => $address) {
        if (!filter_var($address, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Invalid email address in Gmail SMTP ' . $name . ' field.');
        }
    }

    $subject = gmail_smtp_clean_header($subject, 'subject');
    $fromName = gmail_smtp_clean_header($fromName, 'sender name');
    $replyTo = gmail_smtp_clean_header((string) ($options['reply_to'] ?? ''), 'reply-to');
    if ($replyTo !== '' && !filter_var($replyTo, FILTER_VALIDATE_EMAIL)) {
        throw new RuntimeException('Invalid reply-to email address.');
    }

    $boundary = 'dasw-' . bin2hex(random_bytes(16));
    $headers = [
        'Date: ' . date(DATE_RFC2822),
        'To: <' . $to . '>',
        'From: =?UTF-8?B?' . base64_encode($fromName) . '?= <' . $from . '>',
        'Subject: =?UTF-8?B?' . base64_encode($subject) . '?=',
        'MIME-Version: 1.0',
        'Content-Type: multipart/alternative; boundary="' . $boundary . '"',
    ];
    if ($replyTo !== '') {
        $headers[] = 'Reply-To: <' . $replyTo . '>';
    }
    foreach (($options['headers'] ?? []) as $header) {
        if (!is_string($header) || preg_match('/[\r\n\0]/', $header) || !preg_match('/^[A-Za-z0-9-]+:\s*.*$/', $header)) {
            throw new RuntimeException('Invalid custom email header.');
        }
        $headers[] = $header;
    }

    $plainContent = (string) ($options['text'] ?? gmail_smtp_plain_text($htmlContent));
    $body = '--' . $boundary . "\r\n"
        . "Content-Type: text/plain; charset=UTF-8\r\n"
        . "Content-Transfer-Encoding: base64\r\n\r\n"
        . chunk_split(base64_encode($plainContent), 76, "\r\n")
        . '--' . $boundary . "\r\n"
        . "Content-Type: text/html; charset=UTF-8\r\n"
        . "Content-Transfer-Encoding: base64\r\n\r\n"
        . chunk_split(base64_encode($htmlContent), 76, "\r\n")
        . '--' . $boundary . '--';

    return implode("\r\n", $headers) . "\r\n\r\n" . $body;
}

function gmail_smtp_write_data($connection, string $message): void
{
    $message = preg_replace('/\r\n|\r|\n/', "\r\n", $message) ?? $message;
    $message = preg_replace('/(^|\r\n)\./', '$1..', $message) ?? $message;
    if (!str_ends_with($message, "\r\n")) {
        $message .= "\r\n";
    }
    $message .= ".\r\n";

    $written = 0;
    while ($written < strlen($message)) {
        $length = fwrite($connection, substr($message, $written));
        if ($length === false || $length === 0) {
            throw new RuntimeException('Could not send the email body to Gmail SMTP.');
        }
        $written += $length;
    }
}

function gmail_smtp_send_email(string $to, string $subject, string $htmlContent, array $options = []): array
{
    $user = trim((string) (getenv('GMAIL_ADDRESS') ?: ''));
    $password = preg_replace('/\s+/', '', (string) (getenv('GMAIL_APP_PASSWORD') ?: ''));
    $fromName = (string) ($options['from_name'] ?? 'DASW');

    if ($user === '' || $password === '') {
        throw new RuntimeException('Set GMAIL_ADDRESS and GMAIL_APP_PASSWORD in the Vercel environment variables.');
    }
    if (!filter_var($user, FILTER_VALIDATE_EMAIL)) {
        throw new RuntimeException('GMAIL_ADDRESS must be a valid Gmail or Google Workspace email address.');
    }
    $configuredFrom = $options['from'] ?? getenv('GMAIL_FROM_EMAIL');
    $from = gmail_smtp_resolve_from_email((string) ($configuredFrom === false ? '' : $configuredFrom), $user);
    $message = gmail_smtp_build_message($to, $from, $fromName, $subject, $htmlContent, $options);

    $port = (int) (getenv('GMAIL_SMTP_PORT') ?: 587);
    if (!in_array($port, [465, 587], true)) {
        throw new RuntimeException('GMAIL_SMTP_PORT must be 587 (STARTTLS) or 465 (implicit TLS).');
    }
    if (!extension_loaded('openssl')) {
        throw new RuntimeException('The PHP OpenSSL extension is required for Gmail SMTP.');
    }

    $configuredTimeout = filter_var(getenv('GMAIL_SMTP_TIMEOUT'), FILTER_VALIDATE_INT);
    $timeout = min(20, max(3, $configuredTimeout === false ? 10 : $configuredTimeout));
    $context = stream_context_create([
        'ssl' => [
            'verify_peer' => true,
            'verify_peer_name' => true,
            'peer_name' => 'smtp.gmail.com',
            'SNI_enabled' => true,
        ],
    ]);
    $transport = $port === 465 ? 'ssl://' : 'tcp://';
    $connection = @stream_socket_client(
        $transport . 'smtp.gmail.com:' . $port,
        $errorCode,
        $errorMessage,
        $timeout,
        STREAM_CLIENT_CONNECT,
        $context
    );
    if ($connection === false) {
        throw new RuntimeException('Could not connect to smtp.gmail.com:' . $port . ($errorMessage !== '' ? ' (' . $errorMessage . ')' : ''));
    }

    stream_set_timeout($connection, $timeout);
    try {
        gmail_smtp_expect_response($connection, [220]);
        $ehloResponse = gmail_smtp_command($connection, 'EHLO localhost', [250]);
        if ($port === 587) {
            if (!preg_match('/^250[- ].*\bSTARTTLS\b/im', $ehloResponse)) {
                throw new RuntimeException('Gmail SMTP did not offer STARTTLS.');
            }
            gmail_smtp_command($connection, 'STARTTLS', [220]);
            if (stream_socket_enable_crypto($connection, true, STREAM_CRYPTO_METHOD_TLS_CLIENT) !== true) {
                throw new RuntimeException('Could not establish verified TLS with Gmail SMTP.');
            }
            gmail_smtp_command($connection, 'EHLO localhost', [250]);
        }

        gmail_smtp_command($connection, 'AUTH LOGIN', [334]);
        gmail_smtp_command($connection, base64_encode($user), [334]);
        try {
            gmail_smtp_command($connection, base64_encode($password), [235]);
        } catch (RuntimeException $e) {
            throw new RuntimeException('Gmail SMTP authentication failed. Check GMAIL_ADDRESS and use a Google App Password.', 0, $e);
        }

        gmail_smtp_command($connection, 'MAIL FROM:<' . $from . '>', [250]);
        gmail_smtp_command($connection, 'RCPT TO:<' . $to . '>', [250, 251]);
        gmail_smtp_command($connection, 'DATA', [354]);
        gmail_smtp_write_data($connection, $message);
        gmail_smtp_expect_response($connection, [250]);
        gmail_smtp_command($connection, 'QUIT', [221]);
    } finally {
        fclose($connection);
    }

    return ['success' => true, 'to' => $to];
}

function gmail_send_employee_credentials_email(string $to, string $name, string $username, string $password, string $loginUrl): void
{
    $name = htmlspecialchars($name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $username = htmlspecialchars($username, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $password = htmlspecialchars($password, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $loginUrl = htmlspecialchars($loginUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

    $html = <<<HTML
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Your DASW Account Credentials</title>
    <style>
        body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; max-width: 600px; margin: 0 auto; padding: 20px; }
        .container { background: #f5f5f5; padding: 30px; border-radius: 8px; }
        .header { background: #111418; color: #ffb300; padding: 20px; border-radius: 8px 8px 0 0; text-align: center; }
        .header h1 { margin: 0; font-size: 24px; }
        .content { background: #fff; padding: 30px; border-radius: 0 0 8px 8px; }
        .credential-box { background: #f9f9f9; border: 2px solid #ffb300; padding: 20px; border-radius: 8px; margin: 20px 0; }
        .credential-box p { margin: 10px 0; font-size: 16px; }
        .credential-box strong { color: #111418; }
        .button { display: inline-block; background: #ffb300; color: #111418; padding: 12px 30px; text-decoration: none; border-radius: 5px; font-weight: bold; margin-top: 20px; }
        .footer { text-align: center; margin-top: 30px; color: #666; font-size: 14px; }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>DASW - Employee Account</h1>
        </div>
        <div class="content">
            <p>Dear <strong>{$name}</strong>,</p>
            <p>Your DASW (Daily Attendance System Work) account has been created. You can now log in using the credentials below:</p>
            
            <div class="credential-box">
                <p><strong>Username (Employee ID):</strong> {$username}</p>
                <p><strong>Temporary Password:</strong> {$password}</p>
            </div>
            
            <p><strong>Important:</strong></p>
            <ul>
                <li>You must change your password on your first login</li>
                <li>Your username is your Employee ID (e.g. WISC-000123)</li>
                <li>Keep your credentials secure</li>
            </ul>
            
            <p style="text-align: center;">
                <a href="{$loginUrl}" class="button">Login to DASW</a>
            </p>
            
            <p>If you have any issues, please contact your HR or IT department.</p>
        </div>
        <div class="footer">
            <p>Warlen Industrial Sales Corporation<br>© 2026 DASW System</p>
        </div>
    </div>
</body>
</html>
HTML;

    $result = gmail_smtp_send_email($to, 'Your DASW Account Credentials', $html);
    error_log('Gmail SMTP email sent successfully to ' . $to . ': ' . json_encode($result));
}

function gmail_send_employee_email_update_notice(string $to, string $name, string $loginUrl): void
{
    $name = htmlspecialchars($name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $loginUrl = htmlspecialchars($loginUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

    $html = <<<HTML
<!DOCTYPE html>
<html>
<head><meta charset="UTF-8"><title>DASW account update</title></head>
<body style="font-family:Arial,sans-serif;line-height:1.6;color:#333">
    <p>Dear <strong>{$name}</strong>,</p>
    <p>The email address associated with your DASW account was updated by HR. This address will be used for future account messages.</p>
    <p>You can sign in to DASW here: <a href="{$loginUrl}">DASW login</a>.</p>
    <p>If you were not expecting this change, please contact HR.</p>
</body>
</html>
HTML;

    gmail_smtp_send_email($to, 'Your DASW account email was updated', $html);
}
