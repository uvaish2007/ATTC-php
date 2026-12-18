<?php
require_once __DIR__ . '/../php-app/inc/db.php';
require_once __DIR__ . '/../php-app/inc/metric_studio.php';

$m = metric_studio_find('graduation_index');
echo "metric_key: " . $m['metric_key'] . PHP_EOL;
echo "metric_type: " . $m['metric_type'] . PHP_EOL;
echo "form_config length: " . strlen($m['form_config'] ?? '') . PHP_EOL;
echo "form_config_parsed is array: " . (is_array($m['form_config_parsed']) ? 'yes' : 'no') . PHP_EOL;
if (is_array($m['form_config_parsed'])) {
    echo "form_config_parsed keys: " . implode(', ', array_keys($m['form_config_parsed'])) . PHP_EOL;
    if (isset($m['form_config_parsed']['fields'])) {
        echo "fields count: " . count($m['form_config_parsed']['fields']) . PHP_EOL;
    }
}
$cfg = metric_studio_get_form_config('graduation_index');
echo "get_form_config fields count: " . count($cfg['fields'] ?? []) . PHP_EOL;
if (!empty($cfg['fields'])) {
    echo "fields structure: " . json_encode(array_slice($cfg['fields'], 0, 2)) . PHP_EOL;
}
