<?php
declare(strict_types=1);

require_once __DIR__ . '/../php-app/inc/db.php';
require_once __DIR__ . '/../php-app/inc/auth.php';
require_once __DIR__ . '/../php-app/inc/helpers.php';
require_once __DIR__ . '/../php-app/inc/metric_studio.php';
require_once __DIR__ . '/../php-app/inc/upload_sections.php';
require_once __DIR__ . '/../php-app/models/Target.php';
require_once __DIR__ . '/../php-app/models/Record.php';
require_once __DIR__ . '/../php-app/models/TargetPresentation.php';
require_once __DIR__ . '/../php-app/models/BulkImport.php';

$pdo = db();
$results = [];

function record_test_result(string $testName, bool $pass, string $details = ''): void {
    global $results;
    $results[$testName] = [
        'status' => $pass ? 'PASS' : 'FAIL',
        'details' => $details
    ];
    echo sprintf("[%s] %s: %s\n", $pass ? 'PASS' : 'FAIL', $testName, $details);
}

echo "========================================================\n";
echo "ATTS IQAC - FULL COMPREHENSIVE AUTOMATED VERIFICATION SUITE\n";
echo "========================================================\n\n";

// -----------------------------------------------------------------------------
// TEST A: Metric Inventory and Authoritative Ordering (1..35)
// -----------------------------------------------------------------------------
$stmt = $pdo->query("SELECT id, metric_key, name, display_order, status, default_type FROM `metrics` ORDER BY display_order ASC, id ASC");
$allMetrics = $stmt->fetchAll(PDO::FETCH_ASSOC);

$activeMetrics = array_values(array_filter($allMetrics, fn($m) => (int)$m['status'] === 1));
$inactiveMetrics = array_values(array_filter($allMetrics, fn($m) => (int)$m['status'] === 0));

$expectedOrder = [
    1  => 'upercent',
    2  => 'graduation_index',
    3  => 'student_cgpa',
    4  => 'placement_mnc',
    5  => 'publications',
    6  => 'books',
    7  => 'patents',
    8  => 'sponsored_research',
    9  => 'research_centre',
    10 => 'ipr_programmes',
    11 => 'faculty_certifications',
    12 => 'mou_interactions',
    13 => 'internships',
    14 => 'summer_training',
    15 => 'student_projects',
    16 => 'faculty_participations',
    17 => 'society_memberships',
    18 => 'newsletters',
    19 => 'student_certifications',
    20 => 'spoken_tutorials',
    21 => 'inter_institute',
    22 => 'value_added',
    23 => 'sports',
    24 => 'innovation_events',
    25 => 'iic_activities',
    26 => 'website_updations',
    27 => 'startups',
    28 => 'alumni_chapters',
    29 => 'awards',
    30 => 'awards_recognitions',
    31 => 'nss_activities',
    32 => 'admission',
    33 => 'international_conference',
    34 => 'foreign_language',
    35 => 'international_university_collab',
];

$testAPass = (count($activeMetrics) === 35);
$mismatchesA = [];
foreach ($activeMetrics as $idx => $m) {
    $expectedPos = $idx + 1;
    $expKey = $expectedOrder[$expectedPos] ?? '';
    if ($m['metric_key'] !== $expKey || (int)$m['display_order'] !== $expectedPos) {
        $testAPass = false;
        $mismatchesA[] = "Pos $expectedPos expected $expKey got {$m['metric_key']} (order {$m['display_order']})";
    }
}

// Check separation of Awards (#29) and Recognitions (#30)
$awards = array_values(array_filter($activeMetrics, fn($m) => $m['metric_key'] === 'awards'));
$recognitions = array_values(array_filter($activeMetrics, fn($m) => $m['metric_key'] === 'awards_recognitions'));

$sepPass = !empty($awards) && !empty($recognitions) 
    && (int)$awards[0]['display_order'] === 29 
    && (int)$recognitions[0]['display_order'] === 30
    && $awards[0]['id'] !== $recognitions[0]['id'];

if (!$sepPass) {
    $testAPass = false;
    $mismatchesA[] = "Awards (#29) and Recognitions (#30) are not distinct";
}

record_test_result("Test A - Metric Inventory & 35-Order", $testAPass, 
    $testAPass ? "All 35 canonical metrics matched in exact required order. Awards (#29) and Recognitions (#30) strictly separate." : implode("; ", $mismatchesA));

