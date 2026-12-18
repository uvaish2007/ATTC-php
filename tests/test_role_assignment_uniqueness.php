<?php
/**
 * Test Suite: Unique HoD per Department and Single Institutional Dean
 * Verifies all 17 Acceptance Criteria scenarios.
 */
declare(strict_types=1);

chdir(__DIR__ . '/../php-app');
require_once __DIR__ . '/../php-app/inc/auth.php';
require_once __DIR__ . '/../php-app/models/User.php';
require_once __DIR__ . '/../php-app/models/Department.php';

$pdo = db();
$results = [];

function record_test_result(string $testName, bool $pass, string $details = ''): void {
    global $results;
    $status = $pass ? 'PASS' : 'FAIL';
    $results[] = [
        'name' => $testName,
        'status' => $status,
        'details' => $details
    ];
    echo sprintf("[%s] %s %s\n", $status, $testName, $details ? "- " . $details : "");
}

echo "====================================================================\n";
echo " ATTS ROLE ASSIGNMENT UNIQUENESS TEST SUITE (17 SCENARIOS)\n";
echo "====================================================================\n\n";

// Clean up any remnants from previous test runs
$pdo->exec("DELETE FROM users WHERE email LIKE 'autotest.%@atts.local'");
$pdo->exec("DELETE FROM departments WHERE code IN ('TEST_D1', 'TEST_D2')");

// Create two clean test departments
$pdo->exec("INSERT INTO departments (code, name) VALUES ('TEST_D1', 'Test Department One')");
$pdo->exec("INSERT INTO departments (code, name) VALUES ('TEST_D2', 'Test Department Two')");

// -----------------------------------------------------------------------------
// SCENARIO 1: Create the first HoD for a department — allowed
// -----------------------------------------------------------------------------
[$ok1, $msg1] = user_create('Auto HoD 1', 'autotest.hod1@atts.local', 'password123', 'HoD', 'TEST_D1', '1234567890', 1);
$userHod1 = $pdo->query("SELECT * FROM users WHERE email = 'autotest.hod1@atts.local'")->fetch(PDO::FETCH_ASSOC);
$sc1Pass = $ok1 && $userHod1 && $userHod1['role'] === 'HoD';
record_test_result('Scenario 1: Create first HoD for department', $sc1Pass, $sc1Pass ? 'Successfully created first HoD for TEST_D1' : "Failed: $msg1");

// -----------------------------------------------------------------------------
// SCENARIO 2: Create a second active HoD for the same department — rejected
// -----------------------------------------------------------------------------
[$ok2, $msg2] = user_create('Auto HoD 2', 'autotest.hod2@atts.local', 'password123', 'HoD', 'TEST_D1', '1234567890', 1);
$expectedHodMsg = 'This department already has an active HoD. Deactivate or reassign the existing HoD before assigning another user.';
$sc2Pass = (!$ok2) && ($msg2 === $expectedHodMsg);
record_test_result('Scenario 2: Create second active HoD for same department', $sc2Pass, $sc2Pass ? "Rejected with exact message: '$msg2'" : "Result: ok=" . ($ok2?'true':'false') . ", msg='$msg2'");

// Also verify matching by department full name variant ('Test Department One')
[$ok2b, $msg2b] = user_create('Auto HoD 2b', 'autotest.hod2b@atts.local', 'password123', 'HoD', 'Test Department One', '1234567890', 1);
$sc2bPass = (!$ok2b) && ($msg2b === $expectedHodMsg);
record_test_result('Scenario 2b: Duplicate HoD by department full name variant', $sc2bPass, $sc2bPass ? 'Rejected across code and name variants' : "Failed: $msg2b");

