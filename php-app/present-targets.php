<?php
/**
 * Interactive Targets Presentation View
 * ATTS IQAC Portal — Mohamed Sathak Engineering College
 *
 * Implements the full 38-slide Institutional Academic Targets Presentation:
 * Slide 1: Overall Institutional Target Summary (Ref 2 Layout)
 * Slide 2: Admin Summary
 * Slide 3: Dean Summary
 * Slide 4: Principal Summary
 * Slide 5: Overall Target Fixed vs Target Achieved
 * Slide 6: Department-Wise Target Performance
 * Slide 7: All Departments Contribution (Ref 1 Layout)
 * Slides 8–37: The 30 individually configured Institutional Academic Target sections
 * Slide 38: Final Institutional Target Performance Summary Scorecard
 */

declare(strict_types=1);

require_once __DIR__ . '/inc/auth.php';
require_once __DIR__ . '/inc/icons.php';
require_once __DIR__ . '/models/TargetPresentation.php';

$user = require_login();

$userRole = (string) ($user['role'] ?? '');

// =========================================================================
// FACULTY & COORDINATOR ACHIEVEMENT PRESENTATION (Roles: Faculty, Coordinator)
// =========================================================================
if (in_array($userRole, ['Faculty', 'Coordinator'], true)) {
    require_once __DIR__ . '/models/FacultyTargetPresentation.php';

    // 1. Resolve Coordinator's or Faculty member's linked faculty profile
    $facultyProfile = resolve_faculty_presentation_profile($user);
    if (!$facultyProfile) {
        http_response_code(403);
        echo "<!DOCTYPE html><html lang='en'><head><meta charset='UTF-8'><title>403 Forbidden</title></head><body style='font-family:sans-serif; background:#0D1427; color:#fff; display:flex; align-items:center; justify-content:center; height:100vh; margin:0;'><div style='text-align:center; padding:30px; background:#1E2B52; border-radius:10px;'><h2>403 Forbidden</h2><p>Unable to resolve a valid faculty profile for this account. No department or faculty mapping found.</p></div></body></html>";
        exit;
    }

    // 2. Strict Server-Side Security Checks:
    // Block any attempt to inspect another faculty member's presentation or department via URL parameters
    $reqFacultyId = input('id') ?: input('faculty_id') ?: input('user_id') ?: null;
    if ($reqFacultyId !== null && (int) $reqFacultyId !== (int) $facultyProfile['id']) {
        http_response_code(403);
        echo "<!DOCTYPE html><html lang='en'><head><meta charset='UTF-8'><title>403 Forbidden</title></head><body style='font-family:sans-serif; background:#0D1427; color:#fff; display:flex; align-items:center; justify-content:center; height:100vh; margin:0;'><div style='text-align:center; padding:30px; background:#1E2B52; border-radius:10px;'><h2>403 Forbidden</h2><p>You are not authorized to view another faculty member's achievement presentation.</p></div></body></html>";
        exit;
    }

    $reqFacultyName = input('faculty') ?: input('name') ?: null;
    if ($reqFacultyName !== null && strcasecmp(trim((string) $reqFacultyName), trim((string) $facultyProfile['name'])) !== 0) {
        http_response_code(403);
        echo "<!DOCTYPE html><html lang='en'><head><meta charset='UTF-8'><title>403 Forbidden</title></head><body style='font-family:sans-serif; background:#0D1427; color:#fff; display:flex; align-items:center; justify-content:center; height:100vh; margin:0;'><div style='text-align:center; padding:30px; background:#1E2B52; border-radius:10px;'><h2>403 Forbidden</h2><p>You are not authorized to view another faculty member's achievement presentation.</p></div></body></html>";
        exit;
    }

    $reqDept = trim((string) (input('dept') ?: input('department') ?: ''));
    $userDept = trim((string) ($facultyProfile['department'] ?? ''));
    if ($reqDept !== '' && !department_names_match($reqDept, $userDept)) {
        http_response_code(403);
        echo "<!DOCTYPE html><html lang='en'><head><meta charset='UTF-8'><title>403 Forbidden</title></head><body style='font-family:sans-serif; background:#0D1427; color:#fff; display:flex; align-items:center; justify-content:center; height:100vh; margin:0;'><div style='text-align:center; padding:30px; background:#1E2B52; border-radius:10px;'><h2>403 Forbidden</h2><p>You are not authorized to view another department's presentation.</p></div></body></html>";
        exit;
    }

    $reqRole = input('role');
    if ($reqRole !== null && trim((string) $reqRole) !== '' && !in_array(trim((string) $reqRole), ['Faculty', 'Coordinator'], true)) {
        http_response_code(403);
        echo "<!DOCTYPE html><html lang='en'><head><meta charset='UTF-8'><title>403 Forbidden</title></head><body style='font-family:sans-serif; background:#0D1427; color:#fff; display:flex; align-items:center; justify-content:center; height:100vh; margin:0;'><div style='text-align:center; padding:30px; background:#1E2B52; border-radius:10px;'><h2>403 Forbidden</h2><p>Invalid role request.</p></div></body></html>";
        exit;
    }

    // 3. Academic Year Synchronization:
    // Respect authorized selection from dashboard or default to centralized active academic year
    $rawYear = trim((string) (input('academic_year') ?: input('year') ?: ''));
    if (preg_match('/^(\d{4})-(\d{4})$/', $rawYear, $ym)) {
        $rawYear = $ym[1] . '-' . substr($ym[2], -2);
    }
    $allowedYears = academic_years();
    if ($rawYear !== '' && in_array($rawYear, $allowedYears, true)) {
        $academicYear = $rawYear;
    } else {
        $academicYear = active_academic_year();
    }

    // 4. Load dataset strictly scoped to resolved faculty profile
    $dataset    = faculty_target_presentation_dataset($facultyProfile, $academicYear);
    $isEmbedded = ((string) input('embed') === '1');
    $exitUrl    = url('dashboard.php');

    require __DIR__ . '/views/present_faculty_targets.php';
    exit;
}

$isHoDRole = ($userRole === 'HoD');
$requestedDept = trim((string) (input('dept') ?: input('department') ?: ''));

if ($isHoDRole) {
    $authorizedDept = trim((string) ($user['department'] ?? ''));
    if ($authorizedDept === '') {
        http_response_code(403);
        echo "<!DOCTYPE html><html lang='en'><head><meta charset='UTF-8'><title>403 Forbidden</title></head><body style='font-family:sans-serif; background:#0D1427; color:#fff; display:flex; align-items:center; justify-content:center; height:100vh; margin:0;'><div style='text-align:center; padding:30px; background:#1E2B52; border-radius:10px;'><h2>403 Forbidden</h2><p>No department is assigned to your account.</p></div></body></html>";
        exit;
    }
    // Server-side security check: Block attempting to inspect another department via URL parameter
    if ($requestedDept !== '' && !department_names_match($requestedDept, $authorizedDept)) {
        http_response_code(403);
        echo "<!DOCTYPE html><html lang='en'><head><meta charset='UTF-8'><title>403 Forbidden</title></head><body style='font-family:sans-serif; background:#0D1427; color:#fff; display:flex; align-items:center; justify-content:center; height:100vh; margin:0;'><div style='text-align:center; padding:30px; background:#1E2B52; border-radius:10px;'><h2>403 Forbidden</h2><p>You are not authorized to view another department's targets presentation.</p></div></body></html>";
        exit;
    }
    $department = $authorizedDept;
    $isDepartmentMode = true;
} else {
    // Admin, Director, Principal, Dean can view a specific department presentation if requested
    if ($requestedDept !== '') {
        $department = $requestedDept;
        $isDepartmentMode = true;
    } else {
        $department = null;
        $isDepartmentMode = false;
    }
}

if ($isDepartmentMode) {
    // Department-Specific Presentation (35 Slides)
    $deptDataset = department_presentation_dataset($department, $user);
    $academicYear         = $deptDataset['academic_year'];
    $summary              = $deptDataset['summary'];
    $classifiedTargets    = $deptDataset['targets'];
    $facultyContributions = $deptDataset['faculty_contributions'];
    $sections30           = $deptDataset['sections_30'];
    $attentionCategories  = $deptDataset['attention_categories'];
    $totalUploadedRecords = $deptDataset['total_uploaded_records'];
    $totalSlides          = 35;
} else {
    // Institutional Presentation for authorized roles (Admin, Dean, Principal)
    $rawYear = trim((string) (input('academic_year') ?: input('year') ?: ''));
    if (preg_match('/^(\d{4})-(\d{4})$/', $rawYear, $ym)) {
        $rawYear = $ym[1] . '-' . substr($ym[2], -2);
    }
    $allowedYears = academic_years();
    if ($rawYear !== '' && in_array($rawYear, $allowedYears, true)) {
        $academicYear = $rawYear;
    } else {
        $academicYear = active_academic_year();
    }
    $dataset = targets_presentation_dataset($user, $academicYear);
    $academicYear     = $dataset['academic_year'];
    $summary          = $dataset['summary'];
    $adminSummary     = $dataset['admin_summary'];
    $deanSummary      = $dataset['dean_summary'];
    $principalSummary = $dataset['principal_summary'];
    $topDepartments   = $dataset['top_departments'];
    $allDepartments   = $dataset['all_departments'];
    $sections30       = array_values($dataset['sections_30']);
    $allTargets       = $dataset['targets'];
    $totalSlides      = 3 + count($sections30);
}

