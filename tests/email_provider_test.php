<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/email.php';

$originalProvider = getenv('EMAIL_PROVIDER');
putenv('EMAIL_PROVIDER');
if (email_provider() !== 'gmail') {
    throw new RuntimeException('Gmail should remain the default email provider.');
}

putenv('EMAIL_PROVIDER=resend');
if (email_provider() !== 'resend') {
    throw new RuntimeException('The Resend email provider was not selected.');
}

putenv('EMAIL_PROVIDER=unsupported');
try {
    email_provider();
    throw new RuntimeException('An unsupported email provider was accepted.');
} catch (RuntimeException $e) {
    if (!str_contains($e->getMessage(), 'Invalid EMAIL_PROVIDER')) {
        throw $e;
    }
}

if ($originalProvider === false) {
    putenv('EMAIL_PROVIDER');
} else {
    putenv('EMAIL_PROVIDER=' . $originalProvider);
}

echo "Email provider selection passed.\n";