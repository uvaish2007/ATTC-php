<?php
require_once __DIR__ . '/../php-app/inc/db.php';
$pdo = db();

echo "=== TABLES IN DB ===\n";
$tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
foreach ($tables as $t) {
    if (str_contains($t, 'metric') || str_contains($t, 'grad') || str_contains($t, 'admiss') || str_contains($t, 'conf') || str_contains($t, 'lang') || str_contains($t, 'collab') || str_contains($t, 'mou') || str_contains($t, 'foreign') || str_contains($t, 'generic')) {
        echo "Table: $t\n";
    }
}

echo "\n=== METRICS MATCHING KEYWORDS ===\n";
$stmt = $pdo->query("SELECT id, metric_key, name, category, display_order, status, metric_type, form_config FROM metrics WHERE 
    name LIKE '%grad%' OR name LIKE '%admiss%' OR name LIKE '%conf%' OR name LIKE '%lang%' OR name LIKE '%foreign%' OR name LIKE '%collab%' OR name LIKE '%international%'
    OR metric_key LIKE '%grad%' OR metric_key LIKE '%admiss%' OR metric_key LIKE '%conf%' OR metric_key LIKE '%lang%' OR metric_key LIKE '%foreign%' OR metric_key LIKE '%collab%' OR metric_key LIKE '%international%'");
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
foreach ($rows as $r) {
    echo "ID: {$r['id']} | KEY: {$r['metric_key']} | NAME: {$r['name']} | ORDER: {$r['display_order']} | STATUS: {$r['status']} | TYPE: {$r['metric_type']}\n";
    if (!empty($r['form_config'])) {
        echo "  FORM_CONFIG: " . substr($r['form_config'], 0, 200) . "...\n";
    }
}

echo "\n=== GENERIC METRIC RECORDS COUNT BY KEY ===\n";
try {
    $stmt = $pdo->query("SELECT metric_key, COUNT(*) as c FROM generic_metric_records GROUP BY metric_key");
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
        echo "Key: {$r['metric_key']} => {$r['c']} records\n";
    }
} catch (Throwable $e) {
    echo "Error querying generic_metric_records: " . $e->getMessage() . "\n";
}
