<?php
require_once __DIR__ . '/../php-app/inc/db.php';
require_once __DIR__ . '/../php-app/inc/metric_studio.php';
require_once __DIR__ . '/../php-app/inc/upload_sections.php';

// Trigger schema initialization and canonical 35-metric synchronization
ensure_metric_studio_schema();

$pdo = db();
$stmt = $pdo->query("SELECT id, metric_key, name, display_order, status, default_type, metric_type FROM `metrics` ORDER BY display_order ASC, id ASC");
$allMetrics = $stmt->fetchAll(PDO::FETCH_ASSOC);

echo "Total metrics in DB: " . count($allMetrics) . PHP_EOL . PHP_EOL;

$activeMetrics = array_filter($allMetrics, fn($m) => (int)$m['status'] === 1);
$inactiveMetrics = array_filter($allMetrics, fn($m) => (int)$m['status'] === 0);

echo "=== ACTIVE METRICS (EXPECTED 35) ===" . PHP_EOL;
$orderCheck = true;
$expectedKeys = [
    1  => 'upercent',
    2  => 'graduation_index',
    3  => 'student_cgpa',
    4  => 'placement_mnc',
    5  => 'publications',
    6  => 'books',
    7  => 'patents',
    8  => 'sponsored_research',
    9  => 'research_centre',
    10 => 'ipr_programmes',
    11 => 'faculty_certifications',
    12 => 'mou_interactions',
    13 => 'internships',
    14 => 'summer_training',
    15 => 'student_projects',
    16 => 'faculty_participations',
    17 => 'society_memberships',
    18 => 'newsletters',
    19 => 'student_certifications',
    20 => 'spoken_tutorials',
    21 => 'inter_institute',
    22 => 'value_added',
    23 => 'sports',
    24 => 'innovation_events',
    25 => 'iic_activities',
    26 => 'website_updations',
    27 => 'startups',
    28 => 'alumni_chapters',
    29 => 'awards',
    30 => 'awards_recognitions',
    31 => 'nss_activities',
    32 => 'admission',
    33 => 'international_conference',
    34 => 'foreign_language',
    35 => 'international_university_collab',
];

$i = 1;
foreach ($activeMetrics as $m) {
    $expKey = $expectedKeys[$i] ?? 'UNKNOWN';
    $match = ($m['metric_key'] === $expKey && (int)$m['display_order'] === $i);
    if (!$match) $orderCheck = false;
    echo sprintf("[%02d] Order:%-2d Match:%s Key:%-32s Name:%s\n",
        $i, $m['display_order'], $match ? 'OK  ' : 'FAIL', $m['metric_key'], $m['name']);
    $i++;
}

echo PHP_EOL . "=== INACTIVE METRICS (SHOULD BE EXCLUDED FROM 1..35) ===" . PHP_EOL;
foreach ($inactiveMetrics as $m) {
    echo sprintf("[-] Order:%-3d Status:%-2d Key:%-32s Name:%s\n",
        $m['display_order'], $m['status'], $m['metric_key'], $m['name']);
}

echo PHP_EOL . "ORDER CHECK RESULT: " . ($orderCheck ? "PASS" : "FAIL") . PHP_EOL;
