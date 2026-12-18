<?php
$files = glob(__DIR__ . '/../php-app/test_*.php');
$results = [];
foreach ($files as $f) {
    $name = basename($f);
    echo "Running {$name}...\n";
    $output = [];
    $code = 0;
    exec('php ' . escapeshellarg($f), $output, $code);
    $lastLines = array_slice($output, -6);
    $results[$name] = [
        'code' => $code,
        'summary' => implode("\n", $lastLines)
    ];
}

echo "\n================= SUMMARY ================\n";
foreach ($results as $name => $res) {
    $status = ($res['code'] === 0) ? 'PASS' : 'FAIL';
    echo "[$status] $name (exit {$res['code']})\n";
    echo $res['summary'] . "\n----------------------------------------\n";
}
