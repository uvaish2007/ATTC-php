<?php
require_once __DIR__ . '/../php-app/inc/auth.php';
$cols = db()->query("DESCRIBE targets")->fetchAll();
foreach ($cols as $c) {
    echo $c['Field'] . " (" . $c['Type'] . ")\n";
}
