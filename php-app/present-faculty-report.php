<?php
require_once __DIR__ . '/inc/auth.php';
require_once __DIR__ . '/inc/icons.php';
require_once __DIR__ . '/models/FacultyAchievement.php';
require_once __DIR__ . '/models/FacultyTargetPresentation.php';
require_once __DIR__ . '/models/User.php';

if (!defined('REPORT_INSTITUTION')) {
    define('REPORT_INSTITUTION', 'Mohamed Sathak Engineering College');
}

$user = require_login();

$targetFacultyId = (int) input('id', 0);
if (!$targetFacultyId) {
    $targetFacultyId = (int) $user['id'];
}

if ($user['role'] === 'Faculty' && (int) input('id', 0) && (int) input('id') !== (int) $user['id']) {
    http_response_code(403);
    require __DIR__ . '/denied.php';
    exit;
}

if (!can_user_view_faculty_report($user, $targetFacultyId)) {
    http_response_code(403);
    require __DIR__ . '/denied.php';
    exit;
}

$rawYear = trim((string) (input('academic_year') ?: input('year') ?: ''));
if (preg_match('/^(\d{4})-(\d{4})$/', $rawYear, $ym)) {
    $rawYear = $ym[1] . '-' . substr($ym[2], -2);
}
$years = academic_years();
$academicYear = ($rawYear !== '' && in_array($rawYear, $years, true))
    ? $rawYear
    : active_academic_year();

$facultyProfile = faculty_profile_details($targetFacultyId);

if (!$facultyProfile) {
    http_response_code(404);
    echo "<h1>404 Not Found</h1><p>Faculty record not found.</p>";
    exit;
}

$dataset    = faculty_target_presentation_dataset($facultyProfile, $academicYear);
$isEmbedded = ((string) input('embed') === '1');

$from     = trim((string) input('from', ''));
$referer  = (string) ($_SERVER['HTTP_REFERER'] ?? '');
$userRole = $user['role'] ?? '';

$faParams = [];
if (!empty($academicYear)) {
    $faParams['academic_year'] = $academicYear;
}
if (input('return_dept')) {
    $faParams['department'] = input('return_dept');
}
if (input('return_cat')) {
    $faParams['category'] = input('return_cat');
}
$faUrl = url('faculty-achievements.php') . ($faParams ? '?' . http_build_query($faParams) : '');

if ($from === 'faculty-achievements' || $from === 'faculty_achievements' || strpos($referer, 'faculty-achievements.php') !== false) {
    $exitUrl = $faUrl;
} elseif ($from === 'reports' || strpos($referer, 'reports.php') !== false) {
    $exitUrl = url('reports.php');
} elseif ($from === 'individual' || $from === 'individual-faculty-report' || strpos($referer, 'individual-faculty-report.php') !== false) {
    $exitUrl = url('individual-faculty-report.php?id=' . $targetFacultyId . (!empty($academicYear) ? '&academic_year=' . urlencode($academicYear) : ''));
} else {
    if (in_array($userRole, ['Principal', 'Director'], true)) {
        $exitUrl = $faUrl;
    } else {
        $exitUrl = url('individual-faculty-report.php?id=' . $targetFacultyId . (!empty($academicYear) ? '&academic_year=' . urlencode($academicYear) : ''));
    }
}

$switchYearParams = ['id' => $targetFacultyId];
if (!empty($from)) {
    $switchYearParams['from'] = $from;
}
if (input('return_dept')) {
    $switchYearParams['return_dept'] = input('return_dept');
}
if (input('return_cat')) {
    $switchYearParams['return_cat'] = input('return_cat');
}
if ($isEmbedded) {
    $switchYearParams['embed'] = '1';
}
$yearSwitchBaseUrl = url('present-faculty-report.php') . '?' . http_build_query($switchYearParams) . '&academic_year=';

require __DIR__ . '/views/present_faculty_targets.php';
