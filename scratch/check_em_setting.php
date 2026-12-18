<?php
require_once __DIR__ . '/../php-app/inc/auth.php';
$st = db()->query("SELECT * FROM app_settings WHERE name LIKE 'em_schedule%'")->fetchAll();
print_r($st);
