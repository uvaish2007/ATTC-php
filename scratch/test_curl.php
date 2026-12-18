<?php
$ch = curl_init('http://localhost:8000/php-app/login.php');
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
$res = curl_exec($ch);
echo "Curl err: " . curl_error($ch) . " HTTP: " . curl_getinfo($ch, CURLINFO_HTTP_CODE) . "\n";