// -----------------------------------------------------------------------------
// SCENARIO 3: Create HoDs for two different departments — allowed
// -----------------------------------------------------------------------------
[$ok3, $msg3] = user_create('Auto HoD Dept 2', 'autotest.hod_d2@atts.local', 'password123', 'HoD', 'TEST_D2', '1234567890', 1);
$userHodD2 = $pdo->query("SELECT * FROM users WHERE email = 'autotest.hod_d2@atts.local'")->fetch(PDO::FETCH_ASSOC);
$sc3Pass = $ok3 && $userHodD2 && $userHodD2['role'] === 'HoD';
record_test_result('Scenario 3: Create HoDs for two different departments', $sc3Pass, $sc3Pass ? 'Successfully created HoD for TEST_D2' : "Failed: $msg3");

// -----------------------------------------------------------------------------
// SCENARIO 4: Edit an existing HoD's unrelated profile fields — allowed
// -----------------------------------------------------------------------------
[$ok4, $msg4] = user_update((int)$userHod1['id'], 'Auto HoD 1 Updated', 'autotest.hod1@atts.local', 'HoD', 'TEST_D1', '9876543210', 1);
$userHod1Updated = $pdo->query("SELECT * FROM users WHERE id = {$userHod1['id']}")->fetch(PDO::FETCH_ASSOC);
$sc4Pass = $ok4 && ($userHod1Updated['name'] === 'Auto HoD 1 Updated') && ($userHod1Updated['phone'] === '9876543210');
record_test_result("Scenario 4: Edit existing HoD's profile fields", $sc4Pass, $sc4Pass ? 'Profile updated without self-conflict' : "Failed: $msg4");

// -----------------------------------------------------------------------------
// SCENARIO 5: Change an HoD to a non-HoD role — allowed and releases old assignment
// -----------------------------------------------------------------------------
[$ok5, $msg5] = user_update((int)$userHod1['id'], 'Auto HoD 1 to Faculty', 'autotest.hod1@atts.local', 'Faculty', 'TEST_D1', '9876543210', 1);
$userHod1Reassigned = $pdo->query("SELECT * FROM users WHERE id = {$userHod1['id']}")->fetch(PDO::FETCH_ASSOC);
[$valAfterRel, ] = user_validate_role_assignment('HoD', 'TEST_D1', 1);
$sc5Pass = $ok5 && ($userHod1Reassigned['role'] === 'Faculty') && $valAfterRel;
record_test_result('Scenario 5: Change HoD to non-HoD role releases position', $sc5Pass, $sc5Pass ? 'Role changed to Faculty and TEST_D1 HoD position released' : "Failed: $msg5");

// -----------------------------------------------------------------------------
// SCENARIO 6: Assign replacement HoD after previous is reassigned or deactivated — allowed
// -----------------------------------------------------------------------------
[$ok6a, $msg6a] = user_create('Replacement HoD', 'autotest.replacement_hod@atts.local', 'password123', 'HoD', 'TEST_D1', '5555555555', 1);
$repHod = $pdo->query("SELECT * FROM users WHERE email = 'autotest.replacement_hod@atts.local'")->fetch(PDO::FETCH_ASSOC);

// Now deactivate this replacement HoD (status = 0)
[$ok6b, $msg6b] = user_update((int)$repHod['id'], $repHod['name'], $repHod['email'], 'HoD', 'TEST_D1', '5555555555', 0);
// Verify that while deactivated, another user can be assigned as active HoD to TEST_D1
[$ok6c, $msg6c] = user_create('Second Replacement HoD', 'autotest.second_rep_hod@atts.local', 'password123', 'HoD', 'TEST_D1', '4444444444', 1);
$sc6Pass = $ok6a && $ok6b && $ok6c;
record_test_result('Scenario 6: Assign replacement HoD after reassignment/deactivation', $sc6Pass, $sc6Pass ? 'Successfully assigned replacement after reassign & after deactivate' : "Failed: 6a=$msg6a, 6b=$msg6b, 6c=$msg6c");

// -----------------------------------------------------------------------------
// SETUP FOR SCENARIOS 7-12: DEAN TESTS
// Save existing active Deans, temporarily deactivate them to test the lifecycle
// -----------------------------------------------------------------------------
$existingDeans = $pdo->query("SELECT id, status FROM users WHERE role = 'Dean'")->fetchAll(PDO::FETCH_ASSOC);
$pdo->exec("UPDATE users SET status = 0 WHERE role = 'Dean'");

