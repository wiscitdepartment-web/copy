<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/gmail_smtp.php';

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};
$expectFailure = static function (callable $operation, string $messagePart) use ($assert): void {
    try {
        $operation();
    } catch (RuntimeException $e) {
        $assert(str_contains($e->getMessage(), $messagePart), 'Unexpected validation error: ' . $e->getMessage());
        return;
    }
    throw new RuntimeException('Expected validation failure was not raised.');
};

$assert(
    gmail_smtp_resolve_from_email('invalid sender value', 'sender@gmail.com') === 'sender@gmail.com',
    'An invalid optional sender should fall back to the authenticated Gmail address.'
);
$assert(
    gmail_smtp_resolve_from_email('', 'sender@gmail.com') === 'sender@gmail.com',
    'An empty optional sender should use the authenticated Gmail address.'
);
$assert(
    gmail_smtp_resolve_from_email('alias@example.com', 'sender@gmail.com') === 'alias@example.com',
    'A valid configured sender should be preserved.'
);
$expectFailure(
    static fn() => gmail_smtp_resolve_from_email('alias@example.com', 'invalid account'),
    'GMAIL_ADDRESS must be a valid'
);

$html = '<p>Welcome, staff.</p><p>Temporary password: abc123</p>';
$message = gmail_smtp_build_message(
    'staff@example.com',
    'sender@gmail.com',
    'DASW Team',
    'Your account credentials',
    $html,
    ['text' => 'Welcome, staff. Temporary password: abc123']
);
$assert(str_contains($message, 'Content-Type: multipart/alternative'), 'Email should include plain-text and HTML alternatives.');
$assert(str_contains($message, base64_encode('Welcome, staff. Temporary password: abc123')), 'Plain-text email body was not encoded.');
$assert(str_contains($message, base64_encode($html)), 'HTML email body was not encoded.');
$assert(str_contains($message, 'Subject: =?UTF-8?B?' . base64_encode('Your account credentials') . '?='), 'Email subject was not safely encoded.');

$expectFailure(
    static fn() => gmail_smtp_build_message("staff@example.com\r\nBcc: attacker@example.com", 'sender@gmail.com', 'DASW', 'Subject', $html),
    'Invalid email address'
);
$expectFailure(
    static fn() => gmail_smtp_build_message('staff@example.com', 'sender@gmail.com', 'DASW', "Subject\r\nBcc: attacker@example.com", $html),
    'Invalid subject'
);
$expectFailure(
    static fn() => gmail_smtp_build_message('staff@example.com', 'sender@gmail.com', 'DASW', 'Subject', $html, ['headers' => ["Bcc: attacker@example.com\r\nX-Test: injected"]]),
    'Invalid custom email header'
);

$response = fopen('php://temp', 'w+b');
fwrite($response, "250-smtp.gmail.com\r\n250 STARTTLS\r\n");
rewind($response);
$assert(str_contains(gmail_smtp_expect_response($response, [250]), '250 STARTTLS'), 'Multiline SMTP responses were not parsed.');
fclose($response);

$rejectedResponse = fopen('php://temp', 'w+b');
fwrite($rejectedResponse, "535-5.7.8 Authentication rejected\r\n535 5.7.8 Check credentials\r\n");
rewind($rejectedResponse);
$expectFailure(static fn() => gmail_smtp_expect_response($rejectedResponse, [235]), '535');
fclose($rejectedResponse);

$wire = fopen('php://temp', 'w+b');
gmail_smtp_write_data($wire, "First line\r\n.hidden line");
rewind($wire);
$wireData = stream_get_contents($wire);
$assert($wireData === "First line\r\n..hidden line\r\n.\r\n", 'SMTP DATA was not line-normalized and dot-stuffed correctly.');
fclose($wire);

echo "Gmail SMTP message and protocol tests passed.\n";