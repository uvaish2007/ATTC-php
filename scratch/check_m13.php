<?php
require __DIR__ . '/../php-app/inc/db.php';
$pdo = db();
$stmt = $pdo->query("DESCRIBE metric_form_history");
while ($r = $stmt->fetch(PDO::FETCH_ASSOC)) {
    echo $r['Field'] . " | " . $r['Type'] . "\n";
}
echo "--- Rows in metric_form_history ---\n";
$stmt2 = $pdo->query("SELECT * FROM metric_form_history");
while ($r = $stmt2->fetch(PDO::FETCH_ASSOC)) {
    echo "ID: {$r['id']} | METRIC_ID: {$r['metric_id']} | VERSION: {$r['version']}\n";
}
