<?php
/**
 * Test Reports, Dashboards, and Exports across all roles.
 */
declare(strict_types=1);

require_once __DIR__ . '/../php-app/inc/db.php';
require_once __DIR__ . '/../php-app/inc/auth.php';
require_once __DIR__ . '/../php-app/inc/helpers.php';
require_once __DIR__ . '/../php-app/models/Department.php';
require_once __DIR__ . '/../php-app/models/Target.php';

$pdo = db();
$testResults = [];

function record_test(string $suite, string $desc, bool $passed, string $notes = ''): void {
    global $testResults;
    $testResults[] = ['suite' => $suite, 'desc' => $desc, 'passed' => $passed, 'notes' => $notes];
    $status = $passed ? "[PASS]" : "[FAIL]";
    echo sprintf("%-6s %-30s | %-45s | %s\n", $status, $suite, $desc, $notes);
}

// 1. Role Scopes for Reports
$roles = [
    'faculty' => ['email' => 'faculty@atts.edu', 'role' => 'Faculty', 'dept' => 'CSBS'],
    'coordinator' => ['email' => 'coordinator@atts.edu', 'role' => 'Coordinator', 'dept' => 'CSBS'],
    'hod' => ['email' => 'hod@atts.edu', 'role' => 'HoD', 'dept' => 'CSBS'],
    'dean' => ['email' => 'dean@atts.edu', 'role' => 'Dean', 'dept' => null],
    'director' => ['email' => 'director@atts.edu', 'role' => 'Director', 'dept' => null],
    'admin' => ['email' => 'admin', 'role' => 'Admin', 'dept' => null]
];

echo "========================================================================\n";
echo "AUDIT SUITE: REPORTS, EXPORTS, AND ACCESS SCOPES\n";
echo "========================================================================\n";

// Helper to make local GET request via curl to running dev server
function http_get(string $path, ?string $cookie = null): array {
    $ch = curl_init("http://localhost:8000/php-app/" . $path);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HEADER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 8);
    if ($cookie) {
        curl_setopt($ch, CURLOPT_COOKIE, $cookie);
    }
    $resp = curl_exec($ch);
    $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $headerSize = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    $headers = substr($resp ?: '', 0, $headerSize);
    $body = substr($resp ?: '', $headerSize);
    curl_close($ch);
    return ['status' => $status, 'headers' => $headers, 'body' => $body];
}

// Helper to login and get cookie
function get_session_cookie(string $email, string $pass, string $role): ?string {
    // 1. GET login.php to get initial session cookie and CSRF
    $ch = curl_init("http://localhost:8000/php-app/login.php");
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HEADER, true);
    $getResp = curl_exec($ch);
    
    $cookie = null;
    if (preg_match('/Set-Cookie:\s*([^;]+)/i', $getResp ?: '', $m)) {
        $cookie = $m[1];
    }
    
    $csrf = '';
    if (preg_match('/name=["\']csrf["\']\s+value=["\']([^"\']+)["\']/i', $getResp ?: '', $cm)) {
        $csrf = $cm[1];
    }
    
    // 2. POST login credentials
    $ch2 = curl_init("http://localhost:8000/php-app/login.php");
    curl_setopt($ch2, CURLOPT_POST, true);
    curl_setopt($ch2, CURLOPT_POSTFIELDS, http_build_query([
        'email' => $email,
        'password' => $pass,
        'role' => $role,
        'csrf' => $csrf
    ]));
    curl_setopt($ch2, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch2, CURLOPT_HEADER, true);
    if ($cookie) {
        curl_setopt($ch2, CURLOPT_COOKIE, $cookie);
    }
    $postResp = curl_exec($ch2);
    
    // Check if new cookie was issued, otherwise keep old cookie
    if (preg_match('/Set-Cookie:\s*([^;]+)/i', $postResp ?: '', $m2)) {
        $cookie = $m2[1];
    }
    
    $status = curl_getinfo($ch2, CURLINFO_HTTP_CODE);
    if ($status === 302) {
        return $cookie;
    }
    return null;
}

$adminCookie = get_session_cookie('mohameduvaish132@gmail.com', 'uvaish123', 'Admin');
$facCookie = get_session_cookie('faculty@atts.edu', 'faculty123', 'Faculty');
$coordCookie = get_session_cookie('coordinator@atts.edu', 'coord1234', 'Coordinator');
$hodCookie = get_session_cookie('hod@atts.edu', 'hod123', 'HoD');
$directorCookie = get_session_cookie('director@atts.edu', 'director123', 'Principal');