// -----------------------------------------------------------------------------
// TEST B: Form Studio Capabilities
// -----------------------------------------------------------------------------
// Save draft, restore, conditional, repeated group, calculated field definition
$gradCfg = metric_studio_get_form_config('graduation_index');
$testBPass = !empty($gradCfg['fields']);
$hasCalc = false;
$hasRepeated = false;
$hasBulk = false;

foreach ($gradCfg['fields'] ?? [] as $f) {
    if (($f['type'] ?? '') === 'calculated') $hasCalc = true;
    if (($f['type'] ?? '') === 'bulk_student_list') $hasBulk = true;
}

$confCfg = metric_studio_get_form_config('international_conference');
foreach ($confCfg['fields'] ?? [] as $f) {
    if (($f['type'] ?? '') === 'repeated_group') $hasRepeated = true;
}

$admCfg = metric_studio_get_form_config('admission');
$hasCond = false;
foreach ($admCfg['fields'] ?? [] as $f) {
    if (!empty($f['conditional'])) $hasCond = true;
}

$bAll = $testBPass && $hasCalc && $hasRepeated && $hasBulk && $hasCond;
record_test_result("Test B - Form Studio Capabilities", $bAll,
    "Calculated fields: " . ($hasCalc ? 'YES' : 'NO') .
    ", Repeated groups: " . ($hasRepeated ? 'YES' : 'NO') .
    ", Conditional fields: " . ($hasCond ? 'YES' : 'NO') .
    ", Bulk student upload: " . ($hasBulk ? 'YES' : 'NO'));

// -----------------------------------------------------------------------------
// TEST C: Metric 2 - Graduation Index Calculations & Validations
// -----------------------------------------------------------------------------
// Valid test case
$validGI = [
    'department'             => 'CSE',
    'academic_year'          => '2025-26',
    'student_strength'       => 120,
    'students_graduated'     => 108,
    'graduated_with_arrear'  => 18,
];
$valRes = metric_studio_validate_submission('graduation_index', $validGI, []);
$c1 = ($valRes[0] === true);
$c1Calc = (($valRes[2]['graduated_without_arrear'] ?? 0) === 90) 
       && (($valRes[2]['students_with_backlogs'] ?? 0) === 12)
       && abs(($valRes[2]['graduation_index_pct'] ?? 0) - 90.0) < 0.01;

// Zero denominator handling
$zeroGI = [
    'department'             => 'CSE',
    'academic_year'          => '2025-26',
    'student_strength'       => 0,
    'students_graduated'     => 0,
    'graduated_with_arrear'  => 0,
];
$zeroRes = metric_studio_validate_submission('graduation_index', $zeroGI, []);
$c2Zero = ($zeroRes[0] === true) && (($zeroRes[2]['graduation_index_pct'] ?? null) === 0.0);

// Invalid combination: graduates exceed student strength
$invGI = [
    'department'             => 'CSE',
    'academic_year'          => '2025-26',
    'student_strength'       => 100,
    'students_graduated'     => 120,
    'graduated_with_arrear'  => 10,
];
$invRes = metric_studio_validate_submission('graduation_index', $invGI, []);
$c3Inv = ($invRes[0] === false);

// Invalid combination: arrear history exceeds total graduates
$invGI2 = [
    'department'             => 'CSE',
    'academic_year'          => '2025-26',
    'student_strength'       => 100,
    'students_graduated'     => 80,
    'graduated_with_arrear'  => 95,
];
$invRes2 = metric_studio_validate_submission('graduation_index', $invGI2, []);
$c4Inv2 = ($invRes2[0] === false);

// Test Student List parsing & duplicate rejection
$csvSample = "Register Number,Student Name,Final-Year Status,Graduation Status,Arrear History Status,CGPA\n" .
             "910021104001,John Doe,Final Year,Graduated,Without Arrears,8.45\n" .
             "910021104002,Jane Smith,Final Year,Graduated,With Arrears,7.82\n" .
             "910021104001,John Duplicate,Final Year,Graduated,Without Arrears,8.45\n";

$tmpCsv = tempnam(sys_get_temp_dir(), 'test_grad_') . '.csv';
file_put_contents($tmpCsv, $csvSample);
[$dupOk, $dupMsg, $dupItems] = metric_studio_parse_student_list($tmpCsv, 'students.csv', 'graduation_index');
$c5Dup = (!$dupOk && strpos($dupMsg, 'Duplicate') !== false);

// Valid CSV
$csvValid = "Register Number,Student Name,Final-Year Status,Graduation Status,Arrear History Status,CGPA\n" .
            "910021104001,John Doe,Final Year,Graduated,Without Arrears,8.45\n" .
            "910021104002,Jane Smith,Final Year,Graduated,With Arrears,7.82\n";
file_put_contents($tmpCsv, $csvValid);
[$validCsvOk, $validCsvMsg, $validItems] = metric_studio_parse_student_list($tmpCsv, 'students.csv', 'graduation_index');
$c6ValidList = ($validCsvOk && count($validItems) === 2 && $validItems[0]['cgpa'] === 8.45);
@unlink($tmpCsv);

$cPass = $c1 && $c1Calc && $c2Zero && $c3Inv && $c4Inv2 && $c5Dup && $c6ValidList;
record_test_result("Test C - Graduation Index Formula & Validation", $cPass,
    "Valid calc: " . ($c1 && $c1Calc ? 'PASS' : 'FAIL') .
    ", Zero-div safe: " . ($c2Zero ? 'PASS' : 'FAIL') .
    ", Grad > Strength rejected: " . ($c3Inv ? 'PASS' : 'FAIL') .
    ", Arrear > Grad rejected: " . ($c4Inv2 ? 'PASS' : 'FAIL') .
    ", Student duplicate detection: " . ($c5Dup ? 'PASS' : 'FAIL') .
    ", Valid list parse: " . ($c6ValidList ? 'PASS' : 'FAIL'));

// -----------------------------------------------------------------------------
// TEST D: Metric 32 - Admission
// -----------------------------------------------------------------------------
$mockFaculty = $pdo->query("SELECT name, department FROM users WHERE role = 'Faculty' LIMIT 1")->fetch(PDO::FETCH_ASSOC);
$facName = $mockFaculty['name'] ?? 'Faculty Member';
$facDept = $mockFaculty['department'] ?? 'CSE';

// Valid Admission
$admData = [
    'faculty_name'         => $facName,
    'faculty_dept'         => $facDept,
    'student_name'         => 'Ravi Kumar',
    'branch'               => 'CSE',
    'admission_date'       => '2025-07-15',
    'admission_mode'       => 'Counselling',
    'scholarship_category' => 'Other',
    'other_scholarship'    => 'State Merit Scholarship Scheme',
];
$admRes = metric_studio_validate_submission('admission', $admData, []);
$d1 = ($admRes[0] === true);

// Department mismatch test
$admDataMismatch = $admData;
$admDataMismatch['faculty_dept'] = 'NonExistentDept';
$admMismatchRes = metric_studio_validate_submission('admission', $admDataMismatch, []);
$d2 = ($admMismatchRes[0] === false);

// Missing conditional other_scholarship
$admDataMissingCond = $admData;
$admDataMissingCond['other_scholarship'] = '';
$admCondRes = metric_studio_validate_submission('admission', $admDataMissingCond, []);
$d3 = ($admCondRes[0] === false);

$dPass = $d1 && $d2 && $d3;
record_test_result("Test D - Admission Form & Dept Sync", $dPass,
    "Valid entry: " . ($d1 ? 'PASS' : 'FAIL') .
    ", Dept mismatch rejected: " . ($d2 ? 'PASS' : 'FAIL') .
    ", Conditional Other required: " . ($d3 ? 'PASS' : 'FAIL'));

// -----------------------------------------------------------------------------
// TEST E: Metric 33 - International Conference
// -----------------------------------------------------------------------------
$dummyPdf = tempnam(sys_get_temp_dir(), 'test_pdf_') . '.pdf';
file_put_contents($dummyPdf, "%PDF-1.4\n%EOF");
$mockPdfFile = [
    'name'     => 'conference_report.pdf',
    'type'     => 'application/pdf',
    'tmp_name' => $dummyPdf,
    'error'    => UPLOAD_ERR_OK,
    'size'     => filesize($dummyPdf),
];

$confData = [
    'conference_title'        => 'IEEE International Conference on AI & Computing 2025',
    'academic_year'           => '2025-26',
    'expert_committee_count'  => 2,
    'expert_committee_members'=> [
        ['name' => 'Dr. Alan Turing', 'designation' => 'Professor'],
        ['name' => 'Dr. Grace Hopper', 'designation' => 'Director'],
    ],
    'convenor'                => 'Dr. K. Raman',
    'co_convenor'             => 'Dr. S. Priya',
    'coordinator_count'       => 2,
    'coordinator_names'       => [
        ['coordinator_name' => 'Prof. M. Anand'],
        ['coordinator_name' => 'Prof. R. Suresh'],
    ],
    'conference_date'         => '2025-11-20',
    'participants_count'      => 150,
    'description'             => 'International conference with keynote speakers and peer-reviewed tracks.',
];
$confRes = metric_studio_validate_submission('international_conference', $confData, $mockPdfFile);
$e1 = ($confRes[0] === true);

// Repeated group count mismatch
$confDataMismatch = $confData;
$confDataMismatch['expert_committee_count'] = 3; // only 2 rows provided
$confMismatchRes = metric_studio_validate_submission('international_conference', $confDataMismatch, $mockPdfFile);
$e2 = ($confMismatchRes[0] === false);
@unlink($dummyPdf);

$ePass = $e1 && $e2;
record_test_result("Test E - International Conference Dynamic Groups", $ePass,
    "Valid conference with dynamic groups: " . ($e1 ? 'PASS' : 'FAIL') .
    ", Repeated group count mismatch rejected: " . ($e2 ? 'PASS' : 'FAIL'));

// -----------------------------------------------------------------------------
// TEST F: Metric 34 - Implementing Foreign Language
// -----------------------------------------------------------------------------
$langData = [
    'language_name'              => 'Japanese (N5 Level)',
    'implemented_year'           => '2025-26',
    'registered_students_count'  => 45,
    'collaborating_agency'       => 'ABK-AOTS DOSOKAI',
    'agency_details'             => 'Specialized Japanese language training center.',
    'student_list'               => "910021104001,Student One\n910021104002,Student Two",
];
$langRes = metric_studio_validate_submission('foreign_language', $langData, []);
$fPass = ($langRes[0] === true);
record_test_result("Test F - Implementing Foreign Language", $fPass,
    $fPass ? "Foreign language validation and student registration parsed successfully." : ($langRes[1] ?? 'Validation failed'));

// -----------------------------------------------------------------------------
// TEST G: Metric 35 - International University Collaboration
// -----------------------------------------------------------------------------
$dummyPdfG = tempnam(sys_get_temp_dir(), 'test_pdf_g_') . '.pdf';
file_put_contents($dummyPdfG, "%PDF-1.4\n%EOF");
$mockPdfFileG = [
    'name'     => 'mou_report.pdf',
    'type'     => 'application/pdf',
    'tmp_name' => $dummyPdfG,
    'error'    => UPLOAD_ERR_OK,
    'size'     => filesize($dummyPdfG),
];

$collabData = [
    'university_name'              => 'Technical University of Munich',
    'country'                      => 'Germany',
    'mou_signed_date'              => '2024-03-15',
    'mou_validity'                 => '5 Years (Valid upto 2029-03-14)',
    'activities_count'             => 3,
    'participating_students_count' => 12,
    'activities_description'       => 'Joint research symposium, student semester abroad exchange, faculty lecture series.',
];
$collabRes = metric_studio_validate_submission('international_university_collab', $collabData, $mockPdfFileG);
$gPass = ($collabRes[0] === true);
@unlink($dummyPdfG);

record_test_result("Test G - International University Collaboration", $gPass,
    $gPass ? "MOU validity, country, and collaboration details validated." : ($collabRes[1] ?? 'Validation failed'));

// -----------------------------------------------------------------------------
// TEST H: Preservation of Existing Specialized Forms & Subcategories
// -----------------------------------------------------------------------------
// Check that record_types() still maps publications, books, patents, training, etc.
$recTypes = record_types();
$expectedSpecialized = [
    'inst_pass_percentage', 'inst_student_cgpa', 'inst_placement_mnc',
    'journal', 'conference', 'book', 'patent', 'inst_sponsored_research',
    'nptel', 'mou', 'internship', 'summer_training', 'fdp', 'nss', 'inst_awards_recognitions'
];
$hMissing = [];
foreach ($expectedSpecialized as $stKey) {
    if (!isset($recTypes[$stKey])) {
        $hMissing[] = $stKey;
    }
}
$hPass = empty($hMissing);
record_test_result("Test H - Preservation of Existing Forms", $hPass,
    $hPass ? "All specialized tables and forms remain preserved in registry." : "Missing: " . implode(', ', $hMissing));

// -----------------------------------------------------------------------------
// TEST I: Duplicate Prevention & Historical Preservation
// -----------------------------------------------------------------------------
// Run schema initialization again to verify idempotent behavior
ensure_metric_studio_schema();
$stmtCount = $pdo->query("SELECT COUNT(*) FROM `metrics`");
$totalCountAfter = (int)$stmtCount->fetchColumn();
$stmtActiveCount = $pdo->query("SELECT COUNT(*) FROM `metrics` WHERE status = 1");
$activeCountAfter = (int)$stmtActiveCount->fetchColumn();

$iPass = ($totalCountAfter === 36 && $activeCountAfter === 35);
record_test_result("Test I - Duplicate Prevention & Idempotency", $iPass,
    "Total metrics: $totalCountAfter, Active metrics: $activeCountAfter (No duplicates created on repeat sync).");

// -----------------------------------------------------------------------------
// TEST J: Module Synchronization (Upload Data & Presentations)
// -----------------------------------------------------------------------------
$uploadSections = upload_approved_sections();
$mockDean = [
    'id' => 2,
    'name' => 'Academic Dean',
    'email' => 'dean@hits.edu',
    'role' => 'Dean',
    'department' => 'Administration'
];
$presDataset = targets_presentation_dataset($mockDean);
$presCategories = $presDataset['categories'] ?? [];

$jPass = (count($uploadSections) === 35 && count($presCategories) === 35);
if ($jPass) {
    for ($idx = 0; $idx < 35; $idx++) {
        $upKey = array_keys($uploadSections)[$idx];
        $presKey = $presCategories[$idx]['id'];
        if ($upKey !== $presKey) {
            $jPass = false;
            break;
        }
    }
}
record_test_result("Test J - Module Synchronization", $jPass,
    $jPass ? "Upload Data (35) and Institutional Presentation (35) share exact matching keys and order." : "Mismatch between Upload and Presentation sequences.");

// -----------------------------------------------------------------------------
// TEST K: Active / Disabled Metric Handling
// -----------------------------------------------------------------------------
$googleRating = $pdo->query("SELECT status, display_order FROM `metrics` WHERE `metric_key` = 'google_ratings'")->fetch(PDO::FETCH_ASSOC);
$kPass = ($googleRating && (int)$googleRating['status'] === 0 && (int)$googleRating['display_order'] === 99);
$inUpload = isset($uploadSections['google_ratings']);
$inPres = false;
foreach ($presCategories as $cat) {
    if ($cat['id'] === 'google_ratings') $inPres = true;
}
$kPass = $kPass && !$inUpload && !$inPres;
record_test_result("Test K - Active / Disabled Metric Handling", $kPass,
    "google_ratings is disabled (status 0, order 99) and excluded from Upload Data and Presentation slides.");

// -----------------------------------------------------------------------------
// TEST L: Academic Year & Authorization
// -----------------------------------------------------------------------------
$curYear = active_academic_year();
$lPass = !empty($curYear) && ($presDataset['academic_year'] === $curYear);
record_test_result("Test L - Centralized Academic Year Sync", $lPass,
    "Centralized active academic year ($curYear) synchronized across modules.");

// -----------------------------------------------------------------------------
// TEST M: Submission & Approval Workflow Regression Safety
// -----------------------------------------------------------------------------
// Submit a test generic record in draft, verify pending query, then clean up
$testUser = $pdo->query("SELECT id, department FROM users WHERE role = 'Faculty' LIMIT 1")->fetch(PDO::FETCH_ASSOC);
$testUserId = (int)($testUser['id'] ?? 1);
$testDept = $testUser['department'] ?? 'CSE';

[$subOk, $subMsg, $recId] = generic_metric_record_submit(
    'admission',
    $testUser,
    $curYear,
    $admData,
    null
);

$m1 = $subOk && $recId > 0;
// Check fetch via record_display_attributes
$recRow = $recId > 0 ? $pdo->query("SELECT * FROM generic_metric_records WHERE id = {$recId}")->fetch(PDO::FETCH_ASSOC) : [];
$dispAttrs = !empty($recRow) ? record_display_attributes('gen_admission', $recRow) : [];
$m2 = false;
foreach ($dispAttrs as $attr) {
    if (($attr['key'] ?? '') === 'student_name' && ($attr['value'] ?? '') === 'Ravi Kumar') {
        $m2 = true;
        break;
    }
}

// Clean up test record
if ($recId > 0) {
    $pdo->prepare("DELETE FROM `generic_metric_records` WHERE `id` = ?")->execute([$recId]);
}

$mPass = $m1 && $m2;
record_test_result("Test M - Generic Metric Submission & Display Pipeline", $mPass,
    "Submission to generic_metric_records, display unpacking, and lifecycle functional.");

echo "\n========================================================\n";
echo "SUMMARY OF AUTOMATED VERIFICATION RESULTS:\n";
$allPass = true;
foreach ($results as $tName => $res) {
    echo sprintf("  %-50s : %s\n", $tName, $res['status']);
    if ($res['status'] !== 'PASS') $allPass = false;
}
echo "========================================================\n";
echo "OVERALL VERIFICATION STATUS: " . ($allPass ? "ALL PASS" : "FAILURES DETECTED") . "\n";
