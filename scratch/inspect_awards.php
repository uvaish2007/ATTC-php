<?php
require_once __DIR__ . '/../php-app/inc/db.php';
$pdo = db();
$stmt3 = $pdo->query("SELECT DISTINCT serial_no, metric FROM `targets` WHERE metric LIKE '%award%' OR metric LIKE '%recognition%' ORDER BY serial_no");
$rows3 = $stmt3->fetchAll(PDO::FETCH_ASSOC);
echo "targets matching award/recognition:" . PHP_EOL;
foreach ($rows3 as $r) {
    echo json_encode($r) . PHP_EOL;
}
