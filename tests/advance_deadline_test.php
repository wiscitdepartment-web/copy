<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/helpers.php';

$cases = [
    [['advance_deadline' => '08:00:00'], '09:00:00'],
    [['advance_deadline' => '08:00'], '09:00:00'],
    [['advance_deadline' => '09:00:00'], '09:00:00'],
    [['advance_deadline' => '10:30:00'], '10:30:00'],
    [[], '09:00:00'],
];

foreach ($cases as [$settings, $expected]) {
    if (advance_deadline_time($settings) !== $expected) {
        throw new RuntimeException('The effective Advance deadline did not resolve as expected.');
    }
}

$advancePage = file_get_contents(__DIR__ . '/../advance.php');
if ($advancePage === false || !str_contains($advancePage, '<strong class="text-foreground">8:00 AM</strong>')) {
    throw new RuntimeException('The Planned scope of work instruction should continue to display 8:00 AM.');
}

echo "Advance deadline tests passed.\n";