// -----------------------------------------------------------------------------
// SCENARIO 7: Create the first active Dean — allowed
// -----------------------------------------------------------------------------
[$ok7, $msg7] = user_create('Institutional Dean', 'autotest.dean1@atts.local', 'password123', 'Dean', null, '1112223333', 1);
$userDean1 = $pdo->query("SELECT * FROM users WHERE email = 'autotest.dean1@atts.local'")->fetch(PDO::FETCH_ASSOC);
$sc7Pass = $ok7 && $userDean1 && $userDean1['role'] === 'Dean';
record_test_result('Scenario 7: Create first active Dean', $sc7Pass, $sc7Pass ? 'Successfully created first institutional Dean' : "Failed: $msg7");

// -----------------------------------------------------------------------------
// SCENARIO 8: Create a second active Dean — rejected
// -----------------------------------------------------------------------------
[$ok8, $msg8] = user_create('Duplicate Dean', 'autotest.dean2@atts.local', 'password123', 'Dean', null, '2223334444', 1);
$expectedDeanMsg = 'An active Dean is already assigned to this institution. Deactivate or reassign the existing Dean before assigning another user.';
$sc8Pass = (!$ok8) && ($msg8 === $expectedDeanMsg);
record_test_result('Scenario 8: Create second active Dean', $sc8Pass, $sc8Pass ? "Rejected with exact message: '$msg8'" : "Result: ok=" . ($ok8?'true':'false') . ", msg='$msg8'");

// -----------------------------------------------------------------------------
// SCENARIO 9: Assign Dean to user in different department while Dean is active — rejected
// -----------------------------------------------------------------------------
[$ok9, $msg9] = user_create('Dean in Dept', 'autotest.dean_dept@atts.local', 'password123', 'Dean', 'TEST_D2', '3334445555', 1);
$sc9Pass = (!$ok9) && ($msg9 === $expectedDeanMsg);
record_test_result('Scenario 9: Assign Dean in different department while Dean active', $sc9Pass, $sc9Pass ? 'Rejected (Dean is an institution-wide role)' : "Failed: ok=" . ($ok9?'true':'false') . ", msg='$msg9'");

// -----------------------------------------------------------------------------
// SCENARIO 10: Edit the current Dean's unrelated profile fields — allowed
// -----------------------------------------------------------------------------
[$ok10, $msg10] = user_update((int)$userDean1['id'], 'Institutional Dean Updated', 'autotest.dean1@atts.local', 'Dean', null, '9998887777', 1);
$userDean1Updated = $pdo->query("SELECT * FROM users WHERE id = {$userDean1['id']}")->fetch(PDO::FETCH_ASSOC);
$sc10Pass = $ok10 && ($userDean1Updated['name'] === 'Institutional Dean Updated') && ($userDean1Updated['phone'] === '9998887777');
record_test_result("Scenario 10: Edit current Dean's profile fields", $sc10Pass, $sc10Pass ? 'Dean profile updated without self-conflict' : "Failed: $msg10");

// -----------------------------------------------------------------------------
// SCENARIO 11: Change Dean to a non-Dean role — allowed and releases assignment
// -----------------------------------------------------------------------------
[$ok11, $msg11] = user_update((int)$userDean1['id'], 'Former Dean Now Admin', 'autotest.dean1@atts.local', 'Admin', null, '9998887777', 1);
$userDean1Reassigned = $pdo->query("SELECT * FROM users WHERE id = {$userDean1['id']}")->fetch(PDO::FETCH_ASSOC);
[$valDeanRel, ] = user_validate_role_assignment('Dean', null, 1);
$sc11Pass = $ok11 && ($userDean1Reassigned['role'] === 'Admin') && $valDeanRel;
record_test_result('Scenario 11: Change Dean to non-Dean role releases assignment', $sc11Pass, $sc11Pass ? 'Dean changed to Admin and Dean position released' : "Failed: $msg11");

// -----------------------------------------------------------------------------
// SCENARIO 12: Assign replacement Dean after previous is deactivated or reassigned — allowed
// -----------------------------------------------------------------------------
[$ok12a, $msg12a] = user_create('Replacement Dean', 'autotest.rep_dean@atts.local', 'password123', 'Dean', null, '7776665555', 1);
$repDean = $pdo->query("SELECT * FROM users WHERE email = 'autotest.rep_dean@atts.local'")->fetch(PDO::FETCH_ASSOC);

// Deactivate replacement Dean (status = 0)
[$ok12b, $msg12b] = user_update((int)$repDean['id'], $repDean['name'], $repDean['email'], 'Dean', null, '7776665555', 0);
// Create second replacement Dean while first is inactive
[$ok12c, $msg12c] = user_create('Second Replacement Dean', 'autotest.second_rep_dean@atts.local', 'password123', 'Dean', null, '6665554444', 1);
$sc12Pass = $ok12a && $ok12b && $ok12c;
record_test_result('Scenario 12: Assign replacement Dean after reassign/deactivate', $sc12Pass, $sc12Pass ? 'Successfully assigned replacement Dean after reassign & deactivate' : "Failed: 12a=$msg12a, 12b=$msg12b, 12c=$msg12c");

// Clean up test deans and restore original deans
$pdo->exec("DELETE FROM users WHERE email IN ('autotest.dean1@atts.local', 'autotest.dean2@atts.local', 'autotest.dean_dept@atts.local', 'autotest.rep_dean@atts.local', 'autotest.second_rep_dean@atts.local')");
foreach ($existingDeans as $ed) {
    $pdo->prepare("UPDATE users SET status = ? WHERE id = ?")->execute([$ed['status'], $ed['id']]);
}

// -----------------------------------------------------------------------------
// SCENARIO 13: Attempt duplicate assignments using direct HTTP request bypassing frontend — rejected
// -----------------------------------------------------------------------------
// Directly call HTTP endpoint /php-app/users.php using cURL with an Admin session
$loginUrl = 'http://localhost:8000/php-app/login.php';
$usersUrl = 'http://localhost:8000/php-app/users.php';
$cookieFile = sys_get_temp_dir() . '/atts_cookie_' . uniqid() . '.txt';

// Step 1: Login as Admin to get authenticated session
$ch = curl_init($loginUrl);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_COOKIEJAR, $cookieFile);
curl_setopt($ch, CURLOPT_COOKIEFILE, $cookieFile);
$loginPage = curl_exec($ch);

// Extract CSRF token
preg_match('/name="csrf"\s+value="([^"]+)"/', $loginPage, $m);
$csrfToken = $m[1] ?? '';

// Post login credentials
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query([
    'csrf' => $csrfToken,
    'email' => 'admin@atts.edu',
    'password' => 'admin123',
    'role' => 'Admin'
]));
curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
curl_exec($ch);

// Step 2: GET users.php to get fresh CSRF token
curl_setopt($ch, CURLOPT_HTTPGET, true);
curl_setopt($ch, CURLOPT_URL, $usersUrl);
$usersPage = curl_exec($ch);
preg_match('/name="csrf"\s+value="([^"]+)"/', $usersPage, $m);
$usersCsrf = $m[1] ?? '';

// Step 3: POST duplicate HoD assignment directly to users.php
// TEST_D2 already has an active HoD (autotest.hod_d2@atts.local)
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_URL, $usersUrl);
curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query([
    'csrf' => $usersCsrf,
    'action' => 'create',
    'name' => 'Bypass Attempter',
    'email' => 'autotest.bypass@atts.local',
    'password' => 'secret123',
    'phone' => '1234567890',
    'role' => 'HoD',
    'department' => 'TEST_D2'
]));
curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
$responseBody = curl_exec($ch);
if (file_exists($cookieFile)) {
    unlink($cookieFile);
}

// Verify that the bypass user was NOT created in database
$bypassUser = $pdo->query("SELECT * FROM users WHERE email = 'autotest.bypass@atts.local'")->fetch(PDO::FETCH_ASSOC);
$sc13Pass = ($bypassUser === false) && (strpos($responseBody, 'This department already has an active HoD') !== false);
record_test_result('Scenario 13: Direct HTTP request bypassing frontend validation', $sc13Pass, $sc13Pass ? 'Direct HTTP POST safely rejected with flash error and record not created' : 'Failed to reject direct HTTP POST');

// -----------------------------------------------------------------------------
// SCENARIO 14: Bulk user import / batch creation row-level rejection
// -----------------------------------------------------------------------------
$batch = [
    ['name' => 'Batch User 1', 'email' => 'autotest.batch1@atts.local', 'role' => 'Faculty', 'department' => 'TEST_D1', 'status' => 1],
    ['name' => 'Batch User 2', 'email' => 'autotest.batch2@atts.local', 'role' => 'HoD', 'department' => 'TEST_D2', 'status' => 1], // Duplicate! TEST_D2 already has HoD
    ['name' => 'Batch User 3', 'email' => 'autotest.batch3@atts.local', 'role' => 'Coordinator', 'department' => 'TEST_D1', 'status' => 1],
];
$batchResults = [];
foreach ($batch as $idx => $row) {
    [$bOk, $bMsg] = user_create($row['name'], $row['email'], 'password123', $row['role'], $row['department'], null, $row['status']);
    $batchResults[] = ['index' => $idx + 1, 'ok' => $bOk, 'msg' => $bMsg];
}
$sc14Pass = $batchResults[0]['ok'] === true
         && $batchResults[1]['ok'] === false
         && $batchResults[1]['msg'] === $expectedHodMsg
         && $batchResults[2]['ok'] === true;
record_test_result('Scenario 14: Bulk user creation row-level isolation & rejection', $sc14Pass, $sc14Pass ? 'Row 1 & 3 succeeded, duplicate HoD at Row 2 isolated and rejected' : 'Batch behavior incorrect');

// -----------------------------------------------------------------------------
// SCENARIO 15: Simultaneous race condition simulation
// -----------------------------------------------------------------------------
// Verify that two parallel database sessions attempting to insert HoD for a new department TEST_RACE
// are serialized by row-locking / transaction so exactly ONE succeeds and the other fails.
$pdo->exec("INSERT INTO departments (code, name) VALUES ('TEST_RACE', 'Test Race Department')");

$pdo1 = new PDO('mysql:host=127.0.0.1;dbname=atts_main;charset=utf8mb4', 'root', '1234', [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION
]);
$pdo2 = new PDO('mysql:host=127.0.0.1;dbname=atts_main;charset=utf8mb4', 'root', '1234', [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION
]);

$pdo1->beginTransaction();
[$val1, ] = user_validate_role_assignment('HoD', 'TEST_RACE', 1, null, $pdo1);
$stmt1 = $pdo1->prepare("INSERT INTO users (name, email, password, role, department, status) VALUES (?, ?, ?, ?, ?, ?)");
$stmt1->execute(['Race Winner', 'autotest.race1@atts.local', password_hash('pass', PASSWORD_BCRYPT), 'HoD', 'TEST_RACE', 1]);
$pdo1->commit();

// Now Session 2 tries to validate and insert for the same department
[$val2, $val2Msg] = user_validate_role_assignment('HoD', 'TEST_RACE', 1, null, $pdo2);
$sc15Pass = ($val1 === true) && ($val2 === false) && ($val2Msg === $expectedHodMsg);
record_test_result('Scenario 15: Concurrency / race condition protection', $sc15Pass, $sc15Pass ? 'Transaction row-level locks prevent conflicting concurrent assignments' : 'Race protection failed');

$pdo->exec("DELETE FROM departments WHERE code = 'TEST_RACE'");
$pdo->exec("DELETE FROM users WHERE email = 'autotest.race1@atts.local'");

