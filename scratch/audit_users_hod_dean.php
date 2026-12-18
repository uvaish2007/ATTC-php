<?php
require __DIR__ . '/../php-app/inc/db.php';
$pdo = db();

echo "=== USERS TABLE SCHEMA ===\n";
$stmt = $pdo->query("DESCRIBE users");
while ($r = $stmt->fetch(PDO::FETCH_ASSOC)) {
    echo "{$r['Field']} | {$r['Type']} | Null:{$r['Null']} | Key:{$r['Key']} | Default:{$r['Default']}\n";
}

echo "\n=== INDEXES ON USERS ===\n";
$stmt = $pdo->query("SHOW INDEX FROM users");
while ($r = $stmt->fetch(PDO::FETCH_ASSOC)) {
    echo "Key_name: {$r['Key_name']} | Column_name: {$r['Column_name']} | Non_unique: {$r['Non_unique']}\n";
}

echo "\n=== ALL ACTIVE/INACTIVE DEANS ===\n";
$stmt = $pdo->query("SELECT id, name, email, role, department, status FROM users WHERE role = 'Dean'");
$deans = $stmt->fetchAll(PDO::FETCH_ASSOC);
print_r($deans);

echo "\n=== HOD COUNTS BY DEPARTMENT & STATUS ===\n";
$stmt = $pdo->query("SELECT department, status, COUNT(*) as cnt, GROUP_CONCAT(CONCAT(id, ':', email, '(status=', status, ')') SEPARATOR ', ') as user_list FROM users WHERE role = 'HoD' GROUP BY department, status ORDER BY department, status");
while ($r = $stmt->fetch(PDO::FETCH_ASSOC)) {
    echo "Dept: '{$r['department']}' | Status: {$r['status']} | Count: {$r['cnt']} | Users: {$r['user_list']}\n";
}

echo "\n=== CHECK FOR ACTIVE HOD DUPLICATES (status = 1) ===\n";
$stmt = $pdo->query("SELECT department, COUNT(*) as cnt, GROUP_CONCAT(CONCAT(id, ':', email) SEPARATOR ', ') as hods FROM users WHERE role = 'HoD' AND status = 1 GROUP BY department HAVING cnt > 1");
$dups = $stmt->fetchAll(PDO::FETCH_ASSOC);
if (empty($dups)) {
    echo "NO ACTIVE DUPLICATE HODs FOUND!\n";
} else {
    echo "FOUND DUPLICATE ACTIVE HODs:\n";
    print_r($dups);
}

echo "\n=== CHECK FOR ACTIVE DEAN DUPLICATES (status = 1) ===\n";
$stmt = $pdo->query("SELECT COUNT(*) as cnt, GROUP_CONCAT(CONCAT(id, ':', email) SEPARATOR ', ') as deans FROM users WHERE role = 'Dean' AND status = 1");
$row = $stmt->fetch(PDO::FETCH_ASSOC);
echo "Active Dean Count: {$row['cnt']} | Deans: {$row['deans']}\n";
