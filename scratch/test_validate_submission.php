<?php
require_once __DIR__ . '/../php-app/inc/db.php';
require_once __DIR__ . '/../php-app/inc/metric_studio.php';

$validGI = [
    'department'             => 'CSE',
    'academic_year'          => '2025-26',
    'student_strength'       => 120,
    'students_graduated'     => 108,
    'graduated_with_arrear'  => 18,
];
[$ok, $msg, $data, $proof] = metric_studio_validate_submission('graduation_index', $validGI, []);
echo "Valid GI ok: " . ($ok ? 'true' : 'false') . ", msg: " . $msg . PHP_EOL;
echo "Data: " . json_encode($data) . PHP_EOL;

// Zero denominator
$zeroGI = [
    'department'             => 'CSE',
    'academic_year'          => '2025-26',
    'student_strength'       => 0,
    'students_graduated'     => 0,
    'graduated_with_arrear'  => 0,
];
[$zOk, $zMsg, $zData] = metric_studio_validate_submission('graduation_index', $zeroGI, []);
echo "Zero denominator ok: " . ($zOk ? 'true' : 'false') . ", data: " . json_encode($zData) . PHP_EOL;

// Grad > strength
$invGI = [
    'department'             => 'CSE',
    'academic_year'          => '2025-26',
    'student_strength'       => 100,
    'students_graduated'     => 120,
    'graduated_with_arrear'  => 10,
];
[$invOk, $invMsg] = metric_studio_validate_submission('graduation_index', $invGI, []);
echo "Grad > strength ok: " . ($invOk ? 'true' : 'false') . ", msg: " . $invMsg . PHP_EOL;
