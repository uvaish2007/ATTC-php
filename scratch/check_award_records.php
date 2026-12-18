<?php
require_once __DIR__ . '/../php-app/inc/db.php';
$pdo = db();
$stmt = $pdo->query("SELECT COUNT(*) FROM `inst_awards_recognitions`");
echo "inst_awards_recognitions count: " . $stmt->fetchColumn() . PHP_EOL;

$stmt = $pdo->query("SELECT COUNT(*) FROM `generic_metric_records`");
echo "generic_metric_records count: " . $stmt->fetchColumn() . PHP_EOL;

$stmt = $pdo->query("SHOW TABLES LIKE '%award%'");
print_r($stmt->fetchAll(PDO::FETCH_COLUMN));
