<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/helpers.php';

$database = new PDO('sqlite::memory:');
$database->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$database->exec('PRAGMA foreign_keys = ON');
$database->exec(
    'CREATE TABLE users (
        id INTEGER PRIMARY KEY,
        name TEXT NOT NULL,
        role TEXT NOT NULL
    )'
);
$database->exec(
    'CREATE TABLE reports (
        id INTEGER PRIMARY KEY,
        user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE
    )'
);
$database->exec(
    'CREATE TABLE attendance (
        id INTEGER PRIMARY KEY,
        user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
        report_id INTEGER NULL REFERENCES reports(id) ON DELETE SET NULL
    )'
);
$database->exec(
    "INSERT INTO users (id, name, role) VALUES
        (1, 'Staff to remove', 'staff'),
        (2, 'Manager account', 'manager')"
);
$database->exec('INSERT INTO reports (id, user_id) VALUES (10, 1)');
$database->exec('INSERT INTO attendance (id, user_id, report_id) VALUES (20, 1, 10)');

$deletedName = delete_staff_account($database, 1);
if ($deletedName !== 'Staff to remove') {
    throw new RuntimeException('The deletion operation did not return the deleted staff name.');
}
if ((int) $database->query('SELECT COUNT(*) FROM users WHERE id = 1')->fetchColumn() !== 0) {
    throw new RuntimeException('The staff account was not deleted.');
}
if ((int) $database->query('SELECT COUNT(*) FROM reports')->fetchColumn() !== 0
    || (int) $database->query('SELECT COUNT(*) FROM attendance')->fetchColumn() !== 0) {
    throw new RuntimeException('Records linked to the deleted staff account were not cascaded.');
}
if ((int) $database->query('SELECT COUNT(*) FROM users WHERE id = 2')->fetchColumn() !== 1) {
    throw new RuntimeException('Deleting a staff account removed a non-staff account.');
}
if (delete_staff_account($database, 2) !== null || delete_staff_account($database, 999) !== null) {
    throw new RuntimeException('The deletion operation did not reject non-staff or missing accounts.');
}

echo "Staff account deletion tests passed.\n";