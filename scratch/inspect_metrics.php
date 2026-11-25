<?php
require_once __DIR__ . '/../php-app/inc/db.php';
require_once __DIR__ . '/../php-app/inc/upload_sections.php';
require_once __DIR__ . '/../php-app/inc/metric_studio.php';

ensure_metric_studio_schema();

$pdo = db();
$stmt = $pdo->query('SELECT id, metric_key, name, category, display_order, status, metric_type, form_config IS NOT NULL as has_form FROM metrics ORDER BY display_order ASC, id ASC');
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

echo "Total metrics in DB: " . count($rows) . "\n";
echo "ID | KEY | NAME | ORDER | STATUS | TYPE | HAS_FORM\n";
echo "-------------------------------------------------------\n";
foreach ($rows as $r) {
    echo "{$r['id']} | {$r['metric_key']} | {$r['name']} | {$r['display_order']} | {$r['status']} | {$r['metric_type']} | {$r['has_form']}\n";
}
