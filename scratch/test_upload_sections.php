<?php
require_once __DIR__ . '/../php-app/inc/db.php';
require_once __DIR__ . '/../php-app/inc/upload_sections.php';

$sections = upload_approved_sections();
echo "Total active upload sections: " . count($sections) . PHP_EOL;

$keys = array_keys($sections);
$pass = true;
for ($i = 0; $i < count($keys); $i++) {
    $sec = $sections[$keys[$i]];
    $expectedOrder = $i + 1;
    if ((int)$sec['order'] !== $expectedOrder) {
        echo "Order mismatch at index $i: expected $expectedOrder, got {$sec['order']}" . PHP_EOL;
        $pass = false;
    }
}

if ($pass && count($sections) === 35) {
    echo "upload_approved_sections order 1..35 test: PASS" . PHP_EOL;
} else {
    echo "upload_approved_sections order 1..35 test: FAIL" . PHP_EOL;
}

// Test Next / Prev
$sec2 = upload_section_next('upercent');
$sec1 = upload_section_prev('graduation_index');
echo "Next after upercent: " . ($sec2['id'] ?? 'none') . " (Expected: graduation_index)" . PHP_EOL;
echo "Prev before graduation_index: " . ($sec1['id'] ?? 'none') . " (Expected: upercent)" . PHP_EOL;

$sec35 = upload_section_next('foreign_language');
$sec34 = upload_section_prev('international_university_collab');
echo "Next after foreign_language: " . ($sec35['id'] ?? 'none') . " (Expected: international_university_collab)" . PHP_EOL;
echo "Prev before international_university_collab: " . ($sec34['id'] ?? 'none') . " (Expected: foreign_language)" . PHP_EOL;
