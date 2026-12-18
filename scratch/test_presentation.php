<?php
require_once __DIR__ . '/../php-app/inc/db.php';
require_once __DIR__ . '/../php-app/inc/helpers.php';
require_once __DIR__ . '/../php-app/models/Target.php';
require_once __DIR__ . '/../php-app/models/TargetPresentation.php';

$mockAdmin = [
    'id' => 1,
    'name' => 'IQAC Director',
    'email' => 'admin@hits.edu',
    'role' => 'Admin',
    'department' => 'IQAC'
];

$dataset = targets_presentation_dataset($mockAdmin);
$categories = $dataset['categories'] ?? [];

echo "Total presentation category slides: " . count($categories) . PHP_EOL;
$pass = true;
$i = 1;
foreach ($categories as $cat) {
    if ((int)$cat['order'] !== $i) {
        echo "Slide order mismatch at $i: expected $i, got {$cat['order']} ({$cat['id']})" . PHP_EOL;
        $pass = false;
    }
    $i++;
}

echo "Presentation slides 1..35 order: " . ($pass && count($categories) === 35 ? "PASS" : "FAIL") . PHP_EOL;
echo "First slide: [#" . $categories[0]['order'] . "] " . $categories[0]['id'] . " - " . $categories[0]['title'] . PHP_EOL;
echo "Second slide: [#" . $categories[1]['order'] . "] " . $categories[1]['id'] . " - " . $categories[1]['title'] . PHP_EOL;
echo "Slide 29: [#" . $categories[28]['order'] . "] " . $categories[28]['id'] . " - " . $categories[28]['title'] . PHP_EOL;
echo "Slide 30: [#" . $categories[29]['order'] . "] " . $categories[29]['id'] . " - " . $categories[29]['title'] . PHP_EOL;
echo "Last slide: [#" . $categories[34]['order'] . "] " . $categories[34]['id'] . " - " . $categories[34]['title'] . PHP_EOL;
echo "Academic Year in dataset: " . ($dataset['academic_year'] ?? 'none') . PHP_EOL;