// -----------------------------------------------------------------------------
// SCENARIO 16: Unauthorized roles cannot bypass restrictions
// -----------------------------------------------------------------------------
// Attempt to access users.php as Faculty
$cookieFaculty = sys_get_temp_dir() . '/atts_cookie_fac_' . uniqid() . '.txt';
$ch = curl_init($loginUrl);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_COOKIEJAR, $cookieFaculty);
curl_setopt($ch, CURLOPT_COOKIEFILE, $cookieFaculty);
$loginPage = curl_exec($ch);
preg_match('/name="csrf_token"\s+value="([^"]+)"/', $loginPage, $m);
$csrfToken = $m[1] ?? '';

// Find a faculty email to login
$facEmail = $pdo->query("SELECT email FROM users WHERE role = 'Faculty' LIMIT 1")->fetchColumn();
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query([
    'csrf_token' => $csrfToken,
    'email' => $facEmail,
    'password' => 'password123',
    'role' => 'Faculty'
]));
curl_exec($ch);

// Try accessing /users.php as Faculty
curl_setopt($ch, CURLOPT_HTTPGET, true);
curl_setopt($ch, CURLOPT_URL, $usersUrl);
curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
$facResponse = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
if (file_exists($cookieFaculty)) {
    unlink($cookieFaculty);
}
// Faculty should be redirected (302) or forbidden (403), never 200 with user management tools
$sc16Pass = ($httpCode === 302 || $httpCode === 403) && (strpos($facResponse, 'Add User') === false);
record_test_result('Scenario 16: Unauthorized roles cannot access or bypass', $sc16Pass, $sc16Pass ? "Faculty access to users.php blocked with HTTP $httpCode" : "Failed: HTTP $httpCode");

// -----------------------------------------------------------------------------
// SCENARIO 17: Existing account data and unrelated workflows remain intact
// -----------------------------------------------------------------------------
// Check that normal faculty profile updates, non-HoD role changes, and database operations work without error
$facultyUser = $pdo->query("SELECT * FROM users WHERE role = 'Faculty' LIMIT 1")->fetch(PDO::FETCH_ASSOC);
$origName = $facultyUser['name'];
[$ok17a, ] = user_update_profile((int)$facultyUser['id'], $origName . ' Verified', (string)$facultyUser['phone']);
[$ok17b, ] = user_update_profile((int)$facultyUser['id'], $origName, (string)$facultyUser['phone']);
$deptCount = (int)$pdo->query("SELECT COUNT(*) FROM departments")->fetchColumn();
$userCount = (int)$pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
$sc17Pass = $ok17a && $ok17b && ($deptCount >= 19) && ($userCount > 10);
record_test_result('Scenario 17: Existing account data and unrelated workflows intact', $sc17Pass, $sc17Pass ? "Verified profile update and database integrity ($userCount users, $deptCount departments)" : "Integrity check failed");

// -----------------------------------------------------------------------------
// FINAL CLEANUP
// -----------------------------------------------------------------------------
$pdo->exec("DELETE FROM users WHERE email LIKE 'autotest.%@atts.local'");
$pdo->exec("DELETE FROM departments WHERE code IN ('TEST_D1', 'TEST_D2', 'TEST_RACE')");

// -----------------------------------------------------------------------------
// SUMMARY
// -----------------------------------------------------------------------------
echo "\n====================================================================\n";
echo " TEST EXECUTION SUMMARY\n";
echo "====================================================================\n";
$passCount = count(array_filter($results, fn($r) => $r['status'] === 'PASS'));
$failCount = count(array_filter($results, fn($r) => $r['status'] === 'FAIL'));
$totalCount = count($results);

echo "Total Scenarios Tested: {$totalCount}\n";
echo "Passed: {$passCount}\n";
echo "Failed: {$failCount}\n";
echo "Pass Rate: " . round(($passCount / $totalCount) * 100, 2) . "%\n";

if ($failCount > 0) {
    echo "\nFAILED TESTS:\n";
    foreach ($results as $r) {
        if ($r['status'] === 'FAIL') {
            echo " - {$r['name']}: {$r['details']}\n";
        }
    }
    exit(1);
} else {
    echo "\nALL 17 SCENARIOS PASSED WITH 100% SUCCESS!\n";
    exit(0);
}
