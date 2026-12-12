<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/helpers.php';

$emailChangePassword = staff_update_password_for_email('', true, 'new.staff@example.com');
if (!is_temp_password_format($emailChangePassword)) {
    throw new RuntimeException('Changing a staff email should generate a temporary password for the credential email.');
}

if (staff_update_password_for_email('', false, 'staff@example.com') !== '') {
    throw new RuntimeException('An unchanged email should not generate or reset a password.');
}

if (staff_update_password_for_email('', true, '') !== '') {
    throw new RuntimeException('Removing an email address should not generate a password.');
}

if (staff_update_password_for_email('ChosenPass123', true, 'new.staff@example.com') !== 'ChosenPass123') {
    throw new RuntimeException('A manager-provided password should be preserved when the email changes.');
}

echo "Staff email update credential tests passed.\n";