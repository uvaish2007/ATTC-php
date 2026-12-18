<?php
require_once __DIR__ . '/../php-app/inc/db.php';

$pdo = db();
$cols = $pdo->query('SHOW COLUMNS FROM edit_requests')->fetchAll(PDO::FETCH_COLUMN);
$needed = [
    'category' => 'ALTER TABLE edit_requests ADD COLUMN category VARCHAR(100) NULL AFTER academic_year',
    'correction' => 'ALTER TABLE edit_requests ADD COLUMN correction TEXT NULL AFTER reason',
    'hod_comments' => 'ALTER TABLE edit_requests ADD COLUMN hod_comments TEXT NULL AFTER correction',
    'admin_comments' => 'ALTER TABLE edit_requests ADD COLUMN admin_comments TEXT NULL AFTER decision_comment',
    'processed_by' => 'ALTER TABLE edit_requests ADD COLUMN processed_by INT NULL AFTER status',
    'processed_at' => 'ALTER TABLE edit_requests ADD COLUMN processed_at DATETIME NULL AFTER processed_by',
    'updated_at' => 'ALTER TABLE edit_requests ADD COLUMN updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP AFTER created_at'
];

foreach ($needed as $col => $sql) {
    if (!in_array($col, $cols, true)) {
        $pdo->exec($sql);
        echo "Added column {$col}\n";
    } else {
        echo "Column {$col} already exists\n";
    }
}

// Also check announcements table and announcements_archive
$annCols = $pdo->query("SHOW COLUMNS FROM announcements LIKE 'status'")->fetch(PDO::FETCH_ASSOC);
if ($annCols && !str_contains($annCols['Type'], "'Expired'")) {
    $pdo->exec("ALTER TABLE announcements MODIFY COLUMN status ENUM('Draft','Published','Archived','Expired') NOT NULL DEFAULT 'Published'");
    echo "Added 'Expired' to announcements.status ENUM\n";
} else {
    echo "announcements.status already has 'Expired'\n";
}

$hasArchive = $pdo->query("SHOW TABLES LIKE 'announcements_archive'")->fetchColumn();
if (!$hasArchive) {
    $archiveSql = file_get_contents(__DIR__ . '/../php-app/sql/announcements_archive.sql');
    $pdo->exec($archiveSql);
    echo "Created announcements_archive table\n";
} else {
    echo "announcements_archive table already exists\n";
}