$isEmbedded = ((string) input('embed') === '1');
$exitUrl    = url('dashboard.php');
if (!empty($_SERVER['HTTP_REFERER']) && strpos($_SERVER['HTTP_REFERER'], 'targets.php') !== false) {
    $exitUrl = url('targets.php');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= $isDepartmentMode ? e($department) . ' — Department Targets Presentation' : 'Institutional Academic Targets Presentation' ?> — Academic Year <?= e($academicYear) ?> — ATTS IQAC</title>
  <?php require __DIR__ . '/inc/favicon.php'; ?>
  <style>
    :root {
      --navy: #131D3B;
      --navy-dark: #0D1427;
      --navy-surface: #1E2B52;
      --navy-50: #F4F6FA;
      --navy-100: #E2E8F0;
      --orange: #FF4F01;
      --orange-hover: #E04400;
      --orange-50: #FFF1EB;
      --orange-100: #FFE4D6;
      --ink: #131D3B;
      --ink-muted: #5A6785;
      --ink-faint: #8A97B0;
      --surface: #FFFFFF;
      --hairline: #E4E9F2;
      --hairline-soft: #F1F5F9;
      --success: #10B981;
      --success-50: #ECFDF5;
      --warning: #F59E0B;
      --warning-50: #FFFBEB;
      --danger: #EF4444;
      --danger-50: #FEF2F2;
      --info: #3B82F6;
      --info-50: #EFF6FF;
      --shadow-sm: 0 1px 3px rgba(19, 29, 59, 0.05);
      --shadow-md: 0 4px 14px rgba(19, 29, 59, 0.07);
      --shadow-lg: 0 12px 28px rgba(19, 29, 59, 0.12);
      --r-sm: 6px;
      --r-md: 10px;
      --r-lg: 14px;
    }

    * {
      box-sizing: border-box;
      margin: 0;
      padding: 0;
    }

    body {
      font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
      background: #F8FAFC;
      color: var(--ink);
      line-height: 1.5;
      min-height: 100vh;
      display: flex;
      flex-direction: column;
      overflow-x: hidden;
      user-select: none;
    }

    /* Top Control Header */
    .present-header {
      background: var(--navy);
      color: #FFFFFF;
      padding: 12px 24px;
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 16px;
      border-bottom: 2px solid var(--orange);
      box-shadow: 0 2px 10px rgba(0,0,0,0.15);
      position: sticky;
      top: 0;
      z-index: 100;
    }

    .present-brand {
      display: flex;
      align-items: center;
      gap: 12px;
    }

    .present-logo-badge {
      background: var(--orange);
      color: #FFFFFF;
      font-weight: 800;
      font-size: 13px;
      padding: 4px 10px;
      border-radius: var(--r-sm);
      letter-spacing: 0.05em;
      display: inline-flex;
      align-items: center;
      gap: 6px;
    }

    .present-title-group h1 {
      font-size: 15px;
      font-weight: 700;
      color: #FFFFFF;
      margin: 0;
      display: flex;
      align-items: center;
      gap: 8px;
    }

    .present-title-group p {
      font-size: 11.5px;
      color: #94A3B8;
      margin: 0;
    }

    .header-center-info {
      display: flex;
      align-items: center;
      gap: 12px;
    }

    .header-year-pill {
      background: rgba(255, 255, 255, 0.1);
      border: 1px solid rgba(255, 255, 255, 0.2);
      border-radius: 20px;
      padding: 3px 12px;
      font-size: 12px;
      font-weight: 600;
      color: #E2E8F0;
      display: inline-flex;
      align-items: center;
      gap: 6px;
    }

    .header-year-dot {
      width: 7px;
      height: 7px;
      border-radius: 50%;
      background: #10B981;
    }

    .slide-counter-display {
      font-size: 13px;
      font-weight: 700;
      color: #CBD5E1;
      letter-spacing: 0.04em;
    }

    .present-controls {
      display: flex;
      align-items: center;
      gap: 8px;
    }

    .btn-ctrl {
      background: rgba(255, 255, 255, 0.12);
      color: #FFFFFF;
      border: 1px solid rgba(255, 255, 255, 0.2);
      padding: 6px 14px;
      border-radius: var(--r-sm);
      font-size: 12.5px;
      font-weight: 600;
      cursor: pointer;
      display: inline-flex;
      align-items: center;
      gap: 6px;
      transition: all 0.15s ease;
    }

    .btn-ctrl:hover:not(:disabled) {
      background: rgba(255, 255, 255, 0.22);
      border-color: rgba(255, 255, 255, 0.35);
    }

    .btn-ctrl:disabled {
      opacity: 0.4;
      cursor: not-allowed;
    }

    .btn-ctrl.btn-primary {
      background: var(--orange);
      border-color: var(--orange);
    }

    .btn-ctrl.btn-primary:hover:not(:disabled) {
      background: var(--orange-hover);
      border-color: var(--orange-hover);
    }

    .btn-ctrl.btn-close-present {
      background: rgba(239, 68, 68, 0.2);
      border-color: rgba(239, 68, 68, 0.4);
      color: #FCA5A5;
    }

    .btn-ctrl.btn-close-present:hover {
      background: rgba(239, 68, 68, 0.35);
      color: #FFFFFF;
    }

    /* Presentation Viewport */
    .present-viewport {
      flex: 1;
      position: relative;
      display: flex;
      flex-direction: column;
      padding: 24px;
      max-width: 1440px;
      width: 100%;
      margin: 0 auto;
    }

    /* Individual Slide */
    .present-slide {
      display: none;
      flex-direction: column;
      width: 100%;
      animation: fadeInSlide 0.25s ease-out;
    }

    .present-slide.active {
      display: flex;
    }

    @keyframes fadeInSlide {
      from { opacity: 0; transform: translateY(6px); }
      to { opacity: 1; transform: translateY(0); }
    }

    /* Slide Header */
    .slide-header {
      display: flex;
      justify-content: space-between;
      align-items: flex-start;
      margin-bottom: 20px;
      padding-bottom: 14px;
      border-bottom: 1px solid var(--hairline);
      gap: 16px;
    }

    .slide-title-wrap h2 {
      font-size: 22px;
      font-weight: 800;
      color: var(--navy);
      display: flex;
      align-items: center;
      gap: 10px;
      letter-spacing: -0.01em;
    }

    .slide-title-wrap p {
      font-size: 13.5px;
      color: var(--ink-muted);
      margin-top: 3px;
    }

    .slide-badge-wrap {
      display: flex;
      align-items: center;
      gap: 8px;
      flex-shrink: 0;
    }

    .badge-pill {
      font-size: 12px;
      font-weight: 700;
      padding: 4px 12px;
      border-radius: 20px;
      display: inline-flex;
      align-items: center;
      gap: 5px;
      text-transform: uppercase;
      letter-spacing: 0.04em;
    }

    .badge-pill.brand {
      background: var(--orange-50);
      color: var(--orange);
      border: 1px solid var(--orange-100);
    }

    .badge-pill.success {
      background: var(--success-50);
      color: var(--success);
      border: 1px solid #A7F3D0;
    }

    .badge-pill.warning {
      background: var(--warning-50);
      color: #D97706;
      border: 1px solid #FDE68A;
    }

    .badge-pill.danger {
      background: var(--danger-50);
      color: var(--danger);
      border: 1px solid #FECACA;
    }

    .badge-pill.info {
      background: var(--info-50);
      color: var(--info);
      border: 1px solid #BFDBFE;
    }

    .badge-pill.neutral {
      background: #F1F5F9;
      color: #475569;
      border: 1px solid #CBD5E1;
    }

    /* KPI Cards Grid */
    .kpi-cards-grid {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
      gap: 16px;
      margin-bottom: 24px;
    }

    .kpi-card {
      background: var(--surface);
      border: 1px solid var(--hairline);
      border-radius: var(--r-lg);
      padding: 20px 18px;
      box-shadow: var(--shadow-sm);
      position: relative;
      overflow: hidden;
      display: flex;
      flex-direction: column;
      justify-content: space-between;
    }

    .kpi-card::before {
      content: "";
      position: absolute;
      top: 0;
      left: 0;
      right: 0;
      height: 4px;
      background: var(--hairline);
    }

    .kpi-card.accent-navy::before   { background: var(--navy); }
    .kpi-card.accent-orange::before { background: var(--orange); }
    .kpi-card.accent-green::before  { background: var(--success); }
    .kpi-card.accent-blue::before   { background: var(--info); }
    .kpi-card.accent-red::before    { background: var(--danger); }

    .kpi-top {
      display: flex;
      justify-content: space-between;
      align-items: center;
      margin-bottom: 10px;
    }

    .kpi-label {
      font-size: 12px;
      font-weight: 700;
      color: var(--ink-muted);
      text-transform: uppercase;
      letter-spacing: 0.05em;
    }

    .kpi-icon {
      width: 32px;
      height: 32px;
      border-radius: var(--r-sm);
      display: flex;
      align-items: center;
      justify-content: center;
    }

    .kpi-icon.navy   { background: var(--navy-50); color: var(--navy); }
    .kpi-icon.orange { background: var(--orange-50); color: var(--orange); }
    .kpi-icon.green  { background: var(--success-50); color: var(--success); }
    .kpi-icon.blue   { background: var(--info-50); color: var(--info); }
    .kpi-icon.red    { background: var(--danger-50); color: var(--danger); }

    .kpi-val {
      font-size: 32px;
      font-weight: 800;
      color: var(--navy);
      line-height: 1.1;
      margin-bottom: 4px;
      letter-spacing: -0.02em;
    }

    .kpi-sub {
      font-size: 12px;
      color: var(--ink-faint);
    }

    /* Split Grids */
    .split-grid-2 {
      display: grid;
      grid-template-columns: 1fr 1fr;
      gap: 20px;
      margin-bottom: 20px;
    }

    @media (max-width: 992px) {
      .split-grid-2 {
        grid-template-columns: 1fr;
      }
    }

    /* Panel Card */
    .panel-card {
      background: var(--surface);
      border: 1px solid var(--hairline);
      border-radius: var(--r-lg);
      padding: 20px;
      box-shadow: var(--shadow-sm);
    }

    .panel-head {
      display: flex;
      justify-content: space-between;
      align-items: center;
      margin-bottom: 16px;
      padding-bottom: 12px;
      border-bottom: 1px solid var(--hairline-soft);
    }

    .panel-title {
      font-size: 15px;
      font-weight: 700;
      color: var(--navy);
      display: flex;
      align-items: center;
      gap: 8px;
    }

    /* Present Tables */
    .table-container {
      width: 100%;
      overflow-x: auto;
      border: 1px solid var(--hairline);
      border-radius: var(--r-md);
      background: var(--surface);
    }

    .present-table {
      width: 100%;
      border-collapse: collapse;
      text-align: left;
      font-size: 13px;
    }

    .present-table th {
      background: var(--navy-50);
      color: var(--navy);
      font-weight: 700;
      padding: 12px 14px;
      border-bottom: 2px solid var(--hairline);
      font-size: 12px;
      text-transform: uppercase;
      letter-spacing: 0.04em;
    }

    .present-table td {
      padding: 12px 14px;
      border-bottom: 1px solid var(--hairline-soft);
      color: var(--ink);
    }

    .present-table tr:last-child td {
      border-bottom: none;
    }

    .present-table tbody tr:hover {
      background: #F8FAFC;
    }

    .present-table tfoot td {
      background: var(--navy-50);
      font-weight: 800;
      border-top: 2px solid var(--hairline);
    }

    .num-align {
      text-align: right;
      font-variant-numeric: tabular-nums;
    }

    /* Progress bar */
    .progress-track {
      background: #E2E8F0;
      border-radius: 10px;
      height: 10px;
      overflow: hidden;
      width: 100%;
    }

    .progress-fill {
      background: var(--orange);
      height: 100%;
      border-radius: 10px;
      transition: width 0.3s ease;
    }

    .progress-fill.success {
      background: var(--success);
    }

    /* Podium Cards for Top 3 */
    .podium-grid {
      display: grid;
      grid-template-columns: repeat(3, 1fr);
      gap: 16px;
      margin-bottom: 20px;
    }

    @media (max-width: 768px) {
      .podium-grid {
        grid-template-columns: 1fr;
      }
    }

    .podium-card {
      background: var(--surface);
      border: 1px solid var(--hairline);
      border-radius: var(--r-md);
      padding: 18px 16px;
      text-align: center;
      position: relative;
      box-shadow: var(--shadow-sm);
    }

    .podium-rank-badge {
      width: 34px;
      height: 34px;
      border-radius: 50%;
      background: var(--navy);
      color: #FFFFFF;
      font-weight: 800;
      font-size: 15px;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      margin-bottom: 10px;
    }

    .podium-card:nth-child(1) .podium-rank-badge {
      background: var(--orange);
      box-shadow: 0 0 0 3px var(--orange-100);
    }

    .podium-dept-name {
      font-size: 18px;
      font-weight: 800;
      color: var(--navy);
      margin-bottom: 4px;
    }

    .podium-pct {
      font-size: 26px;
      font-weight: 800;
      color: var(--orange);
      margin-bottom: 8px;
    }

    .podium-stats {
      font-size: 12px;
      color: var(--ink-muted);
      line-height: 1.6;
    }

    /* Comparison Bar Row */
    .bar-row {
      display: flex;
      align-items: center;
      gap: 12px;
      margin-bottom: 10px;
      font-size: 13px;
    }

    .bar-row-label {
      width: 90px;
      font-weight: 700;
      color: var(--navy);
      flex-shrink: 0;
    }

    .bar-row-track {
      flex: 1;
      background: var(--navy-50);
      border-radius: 6px;
      height: 22px;
      overflow: hidden;
      position: relative;
    }

    .bar-row-fill {
      height: 100%;
      border-radius: 6px;
      transition: width 0.3s ease;
    }

    .bar-row-val {
      width: 60px;
      text-align: right;
      font-weight: 700;
      font-size: 12px;
      color: var(--navy);
      flex-shrink: 0;
    }

    /* Bottom Navigation / Hints */
    .present-footer {
      background: var(--navy-dark);
      color: #FFFFFF;
      padding: 10px 24px;
      display: flex;
      align-items: center;
      justify-content: space-between;
      border-top: 1px solid rgba(255, 255, 255, 0.1);
      font-size: 12px;
      position: sticky;
      bottom: 0;
      z-index: 100;
    }

    .footer-hints {
      display: flex;
      align-items: center;
      gap: 16px;
      color: #94A3B8;
    }

    .footer-hint-item {
      display: inline-flex;
      align-items: center;
      gap: 6px;
    }

    .footer-hint-key {
      background: rgba(255, 255, 255, 0.15);
      color: #E2E8F0;
      padding: 1px 6px;
      border-radius: 4px;
      font-weight: 700;
      font-size: 11px;
    }

    .footer-progress-dots {
      display: flex;
      align-items: center;
      gap: 4px;
      max-width: 50vw;
      overflow-x: auto;
      padding: 4px 0;
    }

    .dot-step {
      width: 8px;
      height: 8px;
      border-radius: 50%;
      background: rgba(255, 255, 255, 0.25);
      cursor: pointer;
      transition: all 0.2s ease;
      flex-shrink: 0;
    }

    .dot-step.active {
      background: var(--orange);
      transform: scale(1.3);
    }

    .empty-box {
      background: var(--navy-50);
      border: 1px dashed var(--hairline);
      border-radius: var(--r-md);
      padding: 28px 20px;
      text-align: center;
      color: var(--ink-muted);
      font-size: 13px;
    }

    /* Two-Panel Metric Layout (Top 3 & All Department Data) */
    .top3-table td, .top3-table th {
      padding: 12px 14px;
    }
    .rank-pill {
      width: 26px;
      height: 26px;
      border-radius: 50%;
      background: var(--navy);
      color: #FFFFFF;
      font-weight: 800;
      font-size: 12px;
      display: inline-flex;
      align-items: center;
      justify-content: center;
    }
    .rank-pill.rank-1 {
      background: var(--orange);
      box-shadow: 0 0 0 3px var(--orange-100);
    }
    .rank-pill.rank-2 {
      background: var(--navy);
    }
    .rank-pill.rank-3 {
      background: #475569;
    }
    .all-dept-scroll {
      max-height: 380px;
      overflow-y: auto;
      border-radius: var(--r-md);
      border: 1px solid var(--hairline);
    }
    .all-dept-table th {
      position: sticky;
      top: 0;
      background: var(--navy-50);
      z-index: 2;
    }
    .all-dept-table tfoot td {
      position: sticky;
      bottom: 0;
      background: var(--navy-50);
      z-index: 2;
      border-top: 2px solid var(--hairline);
      font-weight: 800;
    }

    /* 5-KPI Grid for Slide 1 */
    .kpi-5-grid {
      display: grid;
      grid-template-columns: repeat(5, 1fr);
      gap: 16px;
      margin-bottom: 20px;
    }
    @media (max-width: 1024px) {
      .kpi-5-grid {
        grid-template-columns: repeat(2, 1fr);
      }
    }
    .progress-stacked-track {
      display: flex;
      height: 12px;
      border-radius: 8px;
      overflow: hidden;
      background: var(--navy-50);
      margin-bottom: 10px;
    }
    .progress-segment {
      height: 100%;
      transition: width 0.3s ease;
    }
    .progress-segment.achieved { background: var(--success); }
    .progress-segment.in-progress { background: var(--orange); }
    .progress-segment.not-completed { background: var(--danger); }
  </style>
</head>
<body>

  <!-- Top Presentation Header -->
  <header class="present-header">
    <div class="present-brand">
      <picture>
        <source srcset="<?= e(url('assets/img/iqac-logo-white.webp')) ?>" type="image/webp">
        <img src="<?= e(url('assets/img/iqac-logo-white.png')) ?>" alt="IQAC" style="height:38px; width:auto; object-fit:contain; flex-shrink:0;">
      </picture>
      <span class="present-logo-badge"><?= icon('target', 16) ?> ATTS IQAC <?= $isDepartmentMode ? '&middot; ' . e($department) : '' ?></span>
      <div class="present-title-group">
        <h1><?= $isDepartmentMode ? e($department) . ' &middot; Department Targets Presentation' : 'Institutional Academic Targets Presentation' ?></h1>
        <p>Mohamed Sathak Engineering College &middot; <?= $isDepartmentMode ? 'Department Quality Assurance' : 'Quality Assurance Cell' ?></p>
      </div>
    </div>

    <div class="header-center-info">
      <?php if ($isDepartmentMode): ?>
        <div class="header-year-pill">
          <span class="header-year-dot"></span>
          <span>Department: <?= e($department) ?></span>
        </div>
      <?php endif; ?>
      <div class="header-year-pill">
        <span class="header-year-dot"></span>
        <span>Academic Year: <?= e($academicYear) ?></span>
      </div>
      <div class="slide-counter-display" id="slideCounterText">
        Slide 1 of <?= $totalSlides ?>
      </div>
    </div>

    <div class="present-controls">
      <button type="button" class="btn-ctrl" id="btnPrevSlide" title="Previous Slide (←)">
        <?= icon('chevron-left', 14) ?> Prev
      </button>
      <button type="button" class="btn-ctrl btn-primary" id="btnNextSlide" title="Next Slide (→)">
        Next <?= icon('chevron-right', 14) ?>
      </button>
      <button type="button" class="btn-ctrl" id="btnAutoAdvance" title="Toggle Auto Advance">
        <?= icon('clock', 14) ?> <span id="autoBtnText">Auto</span>
      </button>
      <button type="button" class="btn-ctrl" id="btnFullscreen" title="Toggle Fullscreen">
        <?= icon('maximize', 14) ?>
      </button>
      <button type="button" class="btn-ctrl btn-close-present" id="btnClosePresentation" title="Close Presentation (Esc)">
        <?= icon('x', 14) ?> Close
      </button>
    </div>
  </header>

  <!-- Slide Viewport -->
  <main class="present-viewport">

  <?php if ($isDepartmentMode): ?>
    <?php require __DIR__ . '/views/department_targets_presentation.php'; ?>
  <?php else: ?>

    <!-- =================================================================== -->
    <!-- SLIDE 1: Institutional Academic Targets — Overall Summary           -->
    <!-- =================================================================== -->
    <?php
      $totTargets    = (int) ($summary['total_targets'] ?? 0);
      $achTargets    = (int) ($summary['achieved_targets'] ?? 0);
      $inProgTargets = (int) ($summary['in_progress_targets'] ?? 0);
      $notCompTargets = (int) ($summary['not_completed_targets'] ?? 0);
      $overallAttain = (float) ($summary['overall_attainment_pct'] ?? 0.0);

      $achPct    = ($totTargets > 0) ? round(($achTargets / $totTargets) * 100, 1) : 0.0;
      $inProgPct = ($totTargets > 0) ? round(($inProgTargets / $totTargets) * 100, 1) : 0.0;
      $notCompPct = ($totTargets > 0) ? round(($notCompTargets / $totTargets) * 100, 1) : 0.0;
    ?>
    <section class="present-slide active" data-slide-index="1">
      <div class="slide-header">
        <div class="slide-title-wrap">
          <div style="font-size:11.5px; font-weight:800; color:var(--orange); text-transform:uppercase; letter-spacing:0.06em; margin-bottom:3px;">
            Institutional Slide 1 of <?= $totalSlides ?> &middot; Quality Assurance Framework
          </div>
          <h2><?= icon('target', 20) ?> INSTITUTIONAL ACADEMIC TARGETS — OVERALL SUMMARY</h2>
          <p>Institution-wide academic target progress for the selected Academic Year.</p>
        </div>
        <div class="slide-badge-wrap">
          <span class="badge-pill brand"><?= icon('calendar', 13) ?> Academic Year <?= e($academicYear) ?></span>
          <span class="badge-pill success"><?= icon('shield', 13) ?> Institutional Governance</span>
        </div>
      </div>

      <!-- 5 Professional KPI Cards -->
      <div class="kpi-5-grid">
        <div class="kpi-card accent-navy">
          <div class="kpi-top">
            <span class="kpi-label">Total Active Targets</span>
            <div class="kpi-icon navy"><?= icon('target', 16) ?></div>
          </div>
          <div class="kpi-val"><?= number_format($totTargets) ?></div>
          <div class="kpi-sub">Enabled institutional targets</div>
        </div>

        <div class="kpi-card accent-green">
          <div class="kpi-top">
            <span class="kpi-label">Targets Achieved</span>
            <div class="kpi-icon green"><?= icon('check', 16) ?></div>
          </div>
          <div class="kpi-val" style="color:var(--success);"><?= number_format($achTargets) ?></div>
          <div class="kpi-sub">Benchmark goals achieved</div>
        </div>

        <div class="kpi-card accent-orange">
          <div class="kpi-top">
            <span class="kpi-label">Pending / In Progress</span>
            <div class="kpi-icon orange"><?= icon('clock', 16) ?></div>
          </div>
          <div class="kpi-val" style="color:var(--orange);"><?= number_format($inProgTargets) ?></div>
          <div class="kpi-sub">Active progression &amp; review</div>
        </div>

        <div class="kpi-card accent-red">
          <div class="kpi-top">
            <span class="kpi-label">Not Completed</span>
            <div class="kpi-icon red"><?= icon('alert-triangle', 16) ?></div>
          </div>
          <div class="kpi-val" style="color:var(--danger);"><?= number_format($notCompTargets) ?></div>
          <div class="kpi-sub">Deadline passed incomplete</div>
        </div>

        <div class="kpi-card accent-blue">
          <div class="kpi-top">
            <span class="kpi-label">Overall Attainment</span>
            <div class="kpi-icon blue"><?= icon('bar-chart', 16) ?></div>
          </div>
          <div class="kpi-val" style="color:var(--info);"><?= $overallAttain ?>%</div>
          <div class="kpi-sub">Weighted benchmark rate</div>
        </div>
      </div>

      <!-- Institutional Target Progress Indicator -->
      <div style="background:var(--surface); border:1px solid var(--hairline); border-radius:var(--r-md); padding:18px 20px; margin-bottom:20px; box-shadow:var(--shadow-sm);">
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:10px;">
          <div>
            <strong style="font-size:14px; color:var(--navy);">Institutional Target Progression &amp; Compliance Status</strong>
            <div style="font-size:12px; color:var(--ink-muted); margin-top:2px;">Consolidated status breakdown across all configured institutional targets</div>
          </div>
          <span class="badge-pill brand"><?= $summary['targets_met_pct'] ?? 0 ?>% Success Rate</span>
        </div>

        <!-- Multi-segment Stacked Progress Bar -->
        <div class="progress-stacked-track">
          <div class="progress-segment achieved" style="width:<?= $achPct ?>%;" title="Achieved: <?= $achTargets ?> (<?= $achPct ?>%)"></div>
          <div class="progress-segment in-progress" style="width:<?= $inProgPct ?>%;" title="Pending: <?= $inProgTargets ?> (<?= $inProgPct ?>%)"></div>
          <div class="progress-segment not-completed" style="width:<?= $notCompPct ?>%;" title="Not Completed: <?= $notCompTargets ?> (<?= $notCompPct ?>%)"></div>
        </div>

        <!-- Legend and Counts -->
        <div style="display:flex; flex-wrap:wrap; gap:20px; font-size:12px; margin-top:10px;">
          <div style="display:flex; align-items:center; gap:8px;">
            <span style="width:10px; height:10px; border-radius:2px; background:var(--success); display:inline-block;"></span>
            <strong><?= number_format($achTargets) ?> Achieved</strong>
            <span style="color:var(--ink-muted);">(<?= $achPct ?>%)</span>
          </div>
          <div style="display:flex; align-items:center; gap:8px;">
            <span style="width:10px; height:10px; border-radius:2px; background:var(--orange); display:inline-block;"></span>
            <strong><?= number_format($inProgTargets) ?> Pending / In Progress</strong>
            <span style="color:var(--ink-muted);">(<?= $inProgPct ?>%)</span>
          </div>
          <div style="display:flex; align-items:center; gap:8px;">
            <span style="width:10px; height:10px; border-radius:2px; background:var(--danger); display:inline-block;"></span>
            <strong><?= number_format($notCompTargets) ?> Not Completed</strong>
            <span style="color:var(--ink-muted);">(<?= $notCompPct ?>%)</span>
          </div>
        </div>
      </div>

      <!-- Institutional Overview Grid -->
      <div class="split-grid-2">
        <div class="panel-card">
          <div class="panel-head">
            <span class="panel-title"><?= icon('award', 16) ?> Strategic Quality Assurance Highlights</span>
            <span class="badge-pill brand"><?= count($sections30) ?> Active Metrics</span>
          </div>
          <div style="padding:14px 18px; font-size:13px; line-height:1.7; color:var(--ink);">
            <p><strong>Governance Framework:</strong> Quality Assurance benchmarks aligned with NAAC &amp; NBA accreditation criteria.</p>
            <p style="margin-top:8px;"><strong>Academic Departments:</strong> <?= count($allDepartments) ?> academic departments actively reporting institutional metrics.</p>
            <p style="margin-top:8px;"><strong>Monitoring Cycle:</strong> Academic Year <?= e($academicYear) ?> target tracking active with real-time audit trail.</p>
          </div>
        </div>

        <div class="panel-card">
          <div class="panel-head">
            <span class="panel-title"><?= icon('shield', 16) ?> Executive Leadership &amp; Review Status</span>
            <span class="badge-pill success"><?= icon('check', 12) ?> Active Review</span>
          </div>
          <div style="padding:14px 18px; font-size:13px; line-height:1.7; color:var(--ink);">
            <p><strong>Review Authority:</strong> Presentation configured for institutional leadership oversight (Admin, Dean, Principal).</p>
            <p style="margin-top:8px;"><strong>Review Workload:</strong> <?= number_format($summary['dean_pending_count'] ?? 0) ?> target submissions under workflow review.</p>
            <p style="margin-top:8px;"><strong>Institutional Attainment:</strong> <?= $overallAttain ?>% weighted progress toward institutional strategic milestones.</p>
          </div>
        </div>
      </div>
    </section>

    <!-- =================================================================== -->
    <!-- SLIDE 2: Targets Fixed vs Targets Achieved                          -->
    <!-- =================================================================== -->
    <section class="present-slide" data-slide-index="2">
      <div class="slide-header">
        <div class="slide-title-wrap">
          <div style="font-size:11.5px; font-weight:800; color:var(--orange); text-transform:uppercase; letter-spacing:0.06em; margin-bottom:3px;">
            Institutional Slide 2 of <?= $totalSlides ?> &middot; Comparative Benchmark
          </div>
          <h2><?= icon('bar-chart', 20) ?> TARGETS FIXED VS TARGETS ACHIEVED</h2>
          <p>Institution-wide comparison of configured target quantities against verified eligible achievements across all enabled metrics.</p>
        </div>
        <div class="slide-badge-wrap">
          <span class="badge-pill brand"><?= icon('calendar', 13) ?> Academic Year <?= e($academicYear) ?></span>
          <span class="badge-pill success"><?= count($sections30) ?> Metrics Evaluated</span>
        </div>
      </div>

      <div class="split-grid-2">
        <!-- LEFT PANEL: Visual Comparison Chart / Progress -->
        <div class="panel-card">
          <div class="panel-head">
            <span class="panel-title"><?= icon('bar-chart-2', 16) ?> Visual Performance Comparison</span>
            <span class="badge-pill brand">Metric Progress</span>
          </div>
          <div class="all-dept-scroll" style="max-height:440px; overflow-y:auto; padding:8px 14px;">
            <?php foreach ($sections30 as $sec): ?>
              <?php
                $sPct = (float) ($sec['attainment_pct'] ?? 0.0);
                $sColor = $sPct >= 100 ? 'var(--success)' : ($sPct >= 50 ? 'var(--orange)' : 'var(--danger)');
                $tfText = $sec['totals']['target_fixed_text'] ?? ($sec['target_fixed'] . ' ' . $sec['unit']);
                $avText = $sec['totals']['achieved_text'] ?? ($sec['achieved_value'] . ' ' . $sec['unit']);
              ?>
              <div style="padding:10px 0; border-bottom:1px solid var(--hairline);">
                <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:5px;">
                  <strong style="font-size:12.5px; color:var(--navy);"><?= e($sec['display_title'] ?? $sec['title']) ?></strong>
                  <span style="font-weight:800; font-size:12px; color:<?= $sColor ?>;"><?= $sPct ?>%</span>
                </div>
                <div class="progress-track" style="height:8px; margin-bottom:5px;">
                  <div class="progress-fill" style="width:<?= min(100, $sPct) ?>%; background:<?= $sColor ?>;"></div>
                </div>
                <div style="display:flex; justify-content:space-between; font-size:11px; color:var(--ink-muted);">
                  <span>Target Fixed: <strong style="color:var(--ink);"><?= e($tfText) ?></strong></span>
                  <span>Achieved: <strong style="color:var(--success);"><?= e($avText) ?></strong></span>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        </div>

        <!-- RIGHT PANEL: Consolidated Metrics Scorecard Table -->
        <div class="panel-card">
          <div class="panel-head">
            <span class="panel-title"><?= icon('file-text', 16) ?> Consolidated Metrics Scorecard</span>
            <span class="badge-pill neutral"><?= count($sections30) ?> Enabled Metrics</span>
          </div>
          <div class="all-dept-scroll" style="max-height:440px; overflow-y:auto;">
            <table class="present-table all-dept-table" style="font-size:12px;">
              <thead>
                <tr>
                  <th>Metric</th>
                  <th class="num-align">Target Fixed</th>
                  <th class="num-align">Target Achieved</th>
                  <th class="num-align">Remaining / In Progress</th>
                  <th class="num-align">Attainment</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($sections30 as $sec): ?>
                  <?php
                    $pVal = $sec['attainment_pct'];
                    $pCol = $pVal >= 100 ? 'var(--success)' : ($pVal >= 50 ? 'var(--orange)' : 'var(--danger)');
                    $tfText = $sec['totals']['target_fixed_text'] ?? ($sec['target_fixed'] . ' ' . $sec['unit']);
                    $avText = $sec['totals']['achieved_text'] ?? ($sec['achieved_value'] . ' ' . $sec['unit']);
                    $remText = $sec['totals']['remaining_text'] ?? ($sec['remaining'] . ' ' . $sec['unit']);
                  ?>
                  <tr>
                    <td style="font-weight:700; color:var(--navy);"><?= e($sec['display_title'] ?? $sec['title']) ?></td>
                    <td class="num-align" style="font-weight:600;"><?= e($tfText) ?></td>
                    <td class="num-align" style="font-weight:700; color:var(--success);"><?= e($avText) ?></td>
                    <td class="num-align" style="font-weight:600; color:var(--orange);"><?= e($remText) ?></td>
                    <td class="num-align" style="font-weight:800; color:<?= $pCol ?>;"><?= $pVal ?>%</td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
              <tfoot>
                <tr>
                  <td style="font-weight:800; color:var(--navy);">Institutional Summary</td>
                  <td class="num-align" style="font-weight:800;"><?= number_format($summary['total_target_fixed']) ?></td>
                  <td class="num-align" style="font-weight:800; color:var(--success);"><?= number_format($summary['total_target_achieved']) ?></td>
                  <td class="num-align" style="font-weight:800; color:var(--orange);"><?= number_format(max(0, $summary['total_target_fixed'] - $summary['total_target_achieved'])) ?></td>
                  <td class="num-align" style="font-weight:800; color:var(--navy);"><?= $summary['overall_attainment_pct'] ?>%</td>
                </tr>
              </tfoot>
            </table>
          </div>
        </div>
      </div>
    </section>

    <!-- =================================================================== -->
    <!-- SLIDE 3: Top 3 Department Performance & All Department Data         -->
    <!-- =================================================================== -->
    <section class="present-slide" data-slide-index="3">
      <div class="slide-header">
        <div class="slide-title-wrap">
          <div style="font-size:11.5px; font-weight:800; color:var(--orange); text-transform:uppercase; letter-spacing:0.06em; margin-bottom:3px;">
            Institutional Slide 3 of <?= $totalSlides ?> &middot; Department Analysis
          </div>
          <h2><?= icon('award', 20) ?> TOP 3 DEPARTMENT TARGET PERFORMANCE</h2>
          <p>Institutional departmental benchmark analysis and consolidated department target attainment.</p>
        </div>
        <div class="slide-badge-wrap">
          <span class="badge-pill brand"><?= icon('calendar', 13) ?> Academic Year <?= e($academicYear) ?></span>
          <span class="badge-pill success"><?= count($allDepartments) ?> Departments Configured</span>
        </div>
      </div>

      <div class="split-grid-2">
        <!-- LEFT PANEL: TOP 3 DEPARTMENTS -->
        <div class="panel-card">
          <div class="panel-head">
            <span class="panel-title"><?= icon('award', 16) ?> TOP 3 DEPARTMENTS</span>
            <span class="badge-pill brand">Best Performing</span>
          </div>
          <table class="present-table top3-table" style="font-size:12.5px;">
            <thead>
              <tr>
                <th style="width:55px;">Rank</th>
                <th>Department</th>
                <th class="num-align">Target Fixed</th>
                <th class="num-align">Achieved</th>
                <th class="num-align">Attainment</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($topDepartments as $t3): ?>
                <tr>
                  <td>
                    <span class="rank-pill rank-<?= $t3['rank'] ?>"><?= $t3['rank'] ?></span>
                  </td>
                  <td style="font-weight:700; color:<?= $t3['is_empty'] ? 'var(--ink-faint)' : 'var(--navy)' ?>;">
                    <?= e($t3['department']) ?>
                  </td>
                  <td class="num-align" style="font-weight:600; color:<?= $t3['is_empty'] ? 'var(--ink-faint)' : 'var(--ink)' ?>;">
                    <?= $t3['is_empty'] ? '—' : number_format($t3['target_fixed']) ?>
                  </td>
                  <td class="num-align" style="font-weight:700; color:<?= $t3['is_empty'] ? 'var(--ink-faint)' : 'var(--success)' ?>;">
                    <?= $t3['is_empty'] ? '—' : number_format($t3['achieved_value']) ?>
                  </td>
                  <td class="num-align" style="font-weight:700;">
                    <?php if ($t3['is_empty'] || $t3['attainment_pct'] === null): ?>
                      <span style="color:var(--ink-faint);">&mdash;</span>
                    <?php else: ?>
                      <?php $aColor = $t3['attainment_pct'] >= 100 ? 'var(--success)' : ($t3['attainment_pct'] >= 50 ? 'var(--orange)' : 'var(--danger)'); ?>
                      <span style="color:<?= $aColor ?>;"><?= $t3['attainment_pct'] ?>%</span>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>

        <!-- RIGHT PANEL: ALL DEPARTMENT CONTRIBUTIONS -->
        <div class="panel-card">
          <div class="panel-head">
            <span class="panel-title"><?= icon('building', 16) ?> ALL DEPARTMENT CONTRIBUTIONS</span>
            <span class="badge-pill neutral"><?= count($allDepartments) ?> Departments</span>
          </div>
          <div class="all-dept-scroll" style="max-height:380px; overflow-y:auto;">
            <table class="present-table all-dept-table" style="font-size:12px;">
              <thead>
                <tr>
                  <th>Department</th>
                  <th class="num-align">Enabled Targets</th>
                  <th class="num-align">Targets Achieved</th>
                  <th class="num-align">Pending / In Progress</th>
                  <th class="num-align">Not Completed</th>
                  <th class="num-align">Attainment</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($allDepartments as $d): ?>
                  <?php
                    $dAttain = $d['attainment_pct'];
                    $dCol = ($dAttain !== null)
                      ? ($dAttain >= 100 ? 'var(--success)' : ($dAttain >= 50 ? 'var(--orange)' : 'var(--danger)'))
                      : 'var(--ink-faint)';
                  ?>
                  <tr>
                    <td style="font-weight:700; color:var(--navy);"><?= e($d['department']) ?></td>
                    <td class="num-align" style="font-weight:600;">
                      <?= $d['targets_count'] > 0 ? number_format($d['targets_count']) : '<span style="color:var(--ink-muted); font-style:italic; font-size:11px;">No targets configured</span>' ?>
                    </td>
                    <td class="num-align" style="font-weight:700; color:var(--success);"><?= number_format($d['achieved_count']) ?></td>
                    <td class="num-align" style="font-weight:600; color:var(--orange);"><?= number_format($d['in_progress_count']) ?></td>
                    <td class="num-align" style="font-weight:600; color:var(--danger);"><?= number_format($d['not_completed_count']) ?></td>
                    <td class="num-align" style="font-weight:800; color:<?= $dCol ?>;">
                      <?= $dAttain !== null && $d['targets_count'] > 0 ? $dAttain . '%' : '&mdash;' ?>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
              <tfoot>
                <tr>
                  <td style="font-weight:800; color:var(--navy);">Institutional Total</td>
                  <td class="num-align" style="font-weight:800;"><?= number_format($summary['total_targets']) ?></td>
                  <td class="num-align" style="font-weight:800; color:var(--success);"><?= number_format($summary['achieved_targets']) ?></td>
                  <td class="num-align" style="font-weight:800; color:var(--orange);"><?= number_format($summary['in_progress_targets']) ?></td>
                  <td class="num-align" style="font-weight:800; color:var(--danger);"><?= number_format($summary['not_completed_targets']) ?></td>
                  <td class="num-align" style="font-weight:800; color:var(--navy);"><?= $summary['overall_attainment_pct'] ?>%</td>
                </tr>
              </tfoot>
            </table>
          </div>
        </div>
      </div>
    </section>

    <!-- =================================================================== -->
    <!-- DYNAMIC METRIC SLIDES (SLIDES 4 TO <?= $totalSlides ?>)             -->
    <!-- Layout: Left = TOP 3 DEPARTMENTS, Right = ALL DEPARTMENT DATA       -->
    <!-- =================================================================== -->
    <?php foreach ($sections30 as $secIdx => $sec): ?>
      <?php
        $secSlideNum     = 3 + $secIdx + 1;
        $unit            = $sec['unit'] ?? 'Records';
        $displayTitle    = $sec['display_title'] ?? $sec['title'];
        $displaySubtitle = $sec['display_subtitle'] ?? $sec['description'];
        $top3            = $sec['top3_departments'] ?? [];
        $allDeptData     = $sec['all_department_data'] ?? [];
        $totals          = $sec['totals'] ?? [];
        $pctClass        = $sec['attainment_pct'] >= 100 ? 'success' : ($sec['attainment_pct'] >= 50 ? 'warning' : 'danger');
        $barColor        = $sec['attainment_pct'] >= 100 ? 'var(--success)' : ($sec['attainment_pct'] >= 50 ? 'var(--orange)' : 'var(--danger)');
      ?>
      <section class="present-slide" data-slide-index="<?= $secSlideNum ?>">
        <div class="slide-header">
          <div class="slide-title-wrap">
            <div style="font-size:11.5px; font-weight:800; color:var(--orange); text-transform:uppercase; letter-spacing:0.06em; margin-bottom:3px;">
              Metric <?= $secIdx + 1 ?> of <?= count($sections30) ?> (Slide <?= $secSlideNum ?> of <?= $totalSlides ?>) &middot; <?= e($sec['group'] ?? 'INSTITUTIONAL TARGETS') ?>
            </div>
            <h2><?= icon('target', 20) ?> <?= e($displayTitle) ?></h2>
            <p><?= e($displaySubtitle) ?></p>
          </div>
          <div class="slide-badge-wrap">
            <span class="badge-pill brand"><?= icon('calendar', 13) ?> Academic Year <?= e($academicYear) ?></span>
            <span class="badge-pill <?= $sec['classification'] === 'Achieved' ? 'success' : ($sec['classification'] === 'Not Completed' ? 'danger' : 'warning') ?>">
              <?= e($sec['classification']) ?>
            </span>
          </div>
        </div>

        <!-- 4 KPI Cards for Metric Section -->
        <div class="kpi-cards-grid" style="grid-template-columns: repeat(4, 1fr); margin-bottom:18px;">
          <div class="kpi-card accent-navy">
            <div class="kpi-top">
              <span class="kpi-label">Target Fixed</span>
              <div class="kpi-icon navy"><?= icon('target', 16) ?></div>
            </div>
            <div class="kpi-val">
              <?= $sec['is_percentage'] ? number_format($sec['target_fixed']) . '%' : ($sec['is_financial'] ? number_format($sec['target_fixed'], 1) : number_format($sec['target_fixed'])) ?>
              <span style="font-size:13px; font-weight:600; color:var(--ink-muted);"><?= $sec['is_percentage'] ? '' : e($unit) ?></span>
            </div>
            <div class="kpi-sub">Configured institutional goal</div>
          </div>

          <div class="kpi-card accent-green">
            <div class="kpi-top">
              <span class="kpi-label">Target Achieved</span>
              <div class="kpi-icon green"><?= icon('check', 16) ?></div>
            </div>
            <div class="kpi-val" style="color:var(--success);">
              <?= $sec['is_percentage'] ? number_format($sec['achieved_value'], 1) . '%' : ($sec['is_financial'] ? number_format($sec['achieved_value'], 1) : number_format($sec['achieved_value'])) ?>
              <span style="font-size:13px; font-weight:600; color:var(--ink-muted);"><?= $sec['is_percentage'] ? '' : e($unit) ?></span>
            </div>
            <div class="kpi-sub">Verified approved achievements</div>
          </div>

          <div class="kpi-card accent-orange">
            <div class="kpi-top">
              <span class="kpi-label">Remaining / In Progress</span>
              <div class="kpi-icon orange"><?= icon('clock', 16) ?></div>
            </div>
            <div class="kpi-val" style="color:var(--orange);">
              <?= $sec['is_percentage'] ? number_format($sec['remaining'], 1) . '%' : ($sec['is_financial'] ? number_format($sec['remaining'], 1) : number_format($sec['remaining'])) ?>
              <span style="font-size:13px; font-weight:600; color:var(--ink-muted);"><?= $sec['is_percentage'] ? '' : e($unit) ?></span>
            </div>
            <div class="kpi-sub">Deficit to target completion</div>
          </div>

          <div class="kpi-card accent-blue">
            <div class="kpi-top">
              <span class="kpi-label">Attainment Rate</span>
              <div class="kpi-icon blue"><?= icon('bar-chart', 16) ?></div>
            </div>
            <div class="kpi-val" style="color:var(--info);"><?= $sec['attainment_pct'] ?>%</div>
            <div class="kpi-sub"><?= $sec['attainment_pct'] >= 100 ? 'Target benchmark met' : 'Active progression' ?></div>
          </div>
        </div>

        <!-- Attainment Progress Track -->
        <div style="background:var(--surface); border:1px solid var(--hairline); border-radius:var(--r-md); padding:14px 18px; margin-bottom:18px;">
          <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:8px;">
            <span style="font-weight:700; font-size:13px; color:var(--navy);">Section Attainment Progress</span>
            <span style="font-weight:800; font-size:13px; color:<?= $barColor ?>;"><?= $sec['attainment_pct'] ?>%</span>
          </div>
          <div class="progress-track" style="height:10px;">
            <div class="progress-fill" style="width:<?= min(100, $sec['attainment_pct']) ?>%; background:<?= $barColor ?>;"></div>
          </div>
        </div>

        <!-- Split Grid: LEFT = TOP 3 DEPARTMENTS, RIGHT = ALL DEPARTMENT DATA -->
        <div class="split-grid-2">
          <!-- LEFT PANEL: TOP 3 DEPARTMENTS -->
          <div class="panel-card">
            <div class="panel-head">
              <span class="panel-title"><?= icon('award', 16) ?> TOP 3 DEPARTMENTS</span>
              <span class="badge-pill brand">Best Performing</span>
            </div>
            <table class="present-table top3-table" style="font-size:12.5px;">
              <thead>
                <tr>
                  <th style="width:55px;">Rank</th>
                  <th>Department</th>
                  <th class="num-align">Target Fixed</th>
                  <th class="num-align">Achieved</th>
                  <th class="num-align">Attainment</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($top3 as $t3): ?>
                  <tr>
                    <td>
                      <span class="rank-pill rank-<?= $t3['rank'] ?>"><?= $t3['rank'] ?></span>
                    </td>
                    <td style="font-weight:700; color:<?= $t3['is_empty'] ? 'var(--ink-faint)' : 'var(--navy)' ?>;">
                      <?= e($t3['department']) ?>
                    </td>
                    <td class="num-align" style="font-weight:600; color:<?= $t3['is_empty'] ? 'var(--ink-faint)' : 'var(--ink)' ?>;">
                      <?= e($t3['target_fixed_text']) ?>
                    </td>
                    <td class="num-align" style="font-weight:700; color:<?= $t3['is_empty'] ? 'var(--ink-faint)' : 'var(--success)' ?>;">
                      <?= e($t3['achieved_text']) ?>
                    </td>
                    <td class="num-align" style="font-weight:700;">
                      <?php if ($t3['is_empty'] || $t3['attainment_pct'] === null): ?>
                        <span style="color:var(--ink-faint);">&mdash;</span>
                      <?php else: ?>
                        <?php $aColor = $t3['attainment_pct'] >= 100 ? 'var(--success)' : ($t3['attainment_pct'] >= 50 ? 'var(--orange)' : 'var(--danger)'); ?>
                        <span style="color:<?= $aColor ?>;"><?= $t3['attainment_pct'] ?>%</span>
                      <?php endif; ?>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>

          <!-- RIGHT PANEL: ALL DEPARTMENT DATA -->
          <div class="panel-card">
            <div class="panel-head">
              <span class="panel-title"><?= icon('building', 16) ?> ALL DEPARTMENT DATA</span>
              <span class="badge-pill neutral"><?= count($allDeptData) ?> Departments</span>
            </div>
            <div class="all-dept-scroll">
              <table class="present-table all-dept-table" style="font-size:12.5px;">
                <thead>
                  <tr>
                    <th>Department</th>
                    <th class="num-align">Target Fixed</th>
                    <th class="num-align">Target Achieved</th>
                    <th class="num-align">Remaining / In Progress</th>
                    <th class="num-align">Attainment</th>
                    <th style="text-align:center;">Status</th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($allDeptData as $d): ?>
                    <?php
                      $hasT = !empty($d['has_target']);
                      $pctVal = $d['attainment_pct'];
                      $pctCol = ($pctVal !== null)
                        ? ($pctVal >= 100 ? 'var(--success)' : ($pctVal >= 50 ? 'var(--orange)' : 'var(--danger)'))
                        : 'var(--ink-faint)';
                      $statusStyle = 'neutral';
                      if ($d['status'] === 'Achieved') $statusStyle = 'success';
                      elseif ($d['status'] === 'Not Completed') $statusStyle = 'danger';
                      elseif ($d['status'] === 'Pending / In Progress') $statusStyle = 'warning';
                    ?>
                    <tr>
                      <td style="font-weight:700; color:var(--navy);"><?= e($d['department']) ?></td>
                      <td class="num-align">
                        <?php if ($hasT): ?>
                          <span style="font-weight:600;">
                            <?= $sec['is_percentage'] ? number_format($d['target_fixed']) . '%' : ($sec['is_financial'] ? number_format($d['target_fixed'], 1) . ' L' : number_format($d['target_fixed'])) ?>
                          </span>
                        <?php else: ?>
                          <span style="color:var(--ink-muted); font-style:italic; font-size:11.5px;">No target configured</span>
                        <?php endif; ?>
                      </td>
                      <td class="num-align" style="font-weight:700; color:var(--success);">
                        <?= $sec['is_percentage'] ? number_format($d['achieved_value'], 1) . '%' : ($sec['is_financial'] ? number_format($d['achieved_value'], 1) . ' L' : number_format($d['achieved_value'])) ?>
                      </td>
                      <td class="num-align" style="font-weight:600; color:<?= $hasT ? 'var(--ink-muted)' : 'var(--ink-faint)' ?>;">
                        <?php if ($hasT && $d['remaining'] !== null): ?>
                          <?= $sec['is_percentage'] ? number_format($d['remaining'], 1) . '%' : ($sec['is_financial'] ? number_format($d['remaining'], 1) . ' L' : number_format($d['remaining'])) ?>
                        <?php else: ?>
                          &mdash;
                        <?php endif; ?>
                      </td>
                      <td class="num-align" style="font-weight:700; color:<?= $pctCol ?>;">
                        <?= $pctVal !== null ? $pctVal . '%' : '&mdash;' ?>
                      </td>
                      <td style="text-align:center;">
                        <span class="badge-pill <?= $statusStyle ?>" style="font-size:11px; padding:2px 8px;">
                          <?= e($d['status']) ?>
                        </span>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
                <tfoot>
                  <tr>
                    <td style="font-weight:800; color:var(--navy);">Institutional Total</td>
                    <td class="num-align" style="font-weight:800;">
                      <?= e($totals['target_fixed_text'] ?? '—') ?>
                    </td>
                    <td class="num-align" style="font-weight:800; color:var(--success);">
                      <?= e($totals['achieved_text'] ?? '—') ?>
                    </td>
                    <td class="num-align" style="font-weight:800; color:var(--orange);">
                      <?= e($totals['remaining_text'] ?? '—') ?>
                    </td>
                    <td class="num-align" style="font-weight:800; color:var(--navy);">
                      <?= isset($totals['attainment_pct']) ? $totals['attainment_pct'] . '%' : '—' ?>
                    </td>
                    <td style="text-align:center;">
                      <span class="badge-pill brand" style="font-size:11px; padding:2px 8px;">
                        <?= $sec['classification'] ?>
                      </span>
                    </td>
                  </tr>
                </tfoot>
              </table>
            </div>
          </div>
        </div>
      </section>
    <?php endforeach; ?>

  <?php endif; ?>
  </main>

  <!-- Bottom Navigation Bar -->
  <footer class="present-footer">
    <div class="footer-hints">
      <div class="footer-hint-item">
        <span class="footer-hint-key">&larr;</span>
        <span>Prev</span>
      </div>
      <div class="footer-hint-item">
        <span class="footer-hint-key">&rarr;</span>
        <span class="footer-hint-key">Space</span>
        <span>Next</span>
      </div>
      <div class="footer-hint-item">
        <span class="footer-hint-key">Esc</span>
        <span>Close</span>
      </div>
    </div>

    <!-- Quick Dots Strip for 38 slides -->
    <div class="footer-progress-dots" id="footerDotsStrip">
      <?php for ($d = 1; $d <= $totalSlides; $d++): ?>
        <div class="dot-step <?= $d === 1 ? 'active' : '' ?>" data-target-slide="<?= $d ?>" title="Jump to Slide <?= $d ?>"></div>
      <?php endfor; ?>
    </div>

    <div style="font-size:12px; color:#94A3B8; display:flex; align-items:center; gap:8px;">
      <?php if ($isDepartmentMode): ?>
        <span class="badge-pill brand" style="font-size:11px; padding:2px 8px;"><?= e($department) ?></span>
      <?php endif; ?>
      <span><?= e($user['role'] ?? 'User') ?>: <?= e($user['name'] ?? 'User') ?></span>
    </div>
  </footer>

  <script>
    (function() {
      var totalSlides = <?= (int) $totalSlides ?>;
      var currentSlide = 1;
      var autoTimer = null;
      var isAuto = false;
      var isEmbedded = <?= $isEmbedded ? 'true' : 'false' ?>;
      var exitUrl = <?= json_encode($exitUrl) ?>;

      var slideCounterText = document.getElementById('slideCounterText');
      var btnPrev = document.getElementById('btnPrevSlide');
      var btnNext = document.getElementById('btnNextSlide');
      var btnAuto = document.getElementById('btnAutoAdvance');
      var autoBtnText = document.getElementById('autoBtnText');
      var btnFullscreen = document.getElementById('btnFullscreen');
      var btnClose = document.getElementById('btnClosePresentation');
      var dots = document.querySelectorAll('.dot-step');
      var slides = document.querySelectorAll('.present-slide');

      function showSlide(index) {
        if (index < 1) index = 1;
        if (index > totalSlides) index = totalSlides;
        currentSlide = index;

        slides.forEach(function(s) {
          var sIdx = parseInt(s.getAttribute('data-slide-index'), 10);
          if (sIdx === currentSlide) {
            s.classList.add('active');
          } else {
            s.classList.remove('active');
          }
        });

        dots.forEach(function(d) {
          var dIdx = parseInt(d.getAttribute('data-target-slide'), 10);
          if (dIdx === currentSlide) {
            d.classList.add('active');
          } else {
            d.classList.remove('active');
          }
        });

        if (slideCounterText) {
          slideCounterText.textContent = 'Slide ' + currentSlide + ' of ' + totalSlides;
        }

        if (btnPrev) {
          btnPrev.disabled = (currentSlide === 1);
          btnPrev.style.opacity = (currentSlide === 1) ? '0.4' : '1';
        }
        if (btnNext) {
          btnNext.disabled = (currentSlide === totalSlides);
          btnNext.style.opacity = (currentSlide === totalSlides) ? '0.4' : '1';
        }
      }

      function nextSlide() {
        if (currentSlide < totalSlides) {
          showSlide(currentSlide + 1);
        } else if (isAuto) {
          showSlide(1); // loop in auto mode
        }
      }

      function prevSlide() {
        if (currentSlide > 1) {
          showSlide(currentSlide - 1);
        }
      }

      function toggleAuto() {
        if (isAuto) {
          stopAuto();
        } else {
          startAuto();
        }
      }

      function startAuto() {
        isAuto = true;
        if (btnAuto) btnAuto.classList.add('active');
        if (autoBtnText) autoBtnText.textContent = 'Pause';
        if (autoTimer) clearInterval(autoTimer);
        autoTimer = setInterval(nextSlide, 5000);
      }

      function stopAuto() {
        isAuto = false;
        if (btnAuto) btnAuto.classList.remove('active');
        if (autoBtnText) autoBtnText.textContent = 'Auto';
        if (autoTimer) {
          clearInterval(autoTimer);
          autoTimer = null;
        }
      }

      function closePresentation() {
        stopAuto();
        if (isEmbedded || (window.parent && window.parent !== window)) {
          window.parent.postMessage({ atts: 'targets-present-close' }, '*');
        } else {
          window.location.href = exitUrl;
        }
      }

      function toggleFullscreen() {
        if (!document.fullscreenElement) {
          document.documentElement.requestFullscreen().catch(function() {});
        } else {
          if (document.exitFullscreen) {
            document.exitFullscreen().catch(function() {});
          }
        }
      }

      // Button Event Listeners
      if (btnPrev) btnPrev.addEventListener('click', function() { stopAuto(); prevSlide(); });
      if (btnNext) btnNext.addEventListener('click', function() { stopAuto(); nextSlide(); });
      if (btnAuto) btnAuto.addEventListener('click', toggleAuto);
      if (btnFullscreen) btnFullscreen.addEventListener('click', toggleFullscreen);
      if (btnClose) btnClose.addEventListener('click', closePresentation);

      // Dot Clicks
      dots.forEach(function(dot) {
        dot.addEventListener('click', function() {
          stopAuto();
          var tIdx = parseInt(this.getAttribute('data-target-slide'), 10);
          showSlide(tIdx);
        });
      });

      // Keyboard Controls
      window.addEventListener('keydown', function(e) {
        var tag = (document.activeElement || {}).tagName || '';
        if (tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT') return;

        if (e.key === 'ArrowRight' || e.key === ' ' || e.key === 'PageDown') {
          e.preventDefault();
          stopAuto();
          nextSlide();
        } else if (e.key === 'ArrowLeft' || e.key === 'PageUp') {
          e.preventDefault();
          stopAuto();
          prevSlide();
        } else if (e.key === 'Escape') {
          e.preventDefault();
          closePresentation();
        }
      });

      // Touch Swipe Support
      var touchStartX = 0;
      var touchEndX = 0;
      document.addEventListener('touchstart', function(e) {
        touchStartX = e.changedTouches[0].screenX;
      }, false);
      document.addEventListener('touchend', function(e) {
        touchEndX = e.changedTouches[0].screenX;
        var diff = touchEndX - touchStartX;
        if (Math.abs(diff) > 50) {
          stopAuto();
          if (diff < 0) nextSlide();
          else prevSlide();
        }
      }, false);

      // Initialize slide 1
      showSlide(1);
    })();
  </script>
</body>
</html>
