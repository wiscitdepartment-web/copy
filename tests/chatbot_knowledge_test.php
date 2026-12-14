<?php
declare(strict_types=1);

$knowledgePath = __DIR__ . '/../includes/company_profile_knowledge.php';
if (!is_file($knowledgePath)) {
    throw new RuntimeException('The deployable company profile knowledge asset is missing.');
}

require_once __DIR__ . '/../includes/chatbot.php';

$chunks = chatbot_load_chunks(__DIR__ . '/missing-company-profile-chunks.json');
if ($chunks === []) {
    throw new RuntimeException('The chatbot did not fall back to its deployable company profile knowledge.');
}

$text = implode("\n", array_column($chunks, 'text'));
foreach (['WARLEN INDUSTRIAL SALES CORPORATION', 'Bacolod', 'air-conditioning', 'fire protection', 'solar'] as $term) {
    if (stripos($text, $term) === false) {
        throw new RuntimeException('The deployable profile knowledge is missing: ' . $term);
    }
}

foreach (['TIN:', 'SSS Membership No.', 'Authorized Managing Officer:'] as $privateTerm) {
    if (stripos($text, $privateTerm) !== false) {
        throw new RuntimeException('The public chatbot knowledge includes an internal identifier or personal record.');
    }
}

echo "Chatbot knowledge test passed.\n";