<?php
declare(strict_types=1);

function email_provider(): string
{
    $provider = strtolower(trim((string) (getenv('EMAIL_PROVIDER') ?: 'gmail')));
    if (!in_array($provider, ['gmail', 'resend'], true)) {
        throw new RuntimeException('Invalid EMAIL_PROVIDER. Choose gmail or resend.');
    }

    return $provider;
}

function send_employee_credentials_email(string $to, string $name, string $username, string $password, string $loginUrl): void
{
    if (email_provider() === 'resend') {
        require_once __DIR__ . '/resend.php';
        resend_send_employee_credentials_email($to, $name, $username, $password, $loginUrl);
        return;
    }

    require_once __DIR__ . '/gmail_smtp.php';
    gmail_send_employee_credentials_email($to, $name, $username, $password, $loginUrl);
}

function send_employee_email_update_notice(string $to, string $name, string $loginUrl): void
{
    if (email_provider() === 'resend') {
        require_once __DIR__ . '/resend.php';
        resend_send_employee_email_update_notice($to, $name, $loginUrl);
        return;
    }

    require_once __DIR__ . '/gmail_smtp.php';
    gmail_send_employee_email_update_notice($to, $name, $loginUrl);
}