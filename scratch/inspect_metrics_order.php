<?php
require_once __DIR__ . '/../php-app/inc/db.php';
$pdo = db();
$stmt = $pdo->query("SELECT id, metric_key, name, display_order, status, default_type, metric_type FROM `metrics` ORDER BY display_order ASC, id ASC");
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
echo "Total metrics in DB: " . count($rows) . PHP_EOL;
foreach ($rows as $r) {
    echo sprintf("[%02d] ID:%-5d Order:%-3d Status:%-2d Key:%-32s Name:%s\n", 
        $r['display_order'], $r['id'], $r['display_order'], $r['status'], $r['metric_key'], $r['name']);
}
