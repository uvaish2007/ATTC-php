<?php
require_once __DIR__ . '/../php-app/inc/auth.php';
require_once __DIR__ . '/../php-app/models/ReportTemplate.php';
require_once __DIR__ . '/../php-app/models/ExecutiveMeeting.php';
require_once __DIR__ . '/../php-app/models/Setting.php';

echo "=== TESTING DYNAMIC REPORT TEMPLATE DATES ===\n";

$pass = 0;
$fail = 0;

function assert_test(bool $cond, string $name) {
    global $pass, $fail;
    if ($cond) {
        echo "  [PASS] $name\n";
        $pass++;
    } else {
        echo "  [FAIL] $name\n";
        $fail++;
    }
}

// 1. Test when no EM schedule is set for 2024-25
$cols24 = template_columns('2024-25');
$p1_24 = null;
$p2_24 = null;
foreach ($cols24 as $c) {
    if (($c['field'] ?? '') === 'achieved_p1') $p1_24 = $c['label'];
    if (($c['field'] ?? '') === 'achieved_p2') $p2_24 = $c['label'];
}
assert_test($p1_24 === 'Achieved (Period 1)', "No EM schedule: p1 label is 'Achieved (Period 1)' (got: $p1_24)");
assert_test($p2_24 === 'Achieved (Period 2)', "No EM schedule: p2 label is 'Achieved (Period 2)' (got: $p2_24)");

// 2. Set test EM schedule for 2025-26: EM1 (2025-07-01 to 2026-01-11) and EM2 (2026-01-12 to 2026-02-11)
$orig25 = setting_get('em_schedule_2025-26');
$testSched = json_encode([
    'em1_start' => '2025-07-01',
    'em1_end'   => '2026-01-11',
    'em2_start' => '2026-01-12',
    'em2_end'   => '2026-02-11',
]);
setting_set('em_schedule_2025-26', $testSched, 1);
setting_clear_cache();
em_schedule_cache()['2025-26'] = null;
unset(em_schedule_cache()['2025-26']);

$cols25 = template_columns('2025-26');
$p1_25 = null;
$p2_25 = null;
foreach ($cols25 as $c) {
    if (($c['field'] ?? '') === 'achieved_p1') $p1_25 = $c['label'];
    if (($c['field'] ?? '') === 'achieved_p2') $p2_25 = $c['label'];
}
assert_test($p1_25 === 'Achieved (From 01.07.25 to 11.01.26)', "With 2025-26 EM schedule: p1 label matches EM1 dates (got: $p1_25)");
assert_test($p2_25 === 'Achieved (During 12.01.26 to 11.02.26)', "With 2025-26 EM schedule: p2 label matches EM2 dates (got: $p2_25)");

// 3. Set test EM schedule for a different year (e.g. 2026-27): EM1 (2026-08-01 to 2027-01-15) and EM2 (2027-01-16 to 2027-02-28)
$orig26 = setting_get('em_schedule_2026-27');
$testSched26 = json_encode([
    'em1_start' => '2026-08-01',
    'em1_end'   => '2027-01-15',
    'em2_start' => '2027-01-16',
    'em2_end'   => '2027-02-28',
]);
setting_set('em_schedule_2026-27', $testSched26, 1);
setting_clear_cache();
unset(em_schedule_cache()['2026-27']);

$cols26 = template_columns('2026-27');
$p1_26 = null;
$p2_26 = null;
foreach ($cols26 as $c) {
    if (($c['field'] ?? '') === 'achieved_p1') $p1_26 = $c['label'];
    if (($c['field'] ?? '') === 'achieved_p2') $p2_26 = $c['label'];
}
assert_test($p1_26 === 'Achieved (From 01.08.26 to 15.01.27)', "With 2026-27 EM schedule: p1 label dynamically matches 2026-27 dates (got: $p1_26)");
assert_test($p2_26 === 'Achieved (During 16.01.27 to 28.02.27)', "With 2026-27 EM schedule: p2 label dynamically matches 2026-27 dates (got: $p2_26)");

// 4. Test Single EM duration filter (e.g. compact mode / em=em1)
$dynSingle = template_resolve_column_label(['field' => 'achieved_value'], '2025-26', 'em1');
assert_test(strpos($dynSingle, '01.07.25') !== false, "Single EM filter resolves EM1 date in label (got: $dynSingle)");

// 5. Simulate HTML output of template-report.php
$_SESSION['user'] = ['id' => 1, 'role' => 'Admin', 'email' => 'admin@atts.test', 'department' => 'CSE', 'name' => 'Admin Test'];
$_GET['format'] = 'pdf'; // renders HTML with PDF bar
$_GET['year'] = '2025-26';
$_GET['department'] = 'CSE';
ob_start();
include __DIR__ . '/../php-app/template-report.php';
$html = ob_get_clean();

assert_test(strpos($html, 'From 01.07.25 to 11.01.26') !== false, "HTML report contains dynamic Period 1 dates in table headers");
assert_test(strpos($html, 'During 12.01.26 to 11.02.26') !== false, "HTML report contains dynamic Period 2 dates in table headers");

// Restore original settings
if ($orig25 !== null) {
    setting_set('em_schedule_2025-26', $orig25, 1);
} else {
    db()->exec("DELETE FROM app_settings WHERE name = 'em_schedule_2025-26'");
}
if ($orig26 !== null) {
    setting_set('em_schedule_2026-27', $orig26, 1);
} else {
    db()->exec("DELETE FROM app_settings WHERE name = 'em_schedule_2026-27'");
}
setting_clear_cache();
unset(em_schedule_cache()['2025-26'], em_schedule_cache()['2026-27']);

echo "\nSummary: $pass passed, $fail failed.\n";
if ($fail > 0) exit(1);
