<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/helpers.php';

$database = new PDO('sqlite::memory:');
$database->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$database->exec(
    'CREATE TABLE users (
        id INTEGER PRIMARY KEY,
        role TEXT NOT NULL,
        active INTEGER NOT NULL,
        joined_on TEXT NULL,
        created_at TEXT NOT NULL
    )'
);
$database->exec(
    'CREATE TABLE attendance (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        user_id INTEGER NOT NULL,
        attendance_date TEXT NOT NULL,
        status TEXT NOT NULL,
        report_id INTEGER NULL,
        marked_at TEXT NOT NULL,
        UNIQUE (user_id, attendance_date)
    )'
);
$database->exec(
    "INSERT INTO users (id, role, active, joined_on, created_at) VALUES
        (1, 'staff', 1, '2026-01-04', '2026-01-04 09:00:00'),
        (2, 'staff', 1, '2026-01-05', '2026-01-05 09:00:00'),
        (3, 'staff', 1, '2026-01-04', '2026-01-04 09:00:00'),
        (4, 'staff', 0, '2026-01-04', '2026-01-04 09:00:00'),
        (5, 'manager', 1, '2026-01-04', '2026-01-04 09:00:00')"
);
$database->exec(
    "INSERT INTO attendance (user_id, attendance_date, status, report_id, marked_at)
     VALUES (3, '2026-01-05', 'present', NULL, '2026-01-05 08:00:00')"
);

insert_absent_attendance_batch(
    $database,
    ['2026-01-05', '2026-01-06'],
    new DateTimeImmutable('2026-01-07 10:00:00')
);

$rows = $database->query(
    'SELECT user_id, attendance_date, status, marked_at FROM attendance ORDER BY user_id, attendance_date'
)->fetchAll(PDO::FETCH_ASSOC);
$expected = [
    ['user_id' => 1, 'attendance_date' => '2026-01-05', 'status' => 'absent', 'marked_at' => '2026-01-07 10:00:00'],
    ['user_id' => 1, 'attendance_date' => '2026-01-06', 'status' => 'absent', 'marked_at' => '2026-01-07 10:00:00'],
    ['user_id' => 2, 'attendance_date' => '2026-01-06', 'status' => 'absent', 'marked_at' => '2026-01-07 10:00:00'],
    ['user_id' => 3, 'attendance_date' => '2026-01-05', 'status' => 'present', 'marked_at' => '2026-01-05 08:00:00'],
    ['user_id' => 3, 'attendance_date' => '2026-01-06', 'status' => 'absent', 'marked_at' => '2026-01-07 10:00:00'],
];

if ($rows !== $expected) {
    throw new RuntimeException('Attendance backfill did not preserve eligibility and existing attendance rules.');
}

insert_absent_attendance_batch($database, [], new DateTimeImmutable('2026-01-07 10:00:00'));
if (count($database->query('SELECT id FROM attendance')->fetchAll()) !== count($expected)) {
    throw new RuntimeException('An empty backfill batch changed attendance records.');
}

insert_absent_attendance_batch(
    $database,
    ['2026-01-05', '2026-01-06'],
    new DateTimeImmutable('2026-01-07 10:00:00')
);
if (count($database->query('SELECT id FROM attendance')->fetchAll()) !== count($expected)) {
    throw new RuntimeException('Repeating a backfill batch created duplicate attendance records.');
}

$legacyDatabase = new PDO('sqlite::memory:');
$legacyDatabase->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$legacyDatabase->exec(
    'CREATE TABLE users (id INTEGER PRIMARY KEY, role TEXT NOT NULL, active INTEGER NOT NULL, created_at TEXT NOT NULL)'
);
$legacyDatabase->exec(
    'CREATE TABLE attendance (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        user_id INTEGER NOT NULL,
        attendance_date TEXT NOT NULL,
        status TEXT NOT NULL,
        report_id INTEGER NULL,
        marked_at TEXT NOT NULL,
        UNIQUE (user_id, attendance_date)
    )'
);
$legacyDatabase->exec(
    "INSERT INTO users (id, role, active, created_at) VALUES (1, 'staff', 1, '2026-01-04 09:00:00')"
);
insert_absent_attendance_batch(
    $legacyDatabase,
    ['2026-01-05'],
    new DateTimeImmutable('2026-01-07 10:00:00')
);
if ((int) $legacyDatabase->query('SELECT COUNT(*) FROM attendance')->fetchColumn() !== 1) {
    throw new RuntimeException('The backfill did not support schemas without joined_on.');
}

echo "Attendance backfill batching passed.\n";