<?php
require_once __DIR__ . '/../php-app/inc/db.php';
require_once __DIR__ . '/../php-app/inc/upload_sections.php';
require_once __DIR__ . '/../php-app/inc/metric_studio.php';

$pdo = db();
$pdo->exec("DELETE FROM `metrics` WHERE `metric_key` = 'grauduation_index'");
$pdo->exec("UPDATE `metrics` SET `status` = 1 WHERE `metric_key` = 'google_ratings'");

// Resequence display_order to match upload_approved_sections_built_in
$builtIn = upload_approved_sections_built_in();
$updStmt = $pdo->prepare("UPDATE `metrics` SET `display_order` = ? WHERE `metric_key` = ?");
foreach ($builtIn as $key => $sec) {
    $updStmt->execute([(int)$sec['order'], $key]);
}

$all = metric_studio_all(['status' => 'active', 'sort' => 'order']);
echo "Total active metrics: " . count($all) . "\n";
foreach ($all as $m) {
    echo "{$m['display_order']}: [{$m['metric_key']}] {$m['name']}\n";
}
