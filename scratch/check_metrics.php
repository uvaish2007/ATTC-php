<?php
require_once __DIR__ . '/../php-app/inc/db.php';

$tables = db()->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
echo "Tables matching award or recognition:\n";
foreach ($tables as $t) {
    if (str_contains($t, 'award') || str_contains($t, 'recogn') || str_contains($t, 'google')) {
        echo "- " . $t . "\n";
    }
}