record_test("Auth Session", "Admin session established", !empty($adminCookie), "Cookie: " . substr($adminCookie ?: 'none', 0, 15));
record_test("Auth Session", "Faculty session established", !empty($facCookie), "Cookie: " . substr($facCookie ?: 'none', 0, 15));
record_test("Auth Session", "Coordinator session established", !empty($coordCookie), "Cookie: " . substr($coordCookie ?: 'none', 0, 15));
record_test("Auth Session", "HoD session established", !empty($hodCookie), "Cookie: " . substr($hodCookie ?: 'none', 0, 15));
record_test("Auth Session", "Director session established", !empty($directorCookie), "Cookie: " . substr($directorCookie ?: 'none', 0, 15));

// Test 2: Unauthenticated Access to Protected Pages
$unauthPages = ['dashboard.php', 'reports.php', 'export.php', 'users.php', 'admin-metrics.php', 'upload.php'];
foreach ($unauthPages as $page) {
    $res = http_get($page);
    $blocked = ($res['status'] === 302 || $res['status'] === 403 || strpos($res['headers'], 'Location: login.php') !== false || strpos($res['body'], 'Sign in') !== false);
    record_test("Unauthenticated Guard", "Blocked access to $page without session", $blocked, "Status: {$res['status']}");
}

// Test 3: Faculty Role Restrictions
// Faculty trying to access users.php (Admin only)
$facUsers = http_get('users.php', $facCookie);
$facBlockedUsers = ($facUsers['status'] === 403 || $facUsers['status'] === 302 || strpos($facUsers['body'], 'Access Denied') !== false || strpos($facUsers['headers'], 'denied.php') !== false);
record_test("Role Guard", "Faculty blocked from users.php", $facBlockedUsers, "Status: {$facUsers['status']}");

// Faculty trying to access admin-metrics.php
$facMetrics = http_get('admin-metrics.php', $facCookie);
$facBlockedMetrics = ($facMetrics['status'] === 403 || $facMetrics['status'] === 302 || strpos($facMetrics['body'], 'Access Denied') !== false || strpos($facMetrics['headers'], 'denied.php') !== false);
record_test("Role Guard", "Faculty blocked from admin-metrics.php", $facBlockedMetrics, "Status: {$facMetrics['status']}");

// Faculty accessing reports.php
$facReports = http_get('reports.php', $facCookie);
record_test("Reports Access", "Faculty can access reports.php", $facReports['status'] === 200, "Status: {$facReports['status']}");

// Test 4: HoD Review Restrictions
// HoD trying to access users.php
$hodUsers = http_get('users.php', $hodCookie);
$hodBlockedUsers = ($hodUsers['status'] === 403 || $hodUsers['status'] === 302 || strpos($hodUsers['body'], 'Access Denied') !== false || strpos($hodUsers['headers'], 'denied.php') !== false);
record_test("Role Guard", "HoD blocked from users.php", $hodBlockedUsers, "Status: {$hodUsers['status']}");

// HoD accessing reports.php
$hodReports = http_get('reports.php', $hodCookie);
record_test("Reports Access", "HoD can access reports.php", $hodReports['status'] === 200, "Status: {$hodReports['status']}");

// Test 5: Director / Institutional Oversight
$dirReports = http_get('reports.php', $directorCookie);
record_test("Reports Access", "Director can access reports.php", $dirReports['status'] === 200, "Status: {$dirReports['status']}");

$dirExec = http_get('executive-meeting-report.php', $directorCookie);
record_test("Executive Report", "Director can view executive meeting report", $dirExec['status'] === 200, "Status: {$dirExec['status']}");

// Test 6: Export functionality
$adminExport = http_get('export.php?format=csv&academic_year=2025-26', $adminCookie);
record_test("Export Data", "Admin can invoke export.php (status 200)", $adminExport['status'] === 200, "Status: {$adminExport['status']} | Length: " . strlen($adminExport['body']));

// Test 7: Targets Page
$targetsPage = http_get('targets.php', $adminCookie);
record_test("Targets Access", "Admin can view targets.php", $targetsPage['status'] === 200, "Status: {$targetsPage['status']}");

// Test 8: Present Targets
$presentTargets = http_get('present-targets.php', $adminCookie);
record_test("Targets Presentation", "Admin can view present-targets.php", $presentTargets['status'] === 200, "Status: {$presentTargets['status']}");

echo "========================================================================\n";
$total = count($testResults);
$passed = count(array_filter($testResults, fn($t) => $t['passed']));
echo "REPORTS & EXPORTS AUDIT: $passed / $total PASSED\n";
echo "========================================================================\n";
