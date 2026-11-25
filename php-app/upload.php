<?php
require_once __DIR__ . '/inc/auth.php';
require_once __DIR__ . '/inc/record_specs.php';
require_once __DIR__ . '/models/Record.php';
require_once __DIR__ . '/models/Department.php';
require_once __DIR__ . '/models/Target.php';   
require_once __DIR__ . '/models/ExecutiveMeeting.php';   
require_once __DIR__ . '/models/UploadFlow.php';         
require_once __DIR__ . '/inc/compression.php';
require_once __DIR__ . '/inc/inst_upload_handler.php'; // Institutional achievement handler
require_once __DIR__ . '/inc/upload_sections.php';
require_once __DIR__ . '/models/BulkImport.php';

$user = require_role(['Admin', 'HoD', 'Coordinator', 'Faculty', 'Principal']);
require_module('upload');
$types       = record_types();
unset($types['student_participation']);
unset($types['student_achievement']);
// Note: 'conference' is retained as an approved subcategory under Section 4 Quality Publications
$departments = departments_all();
$years       = academic_years();
$typeKeys    = array_keys($types);
$activeYear  = active_academic_year();

if (function_exists('inst_handle_ajax_upercent')) {
    inst_handle_ajax_upercent($user, $activeYear);
}
if (function_exists('inst_handle_ajax_student_cgpa')) {
    inst_handle_ajax_student_cgpa($user, $activeYear);
}
if (function_exists('inst_handle_ajax_sports')) {
    inst_handle_ajax_sports($user, $activeYear);
}


if (isset($_GET['action']) && $_GET['action'] === 'student_lookup') {
    header('Content-Type: application/json; charset=utf-8');
    $reg = trim((string)($_GET['reg_no'] ?? ''));
    $info = null;
    if ($reg !== '') {
        $pdo = db();
        try {
            $stmt = $pdo->prepare("SELECT student_name, department, class_year FROM inst_society_memberships WHERE reg_no = ? AND student_name IS NOT NULL AND student_name != '' ORDER BY id DESC LIMIT 1");
            $stmt->execute([$reg]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($row && !empty($row['student_name'])) {
                $info = [
                    'student_name' => $row['student_name'],
                    'department'   => $row['department'] ?? '',
                    'class_year'   => $row['class_year'] ?? '',
                ];
            }
        } catch (\Throwable $e) {}

        if (!$info) {
            try {
                $stmt = $pdo->prepare("SELECT student_name, department, class_year FROM student_participations WHERE reg_no = ? AND student_name IS NOT NULL AND student_name != '' ORDER BY id DESC LIMIT 1");
                $stmt->execute([$reg]);
                $row = $stmt->fetch(PDO::FETCH_ASSOC);
                if ($row && !empty($row['student_name'])) {
                    $info = [
                        'student_name' => $row['student_name'],
                        'department'   => $row['department'] ?? '',
                        'class_year'   => $row['class_year'] ?? '',
                    ];
                }
            } catch (\Throwable $e) {}
        }

        if (!$info) {
            try {
                $stmt = $pdo->prepare("SELECT student_name, department FROM internships WHERE reg_no = ? AND student_name IS NOT NULL AND student_name != '' ORDER BY id DESC LIMIT 1");
                $stmt->execute([$reg]);
                $row = $stmt->fetch(PDO::FETCH_ASSOC);
                if ($row && !empty($row['student_name'])) {
                    $info = [
                        'student_name' => $row['student_name'],
                        'department'   => $row['department'] ?? '',
                        'class_year'   => '',
                    ];
                }
            } catch (\Throwable $e) {}
        }

        if (!$info) {
            try {
                $stmt = $pdo->prepare("SELECT student_name, department FROM summer_training WHERE reg_no = ? AND student_name IS NOT NULL AND student_name != '' ORDER BY id DESC LIMIT 1");
                $stmt->execute([$reg]);
                $row = $stmt->fetch(PDO::FETCH_ASSOC);
                if ($row && !empty($row['student_name'])) {
                    $info = [
                        'student_name' => $row['student_name'],
                        'department'   => $row['department'] ?? '',
                        'class_year'   => '',
                    ];
                }
            } catch (\Throwable $e) {}
        }

        if (!$info) {
            try {
                $stmt = $pdo->prepare("SELECT student_name, department, year_of_study AS class_year FROM student_achievements WHERE reg_no = ? AND student_name IS NOT NULL AND student_name != '' ORDER BY id DESC LIMIT 1");
                $stmt->execute([$reg]);
                $row = $stmt->fetch(PDO::FETCH_ASSOC);
                if ($row && !empty($row['student_name'])) {
                    $info = [
                        'student_name' => $row['student_name'],
                        'department'   => $row['department'] ?? '',
                        'class_year'   => $row['class_year'] ?? '',
                    ];
                }
            } catch (\Throwable $e) {}
        }

        if (!$info) {
            try {
                $stmt = $pdo->prepare("SELECT student_name, department FROM inst_student_certifications WHERE reg_no = ? AND student_name IS NOT NULL AND student_name != '' ORDER BY id DESC LIMIT 1");
                $stmt->execute([$reg]);
                $row = $stmt->fetch(PDO::FETCH_ASSOC);
                if ($row && !empty($row['student_name'])) {
                    $info = [
                        'student_name' => $row['student_name'],
                        'department'   => $row['department'] ?? '',
                        'class_year'   => '',
                    ];
                }
            } catch (\Throwable $e) {}
        }

        if (!$info) {
            try {
                $stmt = $pdo->prepare("SELECT student_name, department FROM inst_spoken_tutorials WHERE reg_no = ? AND student_name IS NOT NULL AND student_name != '' ORDER BY id DESC LIMIT 1");
                $stmt->execute([$reg]);
                $row = $stmt->fetch(PDO::FETCH_ASSOC);
                if ($row && !empty($row['student_name'])) {
                    $info = [
                        'student_name' => $row['student_name'],
                        'department'   => $row['department'] ?? '',
                        'class_year'   => '',
                    ];
                }
            } catch (\Throwable $e) {}
        }
    }
    echo json_encode([
        'success' => true,
        'found'   => (bool)$info,
        'data'    => $info,
    ]);
    exit;
}

if (isset($_GET['type']) && in_array($_GET['type'], ['student_achievement', 'student_participation'], true)) {
    flash('info', 'Student achievement records are now submitted under Student Participation in Inter-Institute Events and Awards / Medals.');
    redirect('/upload.php?section=inter_institute&type=co_curricular');
}

if (!defined('PROOF_MAX_BYTES')) {
    define('PROOF_MAX_BYTES', 2 * 1024 * 1024);   
}

if (!function_exists('save_upload_proof')) {function save_upload_proof(?array $file, bool $required = false, $targetTypeOrLabel = null): array
{
    $t = null;
    $customLabel = null;
    if ($targetTypeOrLabel !== null) {
        if (is_string($targetTypeOrLabel) && in_array($targetTypeOrLabel, ['journal', 'conference', 'fdp', 'inst_inter_inst_within', 'inst_inter_inst_outside', 'inst_inter_inst_awards', 'value_added', 'inst_society_memberships', 'inst_sports', 'inst_sports_state', 'inst_sports_national'], true)) {
            $t = $targetTypeOrLabel;
        } else {
            $customLabel = is_string($targetTypeOrLabel) ? $targetTypeOrLabel : null;
        }
    }
    if ($t === null) {
        $t = $GLOBALS['selectedType'] ?? null;
    }
    $isPaper = in_array($t, ['journal', 'conference'], true);
    $isCert  = in_array($t, ['fdp'], true);
    $isInterInst = in_array($t, ['inst_inter_inst_within', 'inst_inter_inst_outside', 'inst_inter_inst_awards'], true) || (($GLOBALS['activeSection']['id'] ?? '') === 'inter_institute');
    $isValueAdded = ($t === 'value_added') || (($GLOBALS['activeSection']['id'] ?? '') === 'value_added');
    $isSociety = ($t === 'inst_society_memberships') || (($GLOBALS['activeSection']['id'] ?? '') === 'society_memberships');
    $isSports = in_array($t, ['inst_sports', 'inst_sports_state', 'inst_sports_national'], true);
    $entityLabel = $customLabel ?: ($isPaper ? 'Paper Copy' : ($isCert ? 'Upload Certificate' : ($isInterInst || $isSociety || $isSports ? 'Certificate' : ($isValueAdded ? 'Event Report' : 'Proof / Attachment'))));

    if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        if ($required) {
            return [null, "{$entityLabel} is required. Please upload a PDF file (2 MB or less)."];
        }
        return [null, null];
    }

    $errorCode = $file['error'] ?? UPLOAD_ERR_OK;
    if ($errorCode !== UPLOAD_ERR_OK) {
        return match ($errorCode) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => [null, "The uploaded {$entityLabel} exceeds the 2 MB size limit. Please upload a smaller file."],
            UPLOAD_ERR_PARTIAL   => [null, 'The file was only partially uploaded. Please try again.'],
            UPLOAD_ERR_NO_TMP_DIR => [null, 'Server configuration error: missing temporary folder.'],
            UPLOAD_ERR_CANT_WRITE => [null, 'Server error: failed to write file to disk.'],
            UPLOAD_ERR_EXTENSION  => [null, 'A server extension stopped the file upload.'],
            default               => [null, 'File upload failed. Please try again.'],
        };
    }

    if (!is_uploaded_file($file['tmp_name'])) {
        return [null, "The {$entityLabel} could not be uploaded (invalid temporary file)."];
    }

    // PDF only, by extension and by actual content.
    $ext = strtolower(pathinfo($file['name'] ?? '', PATHINFO_EXTENSION));
    if ($ext !== 'pdf') {
        return [null, "The {$entityLabel} must be a PDF file (.pdf)."];
    }

    if ($file['size'] > PROOF_MAX_BYTES) {
        return [null, "The {$entityLabel} exceeds the 2 MB size limit. Please upload a smaller file."];
    }

    // Validate MIME type and binary header magic bytes (%PDF-)
    $finfo = @finfo_open(FILEINFO_MIME_TYPE);
    $mime = $finfo ? (string) @finfo_file($finfo, $file['tmp_name']) : (function_exists('mime_content_type') ? (string) @mime_content_type($file['tmp_name']) : '');
    if ($finfo && PHP_VERSION_ID < 80500) {
        @finfo_close($finfo);    }
    if ($mime !== '' && stripos($mime, 'pdf') === false && stripos($mime, 'octet-stream') === false) {
        return [null, "That file is not a valid PDF document for {$entityLabel}."];
    }

    $handle = @fopen($file['tmp_name'], 'rb');
    $header = $handle ? fread($handle, 4) : '';
    if ($handle) {
        fclose($handle);
    }
    if ($header !== '%PDF') {
        return [null, "That file is not a valid PDF document for {$entityLabel}."];
    }

    $baseFolder = rtrim(UPLOAD_DIR, '/\\');
    if (!is_dir($baseFolder)) {
        @mkdir($baseFolder, 0775, true);
    }
    $proofsFolder = $baseFolder . '/proofs';
    if (!is_dir($proofsFolder)) {
        @mkdir($proofsFolder, 0775, true);
    }

    $uniqueId = bin2hex(random_bytes(8));
    $timestamp = time();
    $stored = "record_{$uniqueId}_{$timestamp}.pdf";

    $destPath = $baseFolder . '/' . $stored;

    // FEAT-13: Server-side Automatic File Storage Compression
    $compressResult = compress_uploaded_proof($file['tmp_name'], $ext);
    $finalSource    = $compressResult['path'];

    $saved = false;
    if (!empty($compressResult['is_temp']) && is_file($finalSource)) {
        $saved = @copy($finalSource, $destPath);
        compression_cleanup($compressResult);
    } else {
        $saved = move_uploaded_file($file['tmp_name'], $destPath);
    }

    if (!$saved || !file_exists($destPath)) {
        return [null, 'The proof could not be saved to the upload directory.'];
    }

    @copy($destPath, $proofsFolder . '/' . $stored);

    return [$stored, null];
}
}

$uploadFlow = null;   
if (upload_flow_applies($user)) {
    $flowEditId   = (int) ($_GET['edit_id'] ?? $_POST['edit_id'] ?? 0);
    $flowEditType = (string) ($_GET['type'] ?? $_POST['record_type'] ?? '');
    if ($flowEditId > 0 && $flowEditType !== '') {
        require_once __DIR__ . '/models/EditRequest.php';
        $flowEditRec = edit_request_original_record($flowEditType, $flowEditId);
        if ($flowEditRec) {
            $recYear = $flowEditRec['academic_year'] ?? active_academic_year();
            $recDt   = upload_flow_data_type_of($flowEditType);
            upload_flow_store($user, ['year' => $recYear, 'data_type' => $recDt]);
        }
    }

    if (isset($_GET['reset']) || isset($_GET['new'])) {
        upload_flow_store($user, ['year' => null, 'data_type' => null]);
    } elseif (($_GET['step'] ?? '') === 'year') {
        upload_flow_store($user, ['data_type' => null]);
    }

    $isPost        = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
    $isFacultyHome = upload_flow_is_faculty($user);
    if ($isPost && isset($_POST['upload_flow_step'])) {
        csrf_check();
    }
    $flowState = upload_flow_state($user);

    if ($isPost && isset($_POST['upload_flow_step'])) {
        if ($_POST['upload_flow_step'] === 'year') {
            [$ok, $error] = upload_flow_choose_year($user, $_POST['academic_year'] ?? '');
            if (!$ok) {
                flash('error', $error);
                redirect('/upload.php');
            }
            $backType = (string) ($_POST['return_type'] ?? '');
            if ($backType !== '' && isset($types[$backType])) {
                redirect('/upload.php?type=' . urlencode($backType));
            }
            if ($isFacultyHome) {
                redirect('/upload.php?type=' . urlencode(array_keys($types)[0] ?? 'journal'));
            }
            // Academic year and data type are chosen on the same page.
            [$ok, $error] = upload_flow_choose_data_type($user, $_POST['data_type'] ?? 'student');
            if (!$ok) {
                flash('error', $error);
                redirect('/upload.php');
            }
            $chosen = upload_flow_data_types()[upload_flow_state($user)['data_type']];
            redirect('/upload.php?type=' . urlencode($chosen['types'][0]));
        }
        if ($_POST['upload_flow_step'] === 'data_type') {
            [$ok, $error] = upload_flow_choose_data_type($user, $_POST['data_type'] ?? '');
            if (!$ok) {
                flash('error', $error);
                redirect($flowState['year'] === null ? '/upload.php' : '/upload.php?step=data-type');
            }
            $chosen = upload_flow_data_types()[upload_flow_state($user)['data_type']];
            redirect('/upload.php?type=' . urlencode($chosen['types'][0]));
        }
        redirect('/upload.php');
    }

    if (!$isPost && (!isset($_GET['type']) && !isset($_GET['section']) || isset($_GET['reset']) || isset($_GET['step']))) {
        // Faculty and Coordinators go straight to the upload form; the academic
        // year is picked from the selector inside the form page.
        if ($flowState['year'] === null) {
            if ($flowState['stale_year'] !== null) {
                flash('error', "Academic year {$flowState['stale_year']} is no longer open for uploads. Switched to the current academic year.");
            }
            $homeYear = in_array($activeYear, upload_flow_years(), true) ? $activeYear : (upload_flow_years()[0] ?? $activeYear);
            upload_flow_store($user, ['year' => $homeYear, 'data_type' => null]);
        }
        redirect('/upload.php?section=upercent&type=inst_pass_percentage');
    }

    $directType = (string) ($isPost ? ($_POST['record_type'] ?? '') : ($_GET['type'] ?? ''));
    if ($directType !== '' && isset($types[$directType])) {
        if ($flowState['year'] === null) {
            $flowState['year'] = $activeYear;
            upload_flow_store($user, ['year' => $activeYear]);
        }
        $dType = upload_flow_data_type_of($directType);
        if ($dType !== null && $flowState['data_type'] === null) {
            $flowState['data_type'] = $dType;
            upload_flow_store($user, ['data_type' => $dType]);
        }
    }

    if ($flowState['year'] === null) {
        $flowState['year'] = $activeYear;
        upload_flow_store($user, ['year' => $activeYear]);
    }

    $flowDefs = upload_flow_data_types();
    if ($flowState['data_type'] !== null && isset($flowDefs[$flowState['data_type']])) {
        $uploadFlow = $flowState + [
            'label' => $flowDefs[$flowState['data_type']]['label'],
            'icon'  => $flowDefs[$flowState['data_type']]['icon'],
        ];
        $typeKeys = $flowDefs[$flowState['data_type']]['types'];
    } else {
        $uploadFlow = [
            'year'      => $flowState['year'],
            'data_type' => null,
            'label'     => null,
            'icon'      => 'folder',
            'return_to' => $flowState['return_to'] ?? null,
        ];
        $typeKeys = array_keys($types);
    }

    $askedType = (string) ($isPost ? ($_POST['record_type'] ?? '') : ($_GET['type'] ?? ''));
    if ($askedType !== '' && isset($types[$askedType])) {
        if (!in_array($askedType, $typeKeys, true)) {
            $newDType = upload_flow_data_type_of($askedType);
            upload_flow_store($user, ['data_type' => $newDType]);
            $flowState['data_type'] = $newDType;
            if ($newDType !== null && isset($flowDefs[$newDType])) {
                $uploadFlow['data_type'] = $newDType;
                $uploadFlow['label']     = $flowDefs[$newDType]['label'];
                $uploadFlow['icon']      = $flowDefs[$newDType]['icon'];
                $typeKeys                = $flowDefs[$newDType]['types'];
            } else {
                $uploadFlow['data_type'] = null;
                $uploadFlow['label']     = null;
                $uploadFlow['icon']      = 'folder';
                $typeKeys                = array_keys($types);
            }
        }
    }
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    csrf_check();

    // Check if this is a generic record delete action
    if (!empty($_POST['delete_generic_id'])) {
        require_once __DIR__ . '/inc/metric_studio.php';
        $delId = (int)$_POST['delete_generic_id'];
        $secKey = (string)($_POST['section_key'] ?? '');
        [$ok, $msg] = generic_metric_record_delete($delId, (int)$user['id'], ($user['role'] === 'Admin'));
        flash($ok ? 'success' : 'error', $msg);
        redirect('/upload.php?section=' . urlencode($secKey));
    }

    $type = (string) input('record_type');
    $nav  = (string) input('nav', 'add');   

    $targetYear = trim((string) input('academic_year', $activeYear));
    if (!is_valid_academic_year($targetYear)) {
        flash('error', "Please select a valid academic year from the supported list.");
        redirect('/upload.php' . ($type ? '?type=' . urlencode($type) : ''));
    }
    if (is_future_academic_year($targetYear)) {
        flash('error', "Academic year {$targetYear} has not started yet. Data for future academic years cannot be submitted.");
        redirect('/upload.php' . ($type ? '?type=' . urlencode($type) : ''));
    }
    if ($user['role'] !== 'Admin' && (academic_year_is_locked($activeYear) || academic_year_is_locked($targetYear))) {
        flash('error', "Academic year {$targetYear} cycle is currently locked by the Administrator. New record submissions for {$targetYear} are frozen.");
        redirect('/upload.php' . ($type ? '?type=' . urlencode($type) : ''));
    }

    $meetingParam = trim((string) input('meeting', input('em', '')));
    if ($emBlock = em_submission_block_reason($user['role'], $targetYear, null, $meetingParam ?: null)) {
        flash('error', $emBlock);
        redirect('/upload.php' . ($type ? '?type=' . urlencode($type) : ''));
    }

    if (!isset($types[$type])) {
        require_once __DIR__ . '/inc/metric_studio.php';
        $genMetricKey = str_starts_with($type, 'gen_') ? substr($type, 4) : $type;
        $genMetric = metric_studio_find($genMetricKey);
        if ($genMetric) {
            $proofUpload = $_FILES['proof'] ?? null;
            if (!$proofUpload || empty($proofUpload['name'])) {
                foreach ($_FILES as $fk => $fData) {
                    if (!empty($fData['name'])) {
                        $proofUpload = $fData;
                        break;
                    }
                }
            }
            [$ok, $msg, $recId] = generic_metric_record_submit($genMetricKey, $user, $targetYear, $_POST, $proofUpload);
            flash($ok ? 'success' : 'error', $msg);
            if ($nav === 'next') {
                $nextSec = upload_section_next($genMetricKey, $user['role']);
                if ($nextSec) {
                    redirect('/upload.php?section=' . $nextSec['id'] . '&type=' . $nextSec['default_type']);
                }
            }
            redirect('/upload.php?section=' . urlencode($genMetricKey) . '&type=' . urlencode($type));
        }

        flash('error', 'Invalid record type.');
        redirect('/upload.php');
    }

    foreach ($_POST as $k => $v) {
        if (substr($k, -6) === '_other') {
            $base = substr($k, 0, -6);
            $baseVal = strtolower(trim((string)($_POST[$base] ?? '')));
            if (($baseVal === 'other' || $baseVal === 'others') && trim((string) $v) !== '') {
                $_POST[$base] = trim((string) $v);
            }
        }
    }

    if ($type === 'book' && empty($_POST['exam_session'])) {
        $_POST['exam_session'] = exam_session_current();
    }
    $sessVal = trim((string)($_POST['academic_session'] ?? $_POST['exam_session'] ?? ''));
    if ($sessVal !== '') {
        $_POST['academic_session'] = $sessVal;
        $_POST['exam_session']     = $sessVal;
    }

    // Server-Side Validation: Every user-editable field is mandatory
    $requiredMap = [
        // Authors, title, journal, type, ISSN, volume, date and DOI are
        // checked by journal_prepare_submission(); the website link here.
        'journal' => [
            'journal_link' => 'Link to Journal Website',
        ],
        // Authors, category, title, publisher, ISBN, DOI and date are checked
        // by book_prepare_submission(); the link here.
        'book' => [
            'document_link' => 'Document Link',
        ],
        // Authors, type, title, conference name, type, venue, date and year are
        // checked by conference_prepare_submission().
        'conference' => [],
        'patent' => [
            'faculty_name' => 'Faculty Name',
            'department' => 'Department',
            'academic_year' => 'Academic Year',
            'category' => 'Patent / Copyright',
            'title' => 'Title of the Patent / Copyright',
            'patent_number' => 'Patent / Copyright Number',
            'publication_date' => 'Date of Publication',
            'document_link' => 'Document Link',
        ],
        'fdp' => [
            'faculty_name' => 'Faculty Name',
            'department' => 'Department',
            'academic_year' => 'Academic Year',
            'exam_session' => 'Academic Session',
            'event_type' => 'Event Type',
            'title' => 'Title',
            'mode' => 'Mode',
            'organized_by' => 'Organized By',
            'from_date' => 'From Date',
            'to_date' => 'To Date',
            'duration' => 'Duration',
        ],
        'mou' => [
            'department' => 'Department',
            'signed_date' => 'Signed Date',
            'organization' => 'Name & Address of Collaborating Body',
            'valid_upto' => 'Valid upto',
            'purpose' => 'Purpose of Collaboration',
        ],
        'event' => [
            'department' => 'Department',
            'event_date' => 'Date',
            'event_title' => 'Event Title',
            'event_type' => 'Event Type',
            'resource_person' => 'Chief Guest / Resource Person',
            'participants' => 'No. of Participants',
            'sponsorship' => 'Sponsorship',
            'report_link' => 'Web Link to Event Report',
        ],
        // Participant, department, grade and topper are checked by nptel_prepare_submission().
        'nptel' => [
            'category' => 'Participant Type',
            'candidate_name' => 'Candidate Name',
            'department' => 'Department',
            'course_title' => 'Course Title',
            'session' => 'Session',
            'grade' => 'Grade',
            'is_topper' => 'NPTEL Topper',
            'certificate_link' => 'Certificate Link',
        ],
        'internship' => [
            'reg_no' => 'Reg. No',
            'student_name' => 'Name of the Student',
            'department' => 'Dept / Branch',
            'title' => 'Title of Internship',
            'industry' => 'Industry/Institution Name & Address',
            'duration' => 'Duration',
            'days' => 'No. of Days',
            'certificate_link' => 'Link to Certificate / Document',
        ],
        'placement' => [
            'reg_no' => 'Reg. No',
            'student_name' => 'Student Name',
            'department' => 'Dept / Branch',
            'academic_session' => 'Academic Session',
            'job_title' => 'Job Role',
            'mode' => 'Mode',
            'company' => 'Company Name & Address',
            'pay_scale' => 'Pay Scale',
            'appointment_order_link' => 'Web Link to Appointment Order',
        ],
        'nss' => [
            'department' => 'Department',
            'academic_year' => 'Academic Year',
            'academic_session' => 'Academic Session',
            'activity_date' => 'Date',
            'activity_type' => 'Activity Type',
            'activity_name' => 'Name of the Activity',
            'venue' => 'Venue',
            'participants' => 'No. of Students Participated',
            'external_agency' => 'Name of External Agency / Member Involved',
            'report_link' => 'Web Link to Event Report',
        ],
        'online_course' => [
            'department' => 'Department',
            'academic_year' => 'Academic Year',
            'candidate_name' => 'Candidate Name',
            'category' => 'Category',
            'course_title' => 'Course Title',
            'provider' => 'Provider',
            'duration' => 'Duration',
            'month_year' => 'Month & Year',
            'certificate_link' => 'Certificate Link',
        ],
        'co_curricular' => [
            'department'             => 'Dept / Branch',
            'academic_year'          => 'Academic Year',
            'academic_session'       => 'Academic Session',
            'reg_no'                 => 'Reg. No',
            'student_name'           => 'Name of the Student',
            'function_name'          => 'Name of the Function / Programme',
            'event_name'             => 'Name of the Event',
            'event_type'             => 'Event Type',
            'event_date'             => 'Date of the Event',
            'team_individual'        => 'Team / Individual',
            'level_secured'          => 'Level',
            'position_secured'       => 'Position Secured',
            'organising_institution' => 'Name of Organising Institution',
            'certificate_link'       => 'Link to Certificate / Document',
        ],
        'extra_curricular' => [
            'department'             => 'Dept / Branch',
            'academic_year'          => 'Academic Year',
            'academic_session'       => 'Academic Session',
            'reg_no'                 => 'Reg. No',
            'student_name'           => 'Student Name',
            'activity_type'          => 'Activity Type',
            'function_name'          => 'Name of the Function / Programme',
            'event_name'             => 'Name of the Event',
            'event_date'             => 'Date of the Event',
            'team_individual'        => 'Team / Individual',
            'level_secured'          => 'Level',
            'position_secured'       => 'Position Secured',
            'organising_institution' => 'Name of Organising Institution',
            'certificate_link'       => 'Link to Certificate / Document',
        ],
        'student_achievement' => [
            'department' => 'Dept / Branch',
            'academic_year' => 'Academic Year',
            'reg_no' => 'Reg. No',
            'student_name' => 'Name of the Student',
            'event_type' => 'Event Type',
            'event_name' => 'Name of the Event',
            'function_name' => 'Name of the Function / Programme',
            'event_date' => 'Date of the Event',
            'team_individual' => 'Team / Individual',
            'level_secured' => 'Level',
            'position_secured' => 'Position Secured',
            'organising_institution' => 'Name of Organising Institution',
            'certificate_link' => 'Link to Certificate / Document',
        ],
        'summer_training' => [
            'department' => 'Dept / Branch',
            'academic_year' => 'Academic Year',
            'reg_no' => 'Reg. No',
            'student_name' => 'Name of the Student',
            'title' => 'Title of Training',
            'industry' => 'Industry/Institution Name & Address',
            'duration' => 'Duration',
            'days' => 'No. of Days',
            'certificate_link' => 'Link to Certificate / Document',
        ],
        'value_added' => [
            'department' => 'Department',
            'academic_year' => 'Academic Year',
            'from_date' => 'From Date',
            'to_date' => 'To Date',
            'course_title' => 'Course Title',
            'mode' => 'Mode',
            'participants' => 'No. of Participants',
            'resource_person_name' => 'Resource Person Name',
            'designation' => 'Designation',
            'company_name' => 'Company / Institution Name',
        ],
        'training' => [
            'department' => 'Department',
            'academic_year' => 'Academic Year',
            'event_date' => 'Date',
            'event_title' => 'Event Title',
            'event_type' => 'Event Type',
            'participants' => 'No. of Participants',
            'sponsorship' => 'Sponsorship',
            'resource_person' => 'Chief Guest / Resource Person',
            'report_link' => 'Web Link to Event Report',
        ],
    ];

    // NPTEL, Journal, Book and Conference take their department from the participant /
    // Main Author (checked below), never the uploader.
    if (!in_array($type, ['nptel', 'journal', 'book', 'conference'], true) && !user_can_choose_department($user) && !empty($user['department'])) {
        $_POST['department'] = $user['department'];
    }
    $validationErrors = [];
    $expectedFields = $requiredMap[$type] ?? [];

    if ($type === 'fdp') {
        $validEventTypes = ['Conference', 'FDP', 'Workshop', 'Seminar', 'STTP', 'Training'];
        $submittedEvType = trim((string)($_POST['event_type'] ?? ''));
        if (!in_array($submittedEvType, $validEventTypes, true)) {
            $validationErrors[] = 'Event Type must be one of: ' . implode(', ', $validEventTypes) . '.';
        }

        $fromDateStr = trim((string)($_POST['from_date'] ?? ''));
        $toDateStr   = trim((string)($_POST['to_date'] ?? ''));
        $fromTs      = strtotime($fromDateStr);
        $toTs        = strtotime($toDateStr);

        if ($fromDateStr === '' || $fromTs === false) {
            $validationErrors[] = 'From Date must be a valid date.';
        } elseif (function_exists('validate_submission_date')) {
            $dErr = validate_submission_date('from_date', $fromDateStr, 'From Date');
            if ($dErr !== null) $validationErrors[] = $dErr;
        }
        if ($toDateStr === '' || $toTs === false) {
            $validationErrors[] = 'To Date must be a valid date.';
        } elseif (function_exists('validate_submission_date')) {
            $dErr = validate_submission_date('to_date', $toDateStr, 'To Date');
            if ($dErr !== null) $validationErrors[] = $dErr;
        }

        if ($fromTs !== false && $toTs !== false && $fromDateStr !== '' && $toDateStr !== '') {
            $fromDt = new DateTime($fromDateStr);
            $toDt   = new DateTime($toDateStr);
            if ($toDt < $fromDt) {
                $validationErrors[] = 'To Date cannot be before From Date.';
                $_POST['duration']  = '';
            } else {
                // Inclusive calendar date counting: diff in days + 1 (e.g. 01/10/2026 to 07/10/2026 is 7 days)
                $interval = $fromDt->diff($toDt);
                $diffDays = (int)$interval->days + 1;
                $calcDuration = $diffDays === 1 ? '1 day' : $diffDays . ' days';
                // Server-calculated duration always overrides browser submission
                $_POST['duration'] = $calcDuration;
            }
        }

        $certLink = trim((string)($_POST['certificate_link'] ?? ''));
        if ($certLink !== '' && !preg_match('/^https?:\/\/.+/i', $certLink)) {
            $validationErrors[] = 'Certificate Link must be a valid URL starting with http:// or https://.';
        }
    }

    if ($type === 'value_added') {
        $contactNum = trim((string)($_POST['contact_number'] ?? ''));
        if ($contactNum !== '' && !preg_match('/^[0-9+\-\s(),.]{7,25}$/', $contactNum)) {
            $validationErrors[] = 'Contact Number must be a valid telephone number (e.g. +91 98765 43210).';
        }
        $emailAddr = trim((string)($_POST['email'] ?? ''));
        if ($emailAddr !== '' && !filter_var($emailAddr, FILTER_VALIDATE_EMAIL)) {
            $validationErrors[] = 'Email Address must be a valid email format (e.g. expert@example.com).';
        }
        // Auto-synthesize legacy resource_person string for backward compatibility
        if (!empty($_POST['resource_person_name'])) {
            $parts = array_filter([
                trim((string)$_POST['resource_person_name']),
                trim((string)($_POST['designation'] ?? '')),
                trim((string)($_POST['company_name'] ?? '')),
                !empty($_POST['contact_number']) ? 'Contact: ' . trim((string)$_POST['contact_number']) : '',
                !empty($_POST['email']) ? 'Email: ' . trim((string)$_POST['email']) : '',
            ]);
            $_POST['resource_person'] = implode(', ', $parts);
        }
    }

    if ($type === 'nptel') {
        [$nptelClean, $nptelErrors] = nptel_prepare_submission($user, $_POST, $departments);
        $validationErrors = $nptelErrors;
        foreach ($nptelClean as $k => $v) {
            $_POST[$k] = $v === null ? '' : (string) $v;
        }
        if ($nptelErrors) {
            $expectedFields = [];   // the participant errors already say what is wrong
        }
    }

    // Event Mode and the venue / online details it needs; fields the mode does
    // not use come back empty so they are not stored.
    if (is_event_type($type)) {
        [$modeClean, $modeErrors] = event_mode_prepare_submission($_POST);
        $validationErrors = array_merge($validationErrors, $modeErrors);
        foreach ($modeClean as $k => $v) {
            $_POST[$k] = $v === null ? '' : (string) $v;
        }
    }

    // Journal and Book / Book Chapter: authors picked from the faculty list,
    // controlled fields, and the duplicate-publication check.
    $pubAuthors = [];
    if (in_array($type, ['journal', 'book'], true)) {
        [$pClean, $pubAuthors, $pErrors] = $type === 'journal'
            ? journal_prepare_submission($user, $_POST)
            : book_prepare_submission($user, $_POST);
        $validationErrors = array_merge($validationErrors, $pErrors);
        foreach ($pClean as $k => $v) {
            $_POST[$k] = $v === null ? '' : (string) $v;
        }
        if ($type === 'journal') {
            unset($_POST['exam_session']);   // no Exam Session on journal
        }
        if (!$pErrors) {
            // Held until the request ends, so two authors saving the same
            // publication at the same moment cannot both pass the check.
            db()->query("SELECT GET_LOCK('atts_{$type}_publication', 10)");
            $editOf = (int) input('edit_id') ?: null;
            if ($type === 'journal') {
                $dup = journal_find_duplicate($pClean, $editOf);
                $dupMessage = $dup !== null ? journal_duplicate_message($dup) : null;
            } else {
                $dup = book_find_duplicate($pClean, $editOf);
                $dupMessage = $dup !== null ? book_duplicate_message($dup) : null;
            }
            if ($dupMessage !== null) {
                $validationErrors[] = $dupMessage;
            }
        }
    }

    if ($type === 'conference') {
        [$cClean, $cErrors] = conference_prepare_submission($user, $_POST);
        $validationErrors = array_merge($validationErrors, $cErrors);
        foreach ($cClean as $k => $v) {
            $_POST[$k] = $v === null ? '' : (string) $v;
        }
    }

    foreach ($expectedFields as $fKey => $fLabel) {
        if ($fKey === 'academic_year') {
            continue; 
        }
        if ($type === 'fdp' && in_array($fKey, ['event_type', 'from_date', 'to_date', 'duration'], true)) {
            continue;
        }
        $val = trim((string) ($_POST[$fKey] ?? ''));
        if ($val === '') {
            if ($type === 'value_added' && in_array($fKey, ['resource_person_name', 'designation', 'company_name'], true)) {
                $editId = (int) input('edit_id');
                if ($editId > 0) {
                    $exRec = record_find($type, $editId);
                    if (!empty($exRec['resource_person'])) {
                        continue; // Preserve historical combined resource person when editing without upgrading
                    }
                }
            }
            $validationErrors[] = "{$fLabel} is required.";
            continue;
        }

        if (in_array($fKey, ['doi', 'journal_link', 'document_link', 'certificate_link', 'report_link', 'appointment_order_link'], true)) {
            if (!preg_match('/^https?:\/\/.+/i', $val)) {
                $validationErrors[] = "{$fLabel} must be a valid URL starting with http:// or https://.";
            }
        }

        if (in_array($fKey, ['conference_date', 'publication_date', 'from_date', 'to_date', 'signed_date', 'valid_upto', 'event_date', 'activity_date'], true)) {
            if (strtotime($val) === false) {
                $validationErrors[] = "{$fLabel} must be a valid date.";
            } elseif (function_exists('validate_submission_date')) {
                $dateErr = validate_submission_date($fKey, $val, $fLabel);
                if ($dateErr !== null) {
                    $validationErrors[] = $dateErr;
                }
            }
        }

        if (in_array($fKey, ['participants', 'days'], true)) {
            if (!is_numeric($val) || (int)$val < 1) {
                $validationErrors[] = "{$fLabel} must be a number greater than 0.";
            }
        }

        if (in_array($type, ['placement', 'nss', 'co_curricular', 'extra_curricular'], true) && $fKey === 'academic_session') {
            if (!in_array($val, academic_years(), true) && ($editRecord['academic_session'] ?? $editRecord['exam_session'] ?? '') !== $val) {
                $validationErrors[] = "Academic Session is required. Please select a valid academic session.";
            }
        }

        if ($type === 'nss' && $fKey === 'activity_type') {
            if (!in_array($val, nss_activity_types(), true)) {
                $validationErrors[] = "Activity Type must be one of: " . implode(', ', nss_activity_types()) . ".";
            }
        }

        if ($type === 'placement' && $fKey === 'pay_scale') {
            if (!is_numeric($val) || (float)$val <= 0 || !preg_match('/^\d+(\.\d+)?$/', $val)) {
                $validationErrors[] = "Pay Scale must be a valid positive numeric value (e.g. 7.5). Do not enter 'LPA' or currency symbols.";
            } else {
                $_POST['pay_scale'] = (string)(float)$val;
            }
        }
    }

    if ($type === 'online_course') {
        $myVal = trim((string)($_POST['month_year'] ?? ''));
        if (preg_match('/^(\d{1,2})\/(\d{4})$/', $myVal, $mym)) {
            $mErr = validate_submission_month_year((int)$mym[1], (int)$mym[2], 'Month & Year of Course');
            if ($mErr !== null) {
                $validationErrors[] = $mErr;
            }
        }
    }

    if ($type === 'conference') {
        $pubYr = (int)($_POST['publication_year'] ?? 0);
        $currIstYear = (int)app_ist_now()->format('Y');
        if ($pubYr > $currIstYear) {
            $validationErrors[] = "Publication year cannot be in the future (current year is {$currIstYear} IST).";
        }
    }

    if ($type === 'co_curricular') {
        $_POST['category'] = 'Co-Curricular';
        $evType = trim((string)($_POST['event_type'] ?? ''));
        if ($evType === 'Others') {
            $otherEvType = trim((string)($_POST['other_event_type'] ?? ''));
            if ($otherEvType === '') {
                $validationErrors[] = 'Other Event Type is required when "Others" is selected.';
            } else {
                $_POST['event_type'] = $otherEvType;
                $_POST['other_event_type'] = $otherEvType;
            }
        } else {
            $_POST['other_event_type'] = '';
        }
    }

    if ($type === 'extra_curricular') {
        $_POST['category'] = 'Extra-Curricular';
        $actType = trim((string)($_POST['activity_type'] ?? ''));
        if (!in_array($actType, ['Sports', 'Cultural'], true)) {
            $validationErrors[] = 'Activity Type must be either Sports or Cultural.';
        }
        if (empty($_POST['event_type'])) {
            $_POST['event_type'] = $actType;
        }
    }

    $cleanMembers = [];
    if (in_array($type, ['co_curricular', 'extra_curricular'], true)) {
        $teamIndiv = trim((string)($_POST['team_individual'] ?? 'Individual'));
        if ($teamIndiv === 'Team' && !empty($_POST['team_member_reg_no']) && is_array($_POST['team_member_reg_no'])) {
            foreach ($_POST['team_member_reg_no'] as $mIdx => $mReg) {
                $mReg = trim((string)$mReg);
                $mName = trim((string)($_POST['team_member_name'][$mIdx] ?? ''));
                $mDept = trim((string)($_POST['team_member_dept'][$mIdx] ?? ''));
                if ($mReg !== '' || $mName !== '') {
                    $cleanMembers[] = [
                        'reg_no'     => $mReg,
                        'name'       => $mName,
                        'department' => $mDept,
                    ];
                }
            }
        }
        $_POST['team_members'] = !empty($cleanMembers) ? json_encode($cleanMembers) : null;
    }

    // ── Institutional types bypass the exam_session check and generic handler ──
    if (str_starts_with($type, 'inst_')) {
        inst_handle_post($user, $types, $activeYear);
        // inst_handle_post always redirects; this line is a safety fallback:
        redirect('/upload.php?type=' . $type);
    }

    if (!in_array($type, ['journal', 'book', 'conference', 'placement', 'nss', 'co_curricular', 'extra_curricular'], true)) {
        if (!in_array((string) ($_POST['exam_session'] ?? ''), exam_sessions(), true)) {
            $sessLabel = ($type === 'inst_pass_percentage') ? 'Exam Session' : 'Academic Session';
            $validationErrors[] = $sessLabel . ' is required: choose ' . implode(' or ', exam_sessions()) . '.';
        }
    }

    // Proof is mandatory, except when editing a record that already has one on file.
    $proofRequired = true;
    $proofEditId   = (int) input('edit_id');
    if ($proofEditId > 0) {
        try {
            $stmt = db()->prepare("SELECT * FROM `{$types[$type]['table']}` WHERE id = ?");
            $stmt->execute([$proofEditId]);
            $proofRow = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
            $proofRequired = empty($proofRow['proof_file']) && empty($proofRow['proofs']);
            if ($type === 'value_added' && !empty($proofRow['report_link'])) {
                $proofRequired = false; // Historical records with an existing web link do not force file re-upload
            }
        } catch (Throwable $e) {
            // fall back to requiring a proof
        }
    }

    $patentCoAuthors = [];
    $patentSavedAttachments = [];
    if ($type === 'patent') {
        require_once __DIR__ . '/inc/patent_handler.php';
        $patentCoAuthors = patent_parse_coauthors_input($_POST['co_authors'] ?? []);
        $_POST['co_authors'] = !empty($patentCoAuthors) ? implode(', ', $patentCoAuthors) : null;

        $keepIds = array_map('intval', (array)($_POST['keep_attachments'] ?? []));
        $patentFiles = $_FILES['patent_files'] ?? null;
        $patentDocTypes = (array)($_POST['patent_doc_types'] ?? []);
        [$patentAttOk, $patentAttErr, $patentSavedAttachments] = patent_process_attachments(
            $proofEditId,
            $patentFiles,
            $patentDocTypes,
            $keepIds,
            $proofRequired
        );
        if (!$patentAttOk) {
            $validationErrors[] = $patentAttErr;
        }
        $proofStored = !empty($patentSavedAttachments) ? ($patentSavedAttachments[0]['file_path'] ?? null) : null;
        $proofError = null;
    } else {
        $proofLabel = match ($type) {
            'inst_research_centre' => 'Recognition Letter',
            'mou' => 'Upload MoU Copy',
            'inst_mou_interactions' => 'Report',
            default => 'Proof / Attachment',
        };
        [$proofStored, $proofError] = save_upload_proof($_FILES['proof'] ?? null, $proofRequired, $proofLabel);
        if ($proofError !== null) {
            $validationErrors[] = $proofError;
        }
    }

    if (!empty($validationErrors)) {
        flash('error', implode('<br>', $validationErrors));
        redirect('/upload.php?type=' . $type);
    }

    $table = $types[$type]['table'];
    $pdo   = db();

    try {
        $protected = ['id', 'created_by', 'status', 'approved_by', 'review_remark', 'created_at', 'updated_at'];
        $tableColumns = $pdo->query("SHOW COLUMNS FROM `$table`")->fetchAll(PDO::FETCH_COLUMN);
        $allowed      = array_diff($tableColumns, $protected);

    $fields = [];
    $values = [];
    $placeholders = [];

    $editId = (int) input('edit_id');
    if ($editId > 0) {
        [$canEdit, $errMsg, $existingRec] = can_edit_record($type, $editId, $user);
        if (!$canEdit) {
            flash('error', $errMsg);
            redirect('/upload.php?type=' . $type . '&edit_id=' . $editId);
        }
        if (em_record_is_locked($user['role'], $existingRec['created_at'] ?? null, $existingRec['academic_year'] ?? $activeYear)) {
            flash('error', 'Executive Meeting 1 has ended and is no longer editable.');
            redirect('/upload.php?type=' . $type . '&edit_id=' . $editId);
        }

        $setPairs = [];
        $updateValues = [];
        $oldValues = [];
        $newValues = [];

        // A book keeps the Academic Session it was recorded in, as it keeps its year.
        if ($type === 'book' && !empty($existingRec['academic_session'])) {
            unset($_POST['academic_session']);
        }

        foreach ($_POST as $k => $v) {
            if (!in_array($k, $allowed, true) || $v === '') continue;
            if (($existingRec[$k] ?? null) != $v) {
                $oldValues[$k] = $existingRec[$k] ?? null;
                $newValues[$k] = $v;
            }
            $setPairs[] = "`$k` = ?";
            $updateValues[] = $v;
        }
        // Switching an NPTEL between Faculty and Student clears the other side's reference.
        if ($type === 'nptel') {
            foreach (['participant_user_id', 'reg_no'] as $col) {
                if (in_array($col, $allowed, true) && ($_POST[$col] ?? '') === '') {
                    $setPairs[] = "`$col` = NULL";
                }
            }
        }
        // Changing an event's mode clears the location fields it no longer uses.
        if (is_event_type($type)) {
            foreach (array_keys(event_mode_location_fields()) as $col) {
                if (in_array($col, $allowed, true) && ($_POST[$col] ?? '') === '') {
                    $setPairs[] = "`$col` = NULL";
                    if (($existingRec[$col] ?? null) !== null) {
                        $oldValues[$col] = $existingRec[$col];
                        $newValues[$col] = null;
                    }
                }
            }
        }
        // A journal or book edited down to no DOI, ISBN key or co-authors drops the old ones.
        if (in_array($type, ['journal', 'book'], true)) {
            foreach (['doi', 'doi_key', 'isbn_key', 'co_authors'] as $col) {
                if (in_array($col, $allowed, true) && ($_POST[$col] ?? '') === '') {
                    $setPairs[] = "`$col` = NULL";
                    if (($existingRec[$col] ?? null) !== null) {
                        $oldValues[$col] = $existingRec[$col];
                        $newValues[$col] = null;
                    }
                }
            }
        }
        if ($proofStored !== null && in_array('proof_file', $tableColumns, true)) {
            $setPairs[] = "`proof_file` = ?";
            $updateValues[] = $proofStored;
            $newValues['proof_file'] = $proofStored;
        }
        if ($proofStored !== null && in_array('event_report_file', $tableColumns, true)) {
            $setPairs[] = "`event_report_file` = ?";
            $updateValues[] = $proofStored;
            $newValues['event_report_file'] = $proofStored;
        }
        $setPairs[] = "`status` = ?";
        $updateValues[] = 'Resubmitted';
        $setPairs[] = "`review_remark` = ?";
        $updateValues[] = 'Corrected and resubmitted by Coordinator ' . ($user['name'] ?? '');
        $setPairs[] = "`updated_at` = NOW()";

        try {
            $sql = "UPDATE `$table` SET " . implode(', ', $setPairs) . " WHERE id = ?";
            $updateValues[] = $editId;
            $pdo->beginTransaction();
            $pdo->prepare($sql)->execute($updateValues);
            if (publication_authors_ready($type)) {
                publication_save_authors($type, $editId, $pubAuthors);
            }
            if ($type === 'patent') {
                patent_save_coauthors($editId, $patentCoAuthors, $pdo);
            }
            $pdo->commit();

            if (in_array($type, ['co_curricular', 'extra_curricular', 'student_achievement'], true)) {
                $pdo->prepare("DELETE FROM student_achievement_team_members WHERE achievement_id = ?")->execute([$editId]);
                if (!empty($cleanMembers)) {
                    $insMemStmt = $pdo->prepare("INSERT INTO student_achievement_team_members (achievement_id, reg_no, student_name, department) VALUES (?, ?, ?, ?)");
                    foreach ($cleanMembers as $cm) {
                        $insMemStmt->execute([$editId, $cm['reg_no'], $cm['name'], $cm['department'] ?: null]);
                    }
                }
            }

            edit_request_complete($editId, $type, (int)$user['id'], $oldValues, $newValues);

            record_workflow_audit(
                $type,
                $editId,
                'COORDINATOR_RESUBMITTED',
                $user,
                $existingRec['status'] ?? 'Unlocked for Edit',
                'Resubmitted',
                'Coordinator resubmitted corrected record',
                ['old_values' => $oldValues, 'new_values' => $newValues],
                $existingRec['department'] ?? ($user['department'] ?? null),
                $existingRec['academic_year'] ?? $activeYear
            );

            require_once __DIR__ . '/models/Target.php';
            sync_target_achieved_for_type($type);

            flash('success', $types[$type]['label'] . ' corrected and resubmitted for HoD review.');
            redirect('/approvals.php');
        } catch (\PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('upload.php update failed: ' . $e->getMessage());
            flash('error', 'Failed to update record.');
            redirect('/upload.php?type=' . $type . '&edit_id=' . $editId);
        }
    }

    if (!record_requires_approval($type)) {
        $initialStatus = 'Submitted';
    } elseif (in_array($user['role'], ['Coordinator', 'HoD', 'Admin'], true)) {
        $initialStatus = 'Approved';
    } else {
        $initialStatus = 'Submitted';
    }
    $fields[] = 'created_by'; $values[] = $user['id']; $placeholders[] = '?';
    $fields[] = 'status';     $values[] = $initialStatus; $placeholders[] = '?';
    if (in_array('academic_year', $tableColumns, true)) {
        $fields[] = 'academic_year'; $values[] = $targetYear; $placeholders[] = '?';
    }
    if (in_array('created_at', $tableColumns, true)) {
        $fields[] = 'created_at';
        $values[] = date('Y-m-d H:i:s');
        $placeholders[] = '?';
    }

        if (!in_array($type, ['nptel', 'journal', 'book', 'conference'], true) && !user_can_choose_department($user) && !empty($user['department'])) {
            $_POST['department'] = $user['department'];
        }

    foreach ($_POST as $k => $v) {
        if (!in_array($k, $allowed, true) || $v === '' || $k === 'academic_year') continue;
        $fields[] = $k;
        $values[] = $v;
        $placeholders[] = '?';
    }

        if (in_array('department', $allowed, true) && !in_array('department', $fields, true) && !empty($user['department'])) {
            $fields[] = 'department';
            $values[] = $user['department'];
            $placeholders[] = '?';
        }

        if ($proofStored !== null && in_array('proof_file', $tableColumns, true)) {
            $fields[] = 'proof_file'; $values[] = $proofStored; $placeholders[] = '?';
        }
        if ($proofStored !== null && in_array('event_report_file', $tableColumns, true)) {
            $fields[] = 'event_report_file'; $values[] = $proofStored; $placeholders[] = '?';
        }
        if ($proofStored !== null && in_array('proofs', $tableColumns, true) && !in_array('proofs', $fields, true)) {
            $fields[] = 'proofs'; $values[] = json_encode([$proofStored]); $placeholders[] = '?';
        }
        $quotedFields = array_map(fn($f) => '`' . str_replace('`', '``', $f) . '`', $fields);
        $sql = "INSERT INTO `$table` (" . implode(', ', $quotedFields) . ") VALUES (" . implode(', ', $placeholders) . ")";
        $pdo->beginTransaction();
        $pdo->prepare($sql)->execute($values);
        $newRecordId = (int)$pdo->lastInsertId();
        // One publication row; each of its faculty authors linked to it.
        if (publication_authors_ready($type)) {
            publication_save_authors($type, $newRecordId, $pubAuthors);
        }
        if ($type === 'patent') {
            patent_save_coauthors($newRecordId, $patentCoAuthors, $pdo);
            if (!empty($patentSavedAttachments)) {
                patent_persist_attachments($newRecordId, $patentSavedAttachments, $pdo);
            }
        }
        $pdo->commit();

        if (in_array($type, ['co_curricular', 'extra_curricular', 'student_achievement'], true) && !empty($cleanMembers)) {
            $insMemStmt = $pdo->prepare("INSERT INTO student_achievement_team_members (achievement_id, reg_no, student_name, department) VALUES (?, ?, ?, ?)");
            foreach ($cleanMembers as $cm) {
                $insMemStmt->execute([$newRecordId, $cm['reg_no'], $cm['name'], $cm['department'] ?: null]);
            }
        }

        if ($initialStatus === 'Submitted') {
            record_workflow_audit(
                $type,
                $newRecordId,
                'FACULTY_SUBMITTED',
                $user,
                null,
                'Submitted',
                'Faculty submitted record for Coordinator verification',
                null,
                $user['department'] ?? null,
                $activeYear
            );
        }

        // An upload that lands Approved refreshes any target it feeds.
        if ($initialStatus === 'Approved' || !record_requires_approval($type)) {
            require_once __DIR__ . '/models/Target.php';
            sync_target_achieved_for_type($type);
        }

        $where = $initialStatus === 'Approved' ? 'recorded' : 'submitted for review';
        flash('success', $types[$type]['label'] . ' ' . $where . '.');
        $_SESSION['submitted_draft_type'] = $type;
    } catch (\PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ($proofStored !== null) {
            @unlink(rtrim(UPLOAD_DIR, '/\\') . '/' . $proofStored);
            @unlink(rtrim(UPLOAD_DIR, '/\\') . '/proofs/' . $proofStored);
        }
        error_log('upload.php insert failed: ' . $e->getMessage());
        $err = 'Sorry, that record could not be saved. Please check the fields and try again.';
        if (defined('APP_DEBUG') && APP_DEBUG) {
            $err .= ' [' . $e->getMessage() . ']';
        }
        flash('error', $err);
        redirect('/upload.php?type=' . $type);
    }

    $resolved = resolve_upload_section(null, $type);
    $secId = $resolved['section']['id'];
    if ($nav === 'next') {
        $nextSec = upload_section_next($secId);
        if ($nextSec) {
            redirect('/upload.php?section=' . $nextSec['id'] . '&type=' . $nextSec['default_type']);
        }
    }
    redirect('/upload.php?section=' . $secId . '&type=' . $type);   
}

$effectiveYear = $uploadFlow ? $uploadFlow['year'] : $activeYear;
$myRecords = my_records($user['id']);
$submittedDraftType = $_SESSION['submitted_draft_type'] ?? null;
unset($_SESSION['submitted_draft_type']);

$userRole = $user['role'] ?? 'Faculty';
$reqSection = trim((string)($_GET['section'] ?? ($_GET['metric'] ?? ($_GET['metric_key'] ?? ($_GET['id'] ?? '')))));
$reqType    = trim((string)($_GET['type'] ?? ''));

// Dynamically register active generic metrics into $types map
$allActiveSections = upload_approved_sections($userRole);
foreach ($allActiveSections as $sSec) {
    if (($sSec['metric_type'] ?? '') === 'generic') {
        $dt = $sSec['default_type'];
        if (!isset($types[$dt])) {
            $types[$dt] = [
                'label'             => $sSec['title'],
                'table'             => 'generic_metric_records',
                'requires_approval' => false,
                'metric_type'       => 'generic',
            ];
        }
    }
}

$resolvedSectionData = resolve_upload_section($reqSection ?: null, $reqType ?: null, $userRole);
$activeSection       = $resolvedSectionData['section'];
$selectedType        = $resolvedSectionData['type'];
if (!isset($types[$selectedType])) {
    $selectedType = $activeSection['default_type'];
}
if (!isset($types[$selectedType]) && ($activeSection['metric_type'] ?? '') === 'generic') {
    $types[$selectedType] = [
        'label'             => $activeSection['title'],
        'table'             => 'generic_metric_records',
        'requires_approval' => false,
        'metric_type'       => 'generic',
    ];
}

$editId = (int) input('edit_id', (int)($_GET['edit_id'] ?? $_GET['edit'] ?? 0));
$editRecord = null;
$activeEditRequest = null;
if ($editId > 0 && isset($types[$selectedType])) {
    if (function_exists('can_edit_record')) {
        [$canEdit, $errMsg, $editRecord] = can_edit_record($selectedType, $editId, $user);
        if (!$canEdit) {
            flash('error', $errMsg);
            redirect('/approvals.php');
        }
        $stmt = db()->prepare("SELECT * FROM edit_requests WHERE record_id = ? AND record_type = ? ORDER BY id DESC LIMIT 1");
        $stmt->execute([$editId, $selectedType]);
        $activeEditRequest = $stmt->fetch(PDO::FETCH_ASSOC);
    } else {
        $table = $types[$selectedType]['table'];
        $stmt = db()->prepare("SELECT * FROM `{$table}` WHERE id = ?");
        $stmt->execute([$editId]);
        $editRecord = $stmt->fetch(PDO::FETCH_ASSOC);
    }
    if ($editRecord && !empty($editRecord['academic_year'])) {
        $effectiveYear = $editRecord['academic_year'];
    }
    // Older NPTEL rows spell grades loosely; match them to the dropdown.
    if ($editRecord && $selectedType === 'nptel') {
        $editRecord['grade'] = nptel_grade_normalize($editRecord['grade'] ?? '') ?? '';
    }
    // Journal / book authors and publication date back into their selects.
    if ($editRecord && in_array($selectedType, ['journal', 'book'], true)) {
        $editRecord += publication_edit_values($selectedType, $editRecord);
    }
    if ($editRecord && $selectedType === 'conference') {
        if (empty($editRecord['main_author_id']) && !empty($editRecord['faculty_name'])) {
            foreach (publication_main_author_options($user) as $ma) {
                if (trim($ma['name']) === trim((string)$editRecord['faculty_name'])) {
                    $editRecord['main_author_id'] = (string) $ma['id'];
                    break;
                }
            }
        }
        if (empty($editRecord['publication_year']) && !empty($editRecord['conference_date'])) {
            if (preg_match('/(?:19|20)\d{2}/', $editRecord['conference_date'], $ym)) {
                $editRecord['publication_year'] = $ym[0];
            }
        }
    }
    // University Pass Percentage child rows
    if ($editRecord && $selectedType === 'inst_pass_percentage') {
        $cStmt = db()->prepare("SELECT * FROM inst_pass_percentage_rows WHERE pass_percentage_id = ? ORDER BY sort_order ASC, id ASC");
        $cStmt->execute([(int) $editRecord['id']]);
        $editRecord['rows'] = $cStmt->fetchAll(PDO::FETCH_ASSOC);
    }
}

$prevSec   = upload_section_prev($activeSection['id']);
$nextSec   = upload_section_next($activeSection['id']);
$isLast    = ($nextSec === null);
$nextType  = $nextSec ? $nextSec['default_type'] : null;
$prevType  = $prevSec ? $prevSec['default_type'] : null;

/**
 * Render department input: locked readonly for Faculty (preserving their department),
 * and selectable for other authorized roles (Admin, etc.).
 */
if (!function_exists('render_dept_field')) {
function render_dept_field(array $user, array $departments, string $label = 'Department', bool $required = false): void
{
    $req = $required ? ' <span class="req">*</span>' : '';
    echo '<div class="field"><label>' . e($label) . $req . '</label>';
    if ($user['role'] === 'Faculty' && !empty($user['department'])) {
        echo '<input class="input" type="text" value="' . e($user['department']) . '" readonly style="background:var(--bg-subtle, #f3f4f6); cursor:not-allowed;">';
        echo '<input type="hidden" name="department" value="' . e($user['department']) . '">';
    } else {
        echo '<select class="select" name="department"' . ($required ? ' required' : '') . '>';
        foreach ($departments as $d) {
            $sel = ($user['department'] === $d['name']) ? ' selected' : '';
            echo '<option value="' . e($d['name']) . '"' . $sel . '>' . e($d['name']) . '</option>';
        }
        echo '</select>';
    }
    echo '</div>';
}
}

function render_exam_session_field(string $academicYear, ?string $label = null): void
{
    global $selectedType, $editRecord;
    if ($label === null) {
        $label = ($selectedType === 'inst_pass_percentage') ? 'Exam Session' : 'Academic Session';
    }
    $currSess = $editRecord['exam_session'] ?? $editRecord['academic_session'] ?? exam_session_current();
    echo '<div class="field"><label>' . e($label) . ' <span class="req">*</span></label>';
    echo '<select class="select" name="exam_session" required>';
    foreach (exam_sessions() as $s) {
        $sel = $s === $currSess ? ' selected' : '';
        echo '<option value="' . e($s) . '"' . $sel . '>' . e(exam_session_label($s, $academicYear)) . '</option>';
    }
    echo '</select></div>';
}

if (!function_exists('render_academic_session_field')) {
function render_academic_session_field(string $academicYear, ?string $currentVal = null): void
{
    $currSess = $currentVal ?: $academicYear;
    echo '<div class="field"><label for="academic_session">Academic Session <span class="req">*</span></label>';
    echo '<select class="select" id="academic_session" name="academic_session" required>';
    $ayList = academic_years();
    if (!empty($currSess) && !in_array($currSess, $ayList, true)) {
        echo '<option value="' . e($currSess) . '" selected>' . e($currSess) . '</option>';
    }
    foreach ($ayList as $ay) {
        $sel = ($ay === $currSess) ? ' selected' : '';
        echo '<option value="' . e($ay) . '"' . $sel . '>' . e($ay) . '</option>';
    }
    echo '</select></div>';
}
}

/**
 * Journal / Book author fields: Main Author, their department, Academic Year,
 * $afterYear (Book: its Academic Session), Number of Co-Authors, Main Author
 * Position and a name + position pair per co-author. Every author is picked
 * from the faculty list; the script below shows the pairs in use.
 */
function render_publication_author_fields(array $user, string $activeYear, string $noun, string $afterYear = ''): void
{
    $main  = publication_main_author_options($user);
    $co    = publication_coauthor_options();
    $maxCo = publication_max_coauthors();
    // Every position up to the largest team; the script disables the ones
    // beyond the chosen number of authors.
    $positions = function (string $name, bool $required = false) use ($maxCo): string {
        $html = '<select class="select js-pub-pos" name="' . e($name) . '"' . ($required ? ' required' : '') . '><option value="" disabled selected>Select position</option>';
        for ($p = 1; $p <= $maxCo + 1; $p++) {
            $html .= '<option value="' . $p . '">' . e(publication_position_label($p)) . '</option>';
        }
        return $html . '</select>';
    };
    ?>
        <div class="field"><label>Main Author <span class="req">*</span> <span class="card-sub">— from the faculty list</span></label>
          <select class="select js-pub-author" name="main_author_id" id="pubMainAuthor" required>
            <?php if (count($main) !== 1): ?><option value="" disabled selected>Select faculty</option><?php endif; ?>
            <?php foreach ($main as $f): ?>
              <option value="<?= (int) $f['id'] ?>" data-dept="<?= e($f['department'] ?? '') ?>"><?= e($f['name'] . ' — ' . ($f['department'] ?: 'No dept')) ?></option>
            <?php endforeach; ?>
          </select></div>
        <div class="field"><label>Department <span class="card-sub">— the Main Author's</span></label>
          <input class="input" id="pubMainDept" name="department" readonly tabindex="-1" style="background:var(--bg-subtle, #f3f4f6); cursor:not-allowed;"></div>
        <?php render_academic_year_field(); ?>
        <?= $afterYear ?>
        <div class="field"><label>Number of Co-Authors <span class="req">*</span> <span class="card-sub">— MSEC faculty besides the Main Author</span></label>
          <select class="select" name="co_author_count" id="pubCoCount" required>
            <?php for ($n = 0; $n <= $maxCo; $n++): ?><option value="<?= $n ?>"><?= $n ?></option><?php endfor; ?>
          </select></div>
        <div class="field"><label>Main Author Position <span class="req">*</span> <span class="card-sub">— order on the <?= e($noun) ?></span></label>
          <?= $positions('main_author_position', true) ?></div>
        <div class="field" style="align-self:end"><div class="card-sub" style="padding-bottom:10px">Total authors: <strong id="pubTotalAuthors">1</strong></div></div>
        <?php for ($i = 1; $i <= $maxCo; $i++): ?>
          <div class="field" data-co-row="<?= $i ?>" style="display:none"><label>Co-Author Name <?= $i ?> <span class="req">*</span></label>
            <select class="select js-pub-author" name="co_author_id_<?= $i ?>">
              <option value="" disabled selected>Select faculty</option>
              <?php foreach ($co as $f): ?>
                <option value="<?= (int) $f['id'] ?>"><?= e($f['name'] . ' — ' . ($f['department'] ?: 'No dept')) ?></option>
              <?php endforeach; ?>
            </select></div>
          <div class="field" data-co-row="<?= $i ?>" style="display:none"><label>Co-Author Position <?= $i ?> <span class="req">*</span></label>
            <?= $positions('co_author_pos_' . $i) ?></div>
        <?php endfor; ?>
        <div id="pubAuthorMsg" role="alert" style="grid-column:span 2; display:none; color:var(--danger, #DC2626); font-size:12.5px; margin:-4px 0 12px"></div>
    <?php
}

// Month and Year of Publication selects (pub_month / pub_year), stored as MM/YYYY.
function render_publication_date_fields(): void
{
    $months = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
    ?>
        <div class="field"><label>Month of Publication <span class="req">*</span></label>
          <select class="select" name="pub_month" required>
            <option value="" disabled selected>Select month</option>
            <?php foreach ($months as $mi => $mn): ?><option value="<?= $mi + 1 ?>"><?= e($mn) ?></option><?php endforeach; ?>
          </select></div>
        <div class="field"><label>Year of Publication <span class="req">*</span></label>
          <select class="select" name="pub_year" required>
            <option value="" disabled selected>Select year</option>
            <?php foreach (publication_years() as $y): ?><option value="<?= $y ?>"><?= $y ?></option><?php endforeach; ?>
          </select></div>
    <?php
}

function render_proof_field(?array $editRecord = null, bool $required = true, $attConfigOrLabel = null): void
{
    $attConfig = is_array($attConfigOrLabel) ? $attConfigOrLabel : null;
    $customLabel = is_string($attConfigOrLabel) ? $attConfigOrLabel : null;

    // Resolve attachment config if not passed
    if ($attConfig === null) {
        if (!empty($GLOBALS['activeSection']['attachment_config'])) {
            $attConfig = $GLOBALS['activeSection']['attachment_config'];
        } elseif (!empty($GLOBALS['activeSection']['id'])) {
            require_once __DIR__ . '/inc/metric_studio.php';
            $foundM = metric_studio_find($GLOBALS['activeSection']['id']);
            if ($foundM && !empty($foundM['attachment_config_parsed'])) {
                $attConfig = $foundM['attachment_config_parsed'];
            }
        }
    }

    global $selectedType;
    $isPaper      = in_array($selectedType, ['journal', 'conference'], true);
    $isCert       = in_array($selectedType, ['fdp'], true);
    $isInterInst  = in_array($selectedType, ['inst_inter_inst_within', 'inst_inter_inst_outside', 'inst_inter_inst_awards'], true) || (($GLOBALS['activeSection']['id'] ?? '') === 'inter_institute');
    $isValueAdded = ($selectedType === 'value_added') || (($GLOBALS['activeSection']['id'] ?? '') === 'value_added');
    $isSociety    = ($selectedType === 'inst_society_memberships') || (($GLOBALS['activeSection']['id'] ?? '') === 'society_memberships');
    $isSports     = in_array($selectedType, ['inst_sports', 'inst_sports_state', 'inst_sports_national'], true);
    $defaultLabel = $customLabel ?: ($isPaper ? 'Paper Copy' : ($isCert ? 'Upload Certificate' : ($isInterInst || $isSociety || $isSports ? 'Certificate' : ($isValueAdded ? 'Event Report' : 'Proof / Attachment'))));
    $label        = (!empty($attConfig['label']) && $attConfig['label'] !== 'Proof / Attachment') ? $attConfig['label'] : $defaultLabel;
    $isMandatory  = isset($attConfig['required']) ? (bool)$attConfig['required'] : $required;
    $maxMb        = !empty($attConfig['max_file_mb']) ? (int)$attConfig['max_file_mb'] : 2;
    $allowedTypes = !empty($attConfig['allowed_types']) ? $attConfig['allowed_types'] : ($isSports || $label === 'Certificate' ? ['pdf', 'jpg', 'jpeg', 'png'] : ['pdf']);
    $helpText     = $isPaper ? ('PDF document strictly ' . $maxMb . ' MB or less.') : (!empty($attConfig['help_text']) ? $attConfig['help_text'] : (strtoupper(implode(', ', $allowedTypes)) . ' document strictly ' . $maxMb . ' MB or less.'));

    $hasProof = $editRecord && (!empty($editRecord['proof_file']) || !empty($editRecord['proofs']));
    $hasReportLink = $isValueAdded && $editRecord && !empty($editRecord['report_link']);
    $existingProofFile = $editRecord['proof_file'] ?? ($editRecord['proofs'][0] ?? null);
    $needed   = $isMandatory && !$hasProof && !$hasReportLink;

    // MIME / Extension accept attribute
    $acceptParts = [];
    foreach ($allowedTypes as $ext) {
        $ext = strtolower(trim($ext));
        if ($ext === 'pdf') {
            $acceptParts[] = 'application/pdf';
            $acceptParts[] = '.pdf';
        } else {
            $acceptParts[] = '.' . $ext;
        }
    }
    $acceptAttr = ($isSports || $label === 'Certificate') ? 'application/pdf,image/jpeg,image/png,.pdf,.jpg,.jpeg,.png' : implode(',', array_unique($acceptParts));
    $formatsBadge = strtoupper(implode(', ', $allowedTypes));

    echo '<div class="field atts-proof-container" style="grid-column: 1 / -1; margin-top:8px;" data-max-bytes="' . ($maxMb * 1024 * 1024) . '" data-max-mb="' . $maxMb . '" data-allowed="' . e(strtolower(implode(',', $allowedTypes))) . '">';
    echo '<label style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; margin-bottom:6px;">';
    echo '  <span style="font-size:13px; font-weight:700; color:#131D3B;">' . e($label) . ($needed ? ' <span class="req" style="color:#DC2626;">*</span>' : '') . '</span>';
    echo '  <span class="card-sub" style="font-size:11.5px; color:#64748B;">' . e($formatsBadge) . ' strictly ' . $maxMb . ' MB or less</span>';
    echo '</label>';

    // Existing proof badge if editing
    if ($hasProof && !empty($existingProofFile)) {
        echo '<div style="background:#F0FDF4; border:1px solid #BBF7D0; border-radius:8px; padding:10px 14px; margin-bottom:10px; display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:8px;">';
        echo '  <div style="display:flex; align-items:center; gap:8px;">';
        echo '    <span style="color:#16A34A; display:inline-flex;">' . icon('file-text', 16) . '</span>';
        echo '    <span style="font-size:12.5px; color:#15803D; font-weight:600;">' . ($isPaper ? 'Current Paper Copy:' : ($isCert ? 'Current Certificate:' : ($isInterInst || $isSociety || $isSports ? 'Current Certificate:' : ($isValueAdded ? 'Current Event Report:' : 'Current Attachment:')))) . '</span>';
        echo '    <code style="font-size:11.5px; background:#DCFCE7; color:#166534; padding:2px 6px; border-radius:4px; font-family:monospace;">' . e($existingProofFile) . '</code>';
        echo '  </div>';
        echo '  <div style="display:flex; align-items:center; gap:8px;">';
        echo '    <a href="' . e(url('view-proof.php?file=' . urlencode($existingProofFile))) . '" target="_blank" class="btn btn-sm btn-outline" style="font-size:11.5px; border-color:#86EFAC; color:#15803D; background:#FFFFFF;">' . icon('external-link', 12) . ' View Document</a>';
        echo '    <span style="font-size:11px; color:#64748B;">(Leave empty to retain this file)</span>';
        echo '  </div>';
        echo '</div>';
    }

    // Historical Event Report Link notice if editing a record with report_link but no uploaded file
    if ($hasReportLink && empty($existingProofFile)) {
        echo '<div style="background:#EFF6FF; border:1px solid #BFDBFE; border-radius:8px; padding:10px 14px; margin-bottom:10px; display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:8px;">';
        echo '  <div style="display:flex; align-items:center; gap:8px;">';
        echo '    <span style="color:#2563EB; display:inline-flex;">' . icon('external-link', 16) . '</span>';
        echo '    <span style="font-size:12.5px; color:#1D4ED8; font-weight:600;">Historical Web Link to Event Report:</span>';
        echo '    <a href="' . e($editRecord['report_link']) . '" target="_blank" rel="noopener noreferrer" style="font-size:12px; color:#2563EB; text-decoration:underline; word-break:break-all;">' . e($editRecord['report_link']) . '</a>';
        echo '  </div>';
        echo '  <span style="font-size:11px; color:#64748B;">(Historical web link preserved &mdash; upload a PDF to attach report file)</span>';
        echo '</div>';
    }

    $isMulti      = !empty($attConfig['allow_multiple']) || ($attConfig['mode'] ?? '') === 'multiple';
    $inputName    = $isMulti ? 'proof[]' : 'proof';
    $multiAttr    = $isMulti ? ' multiple' : '';

    echo '<div class="atts-proof-dropzone" id="proofDropzone" style="border:2px dashed #CBD5E1; border-radius:10px; background:#F8FAFC; padding:14px 18px; transition:border-color 0.2s, background 0.2s; position:relative;">';
    echo '  <div style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:12px;">';
    echo '    <div style="display:flex; align-items:center; gap:12px; flex:1; min-width:240px;">';
    echo '      <div style="width:40px; height:40px; border-radius:8px; background:#FFF7ED; border:1px solid #FFEDD5; display:flex; align-items:center; justify-content:center; color:#FF4F01; flex-shrink:0;">';
    echo '        ' . icon('upload-cloud', 22);
    echo '      </div>';
    echo '      <div style="flex:1;">';
    echo '        <input class="input" type="file" name="' . $inputName . '" id="proofInput" accept="' . e($acceptAttr) . '"' . ($needed ? ' required' : '') . $multiAttr . ' style="font-size:12px; padding:6px 10px; border-radius:6px; background:#FFFFFF; width:100%;">';
    echo '        <div class="card-sub" style="font-size:11px; color:#64748B; margin-top:4px;">' . e($helpText) . '</div>';
    echo '      </div>';
    echo '    </div>';
    echo '    <div id="proofSelectedInfo" style="display:none; align-items:center; gap:10px; background:#EFF6FF; border:1px solid #BFDBFE; border-radius:8px; padding:6px 12px;">';
    echo '      <div style="font-size:12px; color:#1E40AF;">';
    echo '        <strong id="proofSelectedName">file.pdf</strong> (<span id="proofSelectedSize">0 KB</span>)';
    echo '      </div>';
    echo '      <button type="button" id="proofRemoveBtn" class="btn btn-ghost btn-sm" style="color:#DC2626; padding:0 6px; height:24px; font-size:11px;" title="' . ($isPaper ? 'Clear selected paper' : ($isCert ? 'Clear selected certificate' : 'Clear selected file')) . '">&times; Remove</button>';
    echo '    </div>';
    echo '  </div>';
    echo '  <div id="proofSizeError" style="color:#DC2626; background:#FEF2F2; border:1px solid #FCA5A5; border-radius:6px; padding:8px 12px; font-size:12px; font-weight:600; margin-top:8px; display:none;"></div>';
    echo '</div>';
    echo '</div>';
}


// Event Mode plus the location fields each mode needs. The fields are only
// hidden when the mode changes, never cleared, so switching back keeps them.
function render_event_mode_fields(): void
{
    echo '<div class="field"><label>Event Mode <span class="req">*</span></label>';
    echo '<select class="select js-event-mode" name="mode" required>';
    echo '<option value="" disabled selected>Select Online, Offline or Hybrid</option>';
    foreach (event_modes() as $m) {
        echo '<option value="' . e($m) . '">' . e($m) . '</option>';
    }
    echo '</select></div>';
    echo '<div class="field" data-event-mode-for="Offline Hybrid" style="display:none"><label>Venue <span class="req">*</span> <span class="card-sub">— physical location</span></label>'
        . '<input class="input" name="venue" maxlength="255" data-mode-required="1" placeholder="e.g. Seminar Hall, Block A"></div>';
    echo '<div class="field" data-event-mode-for="Online Hybrid" style="display:none"><label>Online Platform <span class="req">*</span> <span class="card-sub">— meeting platform</span></label>'
        . '<input class="input" name="online_platform" maxlength="150" data-mode-required="1" placeholder="e.g. Google Meet, Zoom, MS Teams"></div>';
    echo '<div class="field" data-event-mode-for="Online Hybrid" style="display:none"><label>Meeting Link <span class="card-sub">(if available)</span></label>'
        . '<input class="input" name="meeting_link" type="url" maxlength="500" placeholder="https://"></div>';
}

$pageTitle = 'Upload Data'; $breadcrumb = 'Upload Data';
require __DIR__ . '/inc/header.php';
?>

<div class="page-head">
  <div><h1>Upload Data</h1><div class="sub">Submit academic records for review</div></div>
</div>

<?php if ($uploadFlow): ?>
  <div class="card" style="margin-bottom:16px;background:linear-gradient(135deg, rgba(37,99,235,0.04), rgba(79,70,229,0.08));border-color:var(--border, #e2e8f0)">
    <div class="card-body" style="padding:12px 18px;display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:12px">
      <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap">
        <span class="badge badge-primary" style="font-size:13px;padding:6px 12px;display:inline-flex;align-items:center;gap:6px">
          <?= icon('calendar', 14) ?> Academic Year: <strong><?= e($uploadFlow['year']) ?></strong>
        </span>
        <?php if (!empty($uploadFlow['label'])): ?>
          <span class="badge badge-secondary" style="font-size:13px;padding:6px 12px;display:inline-flex;align-items:center;gap:6px">
            <?= icon($uploadFlow['icon'] ?? 'folder', 14) ?> Scope: <strong><?= e($uploadFlow['label']) ?></strong>
          </span>
        <?php endif; ?>
      </div>
      <div style="display:flex;align-items:center;gap:8px">
        <form method="post" action="<?= e(url('upload.php')) ?>" style="display:flex;align-items:center;gap:8px;margin:0">
          <?= csrf_field() ?>
          <input type="hidden" name="upload_flow_step" value="year">
          <input type="hidden" name="return_type" value="<?= e($selectedType) ?>">
          <label for="flowYear" style="font-size:12px;font-weight:600;color:var(--ink-muted,#64748b)">Academic Year</label>
          <select class="select" id="flowYear" name="academic_year" onchange="this.form.submit()" style="height:32px;font-size:12px;padding:0 28px 0 10px;border-radius:8px;width:auto">
            <?php foreach (academic_year_options($uploadFlow['year'] ?? $activeYear, true, 'asc') as $opt): ?>
              <option value="<?= e($opt['value']) ?>" <?= $opt['selected'] ? 'selected' : '' ?> <?= $opt['disabled'] ? 'disabled' : '' ?>>
                <?= e($opt['label']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </form>
      </div>
    </div>
  </div>
<?php endif; ?>
<?php
  $approvedSections = upload_approved_sections($userRole);
  $sectionsByGroup  = upload_sections_by_group($userRole);
  $prevSection      = upload_section_prev($activeSection['id'], $userRole);
  $nextSection      = upload_section_next($activeSection['id'], $userRole);
  $prevUrl          = $prevSection ? url('upload.php?section=' . $prevSection['id'] . '&type=' . $prevSection['default_type']) : '#';
  $nextUrl          = $nextSection ? url('upload.php?section=' . $nextSection['id'] . '&type=' . $nextSection['default_type']) : '#';
?>
<!-- Approved Top-Level Upload Navigation (Exactly 30 Approved Sections in Exact Order) -->
<div class="card atts-metric-nav-card">
  <div class="atts-targets-header">
    <div class="atts-targets-header-left">
      <span class="atts-targets-title">
        <?= icon('target', 14) ?> Institutional Academic Targets
      </span>
      <span class="badge badge-neutral"><?= count($approvedSections) ?> Sections</span>
      <span class="badge badge-primary"><?= e($activeSection['group']) ?></span>
    </div>
    <div class="atts-targets-header-right">
      <div class="atts-quick-jump-wrap">
        <label for="quickJumpSelect" class="atts-quick-jump-label">Quick Jump:</label>
        <select class="select atts-quick-jump-select" id="quickJumpSelect" onchange="if(this.value) window.location.href=this.value" aria-label="Quick Jump to Metric">
          <?php foreach ($sectionsByGroup as $grpName => $grpSecs): ?>
            <optgroup label="<?= e($grpName) ?>">
              <?php 
                $qjIdx = 1;
                foreach ($grpSecs as $s): 
                  $qjNum = (!empty($s['order']) && (int)$s['order'] > 0 && (int)$s['order'] < 100) ? (int)$s['order'] : $qjIdx;
                  $qjIdx++;
              ?>
                <option value="<?= e(url('upload.php?section=' . $s['id'] . '&type=' . $s['default_type'])) ?>" <?= ($activeSection['id'] === $s['id']) ? 'selected' : '' ?>>
                  <?= $qjNum ?>. <?= e($s['title']) ?>
                </option>
              <?php endforeach; ?>
            </optgroup>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="atts-nav-step-group" role="group" aria-label="Metric Navigation">
        <a href="<?= e($prevUrl) ?>"
           class="btn btn-sm btn-outline atts-nav-btn <?= !$prevSection ? 'disabled' : '' ?>"
           id="metricPrevBtn"
           title="<?= $prevSection ? 'Previous: ' . e($prevSection['order'] . '. ' . $prevSection['title']) : 'First metric reached' ?>"
           <?= !$prevSection ? 'aria-disabled="true" tabindex="-1"' : '' ?>>
          <?= icon('chevron-left', 14) ?> <span>Previous</span>
        </a>
        <a href="<?= e($nextUrl) ?>"
           class="btn btn-sm btn-outline atts-nav-btn <?= !$nextSection ? 'disabled' : '' ?>"
           id="metricNextBtn"
           title="<?= $nextSection ? 'Next: ' . e($nextSection['order'] . '. ' . $nextSection['title']) : 'Last metric reached' ?>"
           <?= !$nextSection ? 'aria-disabled="true" tabindex="-1"' : '' ?>>
          <span>Next</span> <?= icon('chevron-right', 14) ?>
        </a>
      </div>

      <div class="atts-nav-scroll-group" role="group" aria-label="Scroll metric tabs">
        <button type="button" class="btn btn-ghost btn-sm atts-scroll-btn" id="navScrollLeft" title="Scroll tabs left" aria-label="Scroll tabs left">
          <?= icon('chevron-left', 13) ?>
        </button>
        <button type="button" class="btn btn-ghost btn-sm atts-scroll-btn" id="navScrollRight" title="Scroll tabs right" aria-label="Scroll tabs right">
          <?= icon('chevron-right', 13) ?>
        </button>
      </div>
    </div>
  </div>

  <div class="atts-metric-nav-container js-category-nav-container" id="categoryNavContainer" role="tablist" aria-label="Institutional Academic Targets">
    <div class="atts-metric-nav-track" id="categoryNavTrack">
      <?php 
        $secTabIdx = 1;
        foreach ($approvedSections as $secId => $sec): 
          $isActive = ($activeSection['id'] === $sec['id']);
          $badgeNum = (!empty($sec['order']) && (int)$sec['order'] > 0 && (int)$sec['order'] < 100) ? (int)$sec['order'] : $secTabIdx;
          $secTabIdx++;
      ?>
        <a href="<?= e(url('upload.php?section=' . $sec['id'] . '&type=' . $sec['default_type'])) ?>"
           class="atts-metric-tab js-category-tab <?= $isActive ? 'active' : '' ?>"
           data-section="<?= e($sec['id']) ?>"
           role="tab"
           id="metric-tab-<?= e($sec['id']) ?>"
           aria-selected="<?= $isActive ? 'true' : 'false' ?>"
           title="<?= e($badgeNum . '. ' . $sec['title']) ?>">
          <span class="atts-metric-tab-badge"><?= $badgeNum ?></span>
          <span class="atts-metric-tab-title"><?= e($sec['title']) ?></span>
        </a>
      <?php endforeach; ?>
      <!-- Sliding active-tab indicator line -->
      <div class="atts-metric-indicator" id="categoryNavIndicator" aria-hidden="true"></div>
    </div>
  </div>
  <script>
  (function () {
    try {
      var c = document.getElementById('categoryNavContainer');
      var t = c ? c.querySelector('.atts-metric-tab.active') : null;
      var ind = document.getElementById('categoryNavIndicator');
      if (!c || !t) return;

      // Position active underline indicator immediately with no animation
      if (ind && t.offsetWidth > 0) {
        ind.style.left = t.offsetLeft + 'px';
        ind.style.width = t.offsetWidth + 'px';
      }

      // Restore saved scroll position or center active metric tab immediately before first paint
      var activeSec = '<?= e($activeSection['id']) ?>';
      var savedSec = sessionStorage.getItem('atts_active_section');
      var savedScroll = sessionStorage.getItem('atts_metric_scroll');

      if (savedSec === activeSec && savedScroll !== null) {
        c.scrollLeft = parseFloat(savedScroll);
      } else if (t.offsetLeft > 0) {
        var cWidth = c.clientWidth || (c.parentElement ? c.parentElement.clientWidth : 0);
        if (cWidth > 0) {
          var target = t.offsetLeft - (cWidth / 2) + (t.offsetWidth / 2);
          var max = Math.max(0, c.scrollWidth - cWidth);
          c.scrollLeft = Math.max(0, Math.min(target, max));
        }
      }
    } catch (e) {}
  })();
  </script>
</div>

<?php if (!empty($activeSection['subcategories'])): ?>
  <!-- Merged Subcategory Selector Bar -->
  <div class="card atts-subcategory-card">
    <div class="atts-subcategory-inner">
      <div class="atts-subcategory-controls">
        <span class="atts-subcategory-label">
          <?= icon('layers', 14) ?> Subcategory / Record Type:
        </span>
        <div class="atts-subcategory-pills" role="tablist" aria-label="Subcategory / Record Type">
          <?php foreach ($activeSection['subcategories'] as $subKey => $subLabel): 
            $isSubActive = ($selectedType === $subKey);
          ?>
            <a href="<?= e(url('upload.php?section=' . $activeSection['id'] . '&type=' . $subKey)) ?>"
               class="atts-subcat-pill <?= $isSubActive ? 'active' : '' ?>"
               role="tab"
               aria-selected="<?= $isSubActive ? 'true' : 'false' ?>">
              <?php if ($isSubActive): ?>
                <?= icon('check', 12) ?>
              <?php endif; ?>
              <span><?= e($subLabel) ?></span>
            </a>
          <?php endforeach; ?>
        </div>
      </div>
      <?php if (!empty($activeSection['description'])): ?>
        <div class="atts-subcategory-desc">
          <?= e($activeSection['description']) ?>
        </div>
      <?php endif; ?>
    </div>
  </div>
<?php endif; ?>

<script>
(function () {
  var container = document.getElementById('categoryNavContainer');
  var track     = document.getElementById('categoryNavTrack');
  var indicator = document.getElementById('categoryNavIndicator');
  var btnLeft   = document.getElementById('navScrollLeft');
  var btnRight  = document.getElementById('navScrollRight');
  if (!container || !indicator || !track) return;

  if (btnLeft) {
    btnLeft.addEventListener('click', function () {
      container.scrollBy({ left: -320, behavior: 'smooth' });
    });
  }
  if (btnRight) {
    btnRight.addEventListener('click', function () {
      container.scrollBy({ left: 320, behavior: 'smooth' });
    });
  }

  function getActiveTab() {
    return track.querySelector('.atts-metric-tab.active') ||
           track.querySelector('.atts-metric-tab');
  }

  function updateIndicator(activeElement, animate) {
    if (!activeElement || !indicator) return;

    var left = activeElement.offsetLeft;
    var width = activeElement.offsetWidth;

    if (animate) {
      indicator.classList.add('animated');
    } else {
      indicator.classList.remove('animated');
    }

    indicator.style.left = left + 'px';
    indicator.style.width = width + 'px';
  }

  function ensureActiveCategoryVisible(activeElement) {
    if (!activeElement || !container) return;

    var itemLeft = activeElement.offsetLeft;
    var itemWidth = activeElement.offsetWidth;
    var containerWidth = container.clientWidth;

    var targetScroll = itemLeft - (containerWidth / 2) + (itemWidth / 2);
    var maxScroll = Math.max(0, container.scrollWidth - containerWidth);
    targetScroll = Math.max(0, Math.min(targetScroll, maxScroll));

    // Instant positioning - NEVER smooth scroll from Metric 1 across all metrics
    container.scrollLeft = targetScroll;

    try {
      var secId = activeElement.getAttribute('data-section');
      if (secId) {
        sessionStorage.setItem('atts_active_section', secId);
        sessionStorage.setItem('atts_metric_scroll', targetScroll);
      }
    } catch (e) {}
  }

  var tabs = track.querySelectorAll('.atts-metric-tab');
  tabs.forEach(function (tab) {
    tab.addEventListener('click', function (e) {
      if (e.metaKey || e.ctrlKey || e.shiftKey || e.button !== 0) return;

      var secId = this.getAttribute('data-section');
      var itemLeft = this.offsetLeft;
      var itemWidth = this.offsetWidth;
      var containerWidth = container.clientWidth;
      var targetScroll = itemLeft - (containerWidth / 2) + (itemWidth / 2);
      var maxScroll = Math.max(0, container.scrollWidth - containerWidth);
      targetScroll = Math.max(0, Math.min(targetScroll, maxScroll));

      try {
        if (secId) {
          sessionStorage.setItem('atts_active_section', secId);
          sessionStorage.setItem('atts_metric_scroll', targetScroll);
        }
      } catch (err) {}

      tabs.forEach(function (t) {
        t.classList.remove('active');
        t.setAttribute('aria-selected', 'false');
      });
      this.classList.add('active');
      this.setAttribute('aria-selected', 'true');
      updateIndicator(this, false);
    });
  });

  // Quick Jump dropdown: sync sessionStorage on change
  var quickJump = document.getElementById('quickJumpSelect');
  if (quickJump) {
    quickJump.addEventListener('change', function () {
      if (this.value) {
        try {
          sessionStorage.removeItem('atts_active_section');
          sessionStorage.removeItem('atts_metric_scroll');
        } catch (e) {}
        window.location.href = this.value;
      }
    });
  }

  // Prev / Next buttons: clear sessionStorage so target recalculates cleanly
  var prevBtn = document.getElementById('metricPrevBtn');
  var nextBtn = document.getElementById('metricNextBtn');
  [prevBtn, nextBtn].forEach(function (btn) {
    if (btn) {
      btn.addEventListener('click', function () {
        try {
          sessionStorage.removeItem('atts_active_section');
          sessionStorage.removeItem('atts_metric_scroll');
        } catch (e) {}
      });
    }
  });

  function initNav() {
    var activeTab = getActiveTab();
    if (activeTab) {
      updateIndicator(activeTab, false);
      ensureActiveCategoryVisible(activeTab);
    }
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initNav);
  } else {
    initNav();
  }

  window.addEventListener('resize', function () {
    var activeTab = getActiveTab();
    if (activeTab) {
      updateIndicator(activeTab, false);
      ensureActiveCategoryVisible(activeTab);
    }
  }, { passive: true });
})();
</script>

<?php
  $isUploadLocked   = academic_year_is_locked($effectiveYear);
  $emStatus         = em_status($effectiveYear);
  $emBlockReason    = em_submission_block_reason($user['role'], $effectiveYear);
  $isRecordEmLocked = !empty($editRecord) && function_exists('em_record_is_locked') && em_record_is_locked($user['role'], $editRecord['created_at'] ?? null, $editRecord['academic_year'] ?? $effectiveYear);
  $isEmLocked       = ($user['role'] !== 'Admin') && ($isRecordEmLocked || ($editRecord ? false : ($emBlockReason !== null)));
  $isFormDisabled   = ($isUploadLocked || $isEmLocked) && ($user['role'] !== 'Admin');
?>
<?php if ($isUploadLocked): ?>
  <div style="background:#FEF2F2;border:1px solid #FECACA;border-left:4px solid #DC2626;color:#991B1B;padding:14px 18px;border-radius:10px;margin-bottom:20px;display:flex;align-items:center;gap:12px">
    <div style="width:36px;height:36px;border-radius:8px;background:#FEE2E2;display:flex;align-items:center;justify-content:center;flex-shrink:0;color:#DC2626">
      <?= icon('lock', 20) ?>
    </div>
    <div style="flex:1">
      <div style="font-weight:700;font-size:13px">Academic Year <?= e($activeYear) ?> Cycle is Locked</div>
      <div style="font-size:12px;color:#B91C1C;margin-top:2px">The Administrator has frozen submissions for this academic year cycle following an Executive Meeting. <?= $user['role'] === 'Admin' ? 'As an Admin, you retain upload authority.' : 'New submissions are frozen across all roles until unlocked by an Administrator.' ?></div>
    </div>
  </div>
<?php endif; ?>

<?php if ($isRecordEmLocked): ?>
  <div class="em-lock-banner" style="background:#FEF2F2;border:1px solid #FECACA;border-left:4px solid #DC2626;color:#991B1B;padding:14px 18px;border-radius:10px;margin-bottom:20px;display:flex;align-items:center;gap:12px">
    <div style="width:36px;height:36px;border-radius:8px;background:#FEE2E2;display:flex;align-items:center;justify-content:center;flex-shrink:0;color:#DC2626">
      <?= icon('lock', 20) ?>
    </div>
    <div style="flex:1">
      <div style="font-weight:700;font-size:13px;display:flex;align-items:center;gap:8px">
        Executive Meeting 1 Closed
        <span class="ay-pill locked" style="font-size:11px;padding:2px 8px;">EM1 Closed</span>
      </div>
      <div style="font-size:12px;color:#B91C1C;margin-top:2px">
        This record was submitted during Executive Meeting 1, which has ended and is now locked/read-only. Further edits are no longer permitted.
      </div>
    </div>
  </div>
<?php elseif ($emBlockReason && !$editRecord && $user['role'] !== 'Admin'): ?>
  <div class="em-lock-banner" style="background:#FEF2F2;border:1px solid #FECACA;border-left:4px solid #DC2626;color:#991B1B;padding:14px 18px;border-radius:10px;margin-bottom:20px;display:flex;align-items:center;gap:12px">
    <div style="width:36px;height:36px;border-radius:8px;background:#FEE2E2;display:flex;align-items:center;justify-content:center;flex-shrink:0;color:#DC2626">
      <?= icon('lock', 20) ?>
    </div>
    <div style="flex:1">
      <div style="font-weight:700;font-size:13px;display:flex;align-items:center;gap:8px">
        Executive Meeting 1 Closed
        <span class="ay-pill locked" style="font-size:11px;padding:2px 8px;">EM1 Closed</span>
        <?php if ($emStatus['em2_upcoming']): ?>
          <span class="ay-pill newer" style="font-size:11px;padding:2px 8px;">EM2 Upcoming</span>
        <?php endif; ?>
      </div>
      <div style="font-size:12px;color:#B91C1C;margin-top:2px">
        <?= e($emBlockReason) ?>
      </div>
    </div>
  </div>
<?php elseif ($emStatus['em2_active'] && !$editRecord): ?>
  <div class="em-active-banner" style="background:#F0FDF4;border:1px solid #BBF7D0;border-left:4px solid #16A34A;color:#166534;padding:12px 18px;border-radius:10px;margin-bottom:20px;display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap">
    <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap">
      <span class="ay-pill locked" style="font-size:11px;padding:2px 8px;">EM1 Closed</span>
      <span class="ay-pill active" style="font-size:11px;padding:2px 8px;">EM2 Active</span>
      <span style="font-weight:600;font-size:13px">Executive Meeting 1 has ended. Executive Meeting 2 is now active.</span>
    </div>
    <div style="font-size:12px;color:#15803D">
      EM2 in session until <?= date('d M Y', strtotime($emStatus['schedule']['em2_end'])) ?>
    </div>
  </div>
<?php endif; ?>

<?php 
  $supportsBulk = in_array($selectedType, ['internship', 'summer_training'], true);
  $requestedMode = $_GET['mode'] ?? 'individual';
  $isBulkMode = $supportsBulk && empty($editRecord) && ($requestedMode === 'bulk');
?>

<style>
.btn-mode-toggle {
  background: transparent;
  border: none;
  color: #475569;
  font-weight: 600;
  font-size: 13px;
  padding: 7px 18px;
  border-radius: 8px;
  cursor: pointer;
  display: inline-flex;
  align-items: center;
  gap: 7px;
  transition: all 0.18s ease;
}
.btn-mode-toggle:hover {
  color: #0F172A;
  background: rgba(255, 255, 255, 0.65);
}
.btn-mode-toggle.active {
  background: #FFFFFF;
  color: #131D3B;
  box-shadow: 0 1px 4px rgba(0, 0, 0, 0.1);
  font-weight: 700;
}
.btn-mode-toggle.active svg {
  stroke: #FF4F01;
}
</style>

<?php if ($supportsBulk && empty($editRecord)): ?>
<!-- Upload Mode Switcher Segmented Bar -->
<div class="atts-upload-mode-bar" style="margin-bottom:20px; display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:12px; background:#FFFFFF; border:1px solid #E2E8F0; padding:10px 16px; border-radius:12px; box-shadow:0 1px 3px rgba(0,0,0,0.04);">
  <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
    <span style="font-size:12px; font-weight:700; text-transform:uppercase; letter-spacing:0.04em; color:#64748B;">Upload Method:</span>
    <div style="display:inline-flex; background:#F1F5F9; padding:3px; border-radius:10px; gap:4px;">
      <button type="button" id="tabBtnIndividual" class="btn-mode-toggle <?= !$isBulkMode ? 'active' : '' ?>" onclick="switchUploadMode('individual')">
        <?= icon('user', 14) ?> Individual Student Entry
      </button>
      <button type="button" id="tabBtnBulk" class="btn-mode-toggle <?= $isBulkMode ? 'active' : '' ?>" onclick="switchUploadMode('bulk')">
        <?= icon('upload', 14) ?> SmartBulk Excel Import
      </button>
    </div>
  </div>
  <div style="font-size:12.5px; color:#64748B;">
    <span id="modeDescriptionText">
      <?= $isBulkMode ? 'Batch import multiple students via verified Excel spreadsheet (.xlsx) &amp; companion PDF certificates.' : 'Submit or edit an individual student record with live validation and proof attachment.' ?>
    </span>
  </div>
</div>

<!-- SmartBulk Batch Upload Section -->
<div id="smartbulkUploadContainer" style="display: <?= $isBulkMode ? 'block' : 'none' ?>; margin-bottom:24px;">
  <?php require __DIR__ . '/views/bulk_upload_panel.php'; ?>
</div>
<?php endif; ?>

<!-- Individual Upload Form Container -->
<div id="individualUploadContainer" style="display: <?= $isBulkMode ? 'none' : 'block' ?>;">
<!-- Upload form -->
<div class="card" style="margin-bottom:20px">
  <div class="card-head">
    <div>
      <div class="card-title">
        <span class="js-form-title-text">
          <?php
            if ($selectedType === 'fdp') {
                $currentEvType = $editRecord['event_type'] ?? 'FDP';
                if (!in_array($currentEvType, ['Conference', 'FDP', 'Workshop', 'Seminar', 'STTP', 'Training'], true)) {
                    $currentEvType = 'FDP';
                }
                echo $editRecord ? 'Edit ' . e($currentEvType) . ' #' . (int)($editRecord['id'] ?? $editId) : 'New ' . e($currentEvType);
            } elseif ($selectedType === 'inst_student_cgpa') {
                echo $editRecord ? 'Edit Students Secured Above 8.5 CGPA #' . (int)($editRecord['id'] ?? $editId) : 'Students Secured Above 8.5 CGPA';
            } else {
                $typeLabel = $types[$selectedType]['label'] ?? ($activeSection['title'] ?? 'Record');
                echo $editRecord ? 'Edit ' . e($typeLabel) . ' #' . (int)($editRecord['id'] ?? $editId) : 'New ' . e($typeLabel);
            }
          ?>
        </span>
        <?php if ($editRecord): ?>
          <span class="badge badge-neutral js-form-status-badge" style="font-size:11px; margin-left:8px; vertical-align:middle; text-transform:none;"><?= e($editRecord['status'] ?? 'Draft') ?></span>
        <?php endif; ?>
        <span class="card-sub js-draft-status" style="font-size:11px; font-weight:normal; margin-left:8px; opacity:0; transition:opacity 0.25s;"></span>
      </div>
      <div class="card-sub"><?= $editRecord ? 'Make corrections and save to update this record' : 'Fill in the details and submit for review' ?></div>
    </div>
    <div style="display:flex; align-items:center; gap:8px;">
      <?php if ($supportsBulk && empty($editRecord)): ?>
        <button type="button" class="btn btn-secondary btn-sm" onclick="switchUploadMode('bulk')" style="border-color:#FF9566; color:#C2410C; background:#FFF7ED; font-weight:600;">
          <?= icon('upload', 13) ?> Switch to SmartBulk
        </button>
      <?php endif; ?>
      <?php if (record_report_spec($selectedType) !== null): ?>
        <a class="btn btn-secondary btn-sm" href="<?= e(url('record-report.php?type=' . $selectedType . '&format=word')) ?>"><?= icon('download') ?> Download this report</a>
      <?php endif; ?>
    </div>
  </div>
  <div class="card-body">
    <form method="post" enctype="multipart/form-data">
      <fieldset <?= $isFormDisabled ? 'disabled' : '' ?> style="border:none;padding:0;margin:0;display:contents;">
      <?= csrf_field() ?>
      <input type="hidden" name="record_type" value="<?= e($selectedType) ?>">
      <?php if ($editRecord || $editId > 0): ?>
        <input type="hidden" name="edit_id" value="<?= $editId > 0 ? $editId : (int)$editRecord['id'] ?>">
        <?php if (!empty($_GET['source'])): ?>
          <input type="hidden" name="source" value="<?= e($_GET['source']) ?>">
        <?php endif; ?>
      <?php endif; ?>

      <style>
      .form-dynamic-grid-12 {
        display: grid;
        grid-template-columns: repeat(12, 1fr);
        gap: 16px 20px;
        align-items: start;
        width: 100%;
      }
      @media (min-width: 768px) and (max-width: 1023px) {
        .form-dynamic-grid-12 {
          gap: 12px 16px;
        }
      }
      @media (max-width: 767px) {
        .form-dynamic-grid-12 {
          display: flex !important;
          flex-direction: column !important;
          gap: 14px !important;
        }
        .form-dynamic-grid-12 > .field,
        .form-dynamic-grid-12 > .form-section-header,
        .form-dynamic-grid-12 > .form-heading-element,
        .form-dynamic-grid-12 > .form-divider-element,
        .form-dynamic-grid-12 > .form-instructions-callout,
        .form-dynamic-grid-12 > .atts-proof-container {
          grid-column: 1 / -1 !important;
          width: 100% !important;
          justify-self: stretch !important;
        }
      }
      </style>

      <?php 
        $hasDynamicForm = !empty($activeSection['form_config']) && is_array($activeSection['form_config']);
        $isGenericMetric = (($activeSection['metric_type'] ?? '') === 'generic');
        $use12ColGrid = $isGenericMetric || $hasDynamicForm;
      ?>
      <div class="<?= $use12ColGrid ? 'form-dynamic-grid-12' : 'form-standard-grid' ?>" style="display:grid; grid-template-columns:<?= $use12ColGrid ? 'repeat(12, 1fr)' : '1fr 1fr' ?>; gap:16px 20px; align-items:start;">
      <?php if (!empty($editRecord)): ?>
        <div style="grid-column:1 / -1; background:#EFF6FF; border:1px solid #BFDBFE; border-left:4px solid #1D4ED8; border-radius:10px; padding:16px 20px; margin-bottom:16px">
          <div style="display:flex; align-items:center; gap:10px; margin-bottom:8px">
            <span class="badge badge-primary" style="font-size:12px; font-weight:700">Authorized Correction</span>
            <span style="font-weight:700; color:#1E3A8A; font-size:14px">Record #<?= (int)$editId ?>: <?= e($editRecord['_title'] ?? '') ?></span>
          </div>
          <div style="font-size:12.5px; color:#1E293B; line-height:1.6">
            <?php if (!empty($activeEditRequest)): ?>
              <div><strong>HoD Reason:</strong> <?= e($activeEditRequest['reason']) ?></div>
              <?php if (!empty($activeEditRequest['specific_field'])): ?>
                <div style="margin-top:4px">
                  <strong>Authorized Field to Correct:</strong> <span style="font-family:monospace; background:#DBEAFE; color:#1E40AF; padding:2px 8px; border-radius:4px; font-weight:700"><?= e($activeEditRequest['specific_field']) ?></span>
                  <?php if (!empty($activeEditRequest['current_value'])): ?> (Current: <span style="color:#64748B"><?= e($activeEditRequest['current_value']) ?></span>)<?php endif; ?>
                  <?php if (!empty($activeEditRequest['requested_value'])): ?> &rarr; Requested: <span style="color:#047857; font-weight:700"><?= e($activeEditRequest['requested_value']) ?></span><?php endif; ?>
                </div>
              <?php endif; ?>
              <?php $authNote = $activeEditRequest['decision_comment'] ?? $activeEditRequest['admin_comments'] ?? ''; ?>
              <?php if (!empty($authNote)): ?>
                <div style="margin-top:4px; color:#1E40AF"><strong>Dean Authorization Note:</strong> <?= e($authNote) ?></div>
              <?php endif; ?>
            <?php else: ?>
              <div><?= e($editRecord['review_remark'] ?: 'Dean has authorized editing for this record.') ?></div>
            <?php endif; ?>
          </div>
        </div>
      <?php endif; ?>
      <?php if ($use12ColGrid): ?>
        <?php
          require_once __DIR__ . '/inc/metric_studio.php';
          $genFields = $activeSection['form_config'] ?: [];
          $editDataMap = !empty($editRecord['data_parsed']) && is_array($editRecord['data_parsed']) ? $editRecord['data_parsed'] : ($editRecord ?: []);
          if (!empty($activeSection['help_text'])):
        ?>
          <div style="grid-column:1 / -1; background:#F8FAFC; border:1px solid #E2E8F0; border-radius:8px; padding:10px 14px; margin-bottom:12px; font-size:12.5px; color:#475569;">
            <strong>Instructions:</strong> <?= e($activeSection['help_text']) ?>
          </div>
        <?php endif; ?>

        <?php
          // If this is a hybrid institutional metric, ensure Department and Academic Year are rendered if not in form_config
          if (!$isGenericMetric && str_starts_with($selectedType, 'inst_')) {
              $existingKeys = array_column($genFields, 'key');
              if (!in_array('department', $existingKeys, true)) {
                  echo '<div class="field" style="grid-column:span 6;">';
                  render_dept_field($user, $departments, 'Department', true);
                  echo '</div>';
              }
              if (!in_array('academic_year', $existingKeys, true)) {
                  echo '<div class="field" style="grid-column:span 6;">';
                  render_academic_year_field($editRecord['academic_year'] ?? $effectiveYear, 'academic_year', 'Academic Year', true, 'upercentAcademicYear');
                  echo '</div>';
              }
          }
        ?>

        <?php foreach ($genFields as $gf):
          $fType = $gf['type'] ?? 'text';
          $fKey = $gf['key'] ?? '';
          if ($fKey === '' && !in_array($fType, ['section_header', 'heading', 'divider', 'instructions'], true)) continue;

          // Layout Elements
          if ($fType === 'section_header'): ?>
            <div class="form-section-header" style="grid-column:1 / -1; margin-top:20px; margin-bottom:8px; border-bottom:2px solid #E2E8F0; padding-bottom:6px;">
              <h3 style="margin:0; font-size:15px; font-weight:700; color:#131D3B;"><?= e($gf['label']) ?></h3>
              <?php if (!empty($gf['help_text'])): ?>
                <div style="font-size:12px; color:#64748B; margin-top:3px;"><?= e($gf['help_text']) ?></div>
              <?php endif; ?>
            </div>
            <?php continue;
          elseif ($fType === 'heading'): ?>
            <div class="form-heading-element" style="grid-column:1 / -1; margin-top:14px; margin-bottom:4px;">
              <h4 style="margin:0; font-size:14px; font-weight:700; color:#131D3B;"><?= e($gf['label']) ?></h4>
            </div>
            <?php continue;
          elseif ($fType === 'divider'): ?>
            <div class="form-divider-element" style="grid-column:1 / -1; border-top:1px solid #E2E8F0; margin:14px 0;"></div>
            <?php continue;
          elseif ($fType === 'instructions'): ?>
            <div class="form-instructions-callout" style="grid-column:1 / -1; background:#F8FAFC; border:1px solid #CBD5E1; border-left:4px solid #3B82F6; border-radius:6px; padding:10px 14px; margin:8px 0; font-size:12.5px; color:#334155;">
              <?= e($gf['label'] ?: ($gf['help_text'] ?? '')) ?>
            </div>
            <?php continue;
          endif;

          // Determine 12-column span, alignment, spacing, custom height, offset
          $spanNum = metric_studio_field_grid_span($gf);
          $fieldStyles = ["grid-column: span {$spanNum}"];

          if (!empty($gf['offset']) && (int)$gf['offset'] > 0) {
              $fieldStyles[] = 'grid-column-start: ' . (1 + (int)$gf['offset']);
          }
          if (!empty($gf['align']) && $gf['align'] !== 'stretch') {
              $fieldStyles[] = 'justify-self: ' . e($gf['align']);
          }
          if (!empty($gf['vertical_align'])) {
              $fieldStyles[] = 'align-self: ' . e($gf['vertical_align']);
          }
          if (!empty($gf['spacing'])) {
              $spacingMap = ['compact' => 'margin-bottom:8px', 'normal' => 'margin-bottom:16px', 'relaxed' => 'margin-bottom:24px', 'spacious' => 'margin-bottom:32px'];
              if (isset($spacingMap[$gf['spacing']])) {
                  $fieldStyles[] = $spacingMap[$gf['spacing']];
              }
          }
          if (!empty($gf['custom_height'])) {
              if (is_numeric($gf['custom_height'])) {
                  $fieldStyles[] = 'min-height: ' . (int)$gf['custom_height'] . 'px';
              } elseif ($gf['custom_height'] === 'compact') {
                  $fieldStyles[] = 'min-height: 36px';
              } elseif ($gf['custom_height'] === 'tall') {
                  $fieldStyles[] = 'min-height: 80px';
              }
          }

          $gridSpanStyle = implode('; ', $fieldStyles) . ';';
          $req = !empty($gf['required']);
          $isReadOnly = !empty($gf['readonly']) || $fType === 'readonly';

          // Role-based field editable rules & read-only enforcement
          $disabledAttr = '';
          if ($isReadOnly) {
              $disabledAttr = 'readonly style="background:#F1F5F9; font-weight:600; color:#475569; cursor:not-allowed;"';
          } elseif ($userRole === 'Faculty' && isset($gf['faculty_editable']) && $gf['faculty_editable'] === false) {
              $disabledAttr = 'disabled';
          } elseif ($userRole === 'Coordinator' && isset($gf['coordinator_editable']) && $gf['coordinator_editable'] === false) {
              $disabledAttr = 'disabled';
          } elseif ($userRole === 'HoD' && isset($gf['hod_editable']) && $gf['hod_editable'] === false) {
              $disabledAttr = 'disabled';
          } elseif ($userRole === 'Principal' && isset($gf['principal_editable']) && $gf['principal_editable'] === false) {
              $disabledAttr = 'disabled';
          }

          $editVal = $editDataMap[$fKey] ?? ($gf['default_val'] ?? '');

          // Resolve dropdown/choice options (shared option sets or custom options)
          $resolvedOptions = [];
          if (($gf['options_mode'] ?? '') === 'shared' && !empty($gf['option_set_key'])) {
              $set = metric_studio_find_option_set($gf['option_set_key']);
              if ($set && !empty($set['options_parsed'])) {
                  $resolvedOptions = $set['options_parsed'];
              }
          }
          if (empty($resolvedOptions) && !empty($gf['options'])) {
              $resolvedOptions = $gf['options'];
          }

          // Conditional attributes
          $condAttrs = '';
          if (!empty($gf['conditional']) && !empty($gf['conditional']['field'])) {
              $condAttrs = ' data-cond-field="' . e($gf['conditional']['field']) . '"'
                         . ' data-cond-op="' . e($gf['conditional']['operator'] ?? 'equals') . '"'
                         . ' data-cond-val="' . e((string)($gf['conditional']['value'] ?? '')) . '"';
          }
        ?>
          <div class="field" style="<?= $gridSpanStyle ?>" <?= $condAttrs ?>>
            <?php if ($fType !== 'acknowledgement'): ?>
              <label>
                <?= e($gf['label']) ?> <?= $req ? '<span class="req">*</span>' : '' ?>
                <?php if (!empty($gf['help_text'])): ?>
                  <span class="card-sub">— <?= e($gf['help_text']) ?></span>
                <?php endif; ?>
              </label>
            <?php endif; ?>

            <?php if ($fType === 'textarea'): ?>
              <textarea class="input" name="<?= e($fKey) ?>" placeholder="<?= e($gf['placeholder'] ?? '') ?>" <?= $req ? 'required' : '' ?> <?= $disabledAttr ?> rows="3"><?= e((string)$editVal) ?></textarea>

            <?php elseif ($fType === 'select'): ?>
              <?php
                $isUpercentSession = ($fKey === 'exam_session' && str_contains($selectedType, 'pass_percentage'));
                $isUpercentSem = ($fKey === 'semester' && str_contains($selectedType, 'pass_percentage'));
                $selectId = $isUpercentSession ? 'upercentExamSession' : ($isUpercentSem ? 'upercentSemester' : '');
                $onchangeAttr = $isUpercentSession ? 'onchange="if(window.upercentOnSessionChange) upercentOnSessionChange(this)"' : ($isUpercentSem ? 'onchange="if(window.upercentOnSemesterChange) upercentOnSemesterChange(this)"' : '');

                // Check if this select field has an "Other" or "Others" option
                $hasOtherOpt = false;
                $otherOptValue = 'Other';
                foreach ($resolvedOptions as $opt) {
                    $ov = is_array($opt) ? ($opt['value'] ?? '') : (string)$opt;
                    $ol = is_array($opt) ? ($opt['label'] ?? $ov) : (string)$opt;
                    $ovLow = strtolower(trim($ov));
                    $olLow = strtolower(trim($ol));
                    if ($ovLow === 'other' || $ovLow === 'others' || $olLow === 'other' || $olLow === 'others') {
                        $hasOtherOpt = true;
                        $otherOptValue = $ov;
                        break;
                    }
                }

                $otherTextVal = (string)($editDataMap[$fKey . '_other'] ?? '');
                $isOtherSelected = false;
                if ($hasOtherOpt) {
                    $curValLow = strtolower(trim((string)$editVal));
                    if ($curValLow === 'other' || $curValLow === 'others' || (string)$editVal === (string)$otherOptValue) {
                        $isOtherSelected = true;
                    } elseif ($otherTextVal !== '') {
                        $isOtherSelected = true;
                        $editVal = $otherOptValue;
                    } elseif ($editVal !== '') {
                        $matchesStd = false;
                        foreach ($resolvedOptions as $opt) {
                            $ov = is_array($opt) ? ($opt['value'] ?? '') : (string)$opt;
                            $ol = is_array($opt) ? ($opt['label'] ?? $ov) : (string)$opt;
                            if (in_array(strtolower(trim($ov)), ['other', 'others'], true)) continue;
                            if ((string)$editVal === (string)$ov || (string)$editVal === (string)$ol) {
                                $matchesStd = true;
                                break;
                            }
                        }
                        if (!$matchesStd) {
                            $isOtherSelected = true;
                            $otherTextVal = (string)$editVal;
                            $editVal = $otherOptValue;
                        }
                    }
                }
              ?>
              <select class="select <?= $hasOtherOpt ? 'js-select-has-other' : '' ?>" <?= $selectId ? 'id="' . $selectId . '"' : '' ?> name="<?= e($fKey) ?>" data-field-key="<?= e($fKey) ?>" data-is-required="<?= $req ? '1' : '0' ?>" <?= $req ? 'required' : '' ?> <?= $disabledAttr ?> <?= $onchangeAttr ?>>
                <option value="" disabled <?= ($editVal === '' && !$isOtherSelected) ? 'selected' : '' ?>><?= e($gf['placeholder'] ?: 'Select an option') ?></option>
                <?php if ($isUpercentSession && empty($resolvedOptions)): ?>
                  <option value="Nov/Dec" <?= ($editVal === 'Nov/Dec' || $editVal === 'Nov-Dec' || $editVal === 'NOV_DEC') ? 'selected' : '' ?>>Nov/Dec (Odd Semesters)</option>
                  <option value="Apr/May" <?= ($editVal === 'Apr/May' || $editVal === 'Apr-May' || $editVal === 'APR_MAY') ? 'selected' : '' ?>>Apr/May (Even Semesters)</option>
                <?php else: ?>
                  <?php foreach ($resolvedOptions as $opt):
                    $optVal = is_array($opt) ? ($opt['value'] ?? '') : (string)$opt;
                    $optLbl = is_array($opt) ? ($opt['label'] ?? $optVal) : (string)$opt;
                    if ($isUpercentSession) {
                        if ($optVal === 'NOV_DEC' || $optVal === 'Nov-Dec') { $optVal = 'Nov/Dec'; $optLbl = 'Nov/Dec (Odd Semesters)'; }
                        elseif ($optVal === 'APR_MAY' || $optVal === 'Apr-May') { $optVal = 'Apr/May'; $optLbl = 'Apr/May (Even Semesters)'; }
                    }
                    if ($isUpercentSem && is_numeric($optVal)) {
                        $optVal = 'Sem ' . $optVal;
                    }
                    $isThisOptOther = in_array(strtolower(trim($optVal)), ['other', 'others'], true);
                    $isSelected = ($isOtherSelected && $isThisOptOther) || (!$isOtherSelected && (string)$editVal === (string)$optVal);
                  ?>
                    <option value="<?= e($optVal) ?>" <?= $isSelected ? 'selected' : '' ?>><?= e($optLbl) ?></option>
                  <?php endforeach; ?>
                <?php endif; ?>
              </select>

              <?php if ($hasOtherOpt): ?>
                <div class="field-other-wrap js-other-wrap-<?= e($fKey) ?>" style="margin-top:8px; <?= $isOtherSelected ? '' : 'display:none;' ?>">
                  <label style="font-size:11.5px; font-weight:600; color:#475569; display:block; margin-bottom:4px;">
                    <?= e($gf['label']) ?> (Please specify) <?= $req ? '<span class="req">*</span>' : '' ?>
                  </label>
                  <input class="input js-other-input" 
                         type="text" 
                         name="<?= e($fKey) ?>_other" 
                         id="<?= e($fKey) ?>_other" 
                         value="<?= e($otherTextVal) ?>" 
                         placeholder="<?= e($gf['other_placeholder'] ?? 'Please specify ' . strtolower($gf['label']) . '...') ?>" 
                         <?= ($isOtherSelected && $req) ? 'required' : '' ?> 
                         <?= $disabledAttr ?>>
                </div>
              <?php endif; ?>

            <?php elseif ($fType === 'multiselect'): ?>
              <?php
                $selectedArr = is_array($editVal) ? $editVal : (explode(',', (string)$editVal));
                $selectedArr = array_map('trim', $selectedArr);
              ?>
              <div style="background:#F8FAFC; border:1px solid #CBD5E1; border-radius:8px; padding:10px 14px; max-height:140px; overflow-y:auto; display:flex; flex-direction:column; gap:6px;">
                <?php foreach ($resolvedOptions as $opt):
                  $optVal = is_array($opt) ? ($opt['value'] ?? '') : (string)$opt;
                  $optLbl = is_array($opt) ? ($opt['label'] ?? $optVal) : (string)$opt;
                  $isSel = in_array((string)$optVal, $selectedArr, true) || in_array((string)$optLbl, $selectedArr, true);
                ?>
                  <label style="display:inline-flex; align-items:center; gap:8px; font-size:12px; font-weight:normal; cursor:pointer; margin:0;">
                    <input type="checkbox" name="<?= e($fKey) ?>[]" value="<?= e($optVal) ?>" <?= $isSel ? 'checked' : '' ?> <?= $disabledAttr ?>>
                    <span><?= e($optLbl) ?></span>
                  </label>
                <?php endforeach; ?>
              </div>

            <?php elseif ($fType === 'radio'): ?>
              <?php
                $hasOtherOpt = false;
                $otherOptValue = 'Other';
                foreach ($resolvedOptions as $opt) {
                    $ov = is_array($opt) ? ($opt['value'] ?? '') : (string)$opt;
                    $ol = is_array($opt) ? ($opt['label'] ?? $ov) : (string)$opt;
                    $ovLow = strtolower(trim($ov));
                    $olLow = strtolower(trim($ol));
                    if ($ovLow === 'other' || $ovLow === 'others' || $olLow === 'other' || $olLow === 'others') {
                        $hasOtherOpt = true;
                        $otherOptValue = $ov;
                        break;
                    }
                }
                $otherTextVal = (string)($editDataMap[$fKey . '_other'] ?? '');
                $isOtherSelected = false;
                if ($hasOtherOpt) {
                    $curValLow = strtolower(trim((string)$editVal));
                    if ($curValLow === 'other' || $curValLow === 'others' || (string)$editVal === (string)$otherOptValue) {
                        $isOtherSelected = true;
                    } elseif ($otherTextVal !== '') {
                        $isOtherSelected = true;
                        $editVal = $otherOptValue;
                    }
                }
              ?>
              <div style="display:flex; flex-wrap:wrap; gap:12px; margin-top:4px;">
                <?php foreach ($resolvedOptions as $opt):
                  $optVal = is_array($opt) ? ($opt['value'] ?? '') : (string)$opt;
                  $optLbl = is_array($opt) ? ($opt['label'] ?? $optVal) : (string)$opt;
                  $isThisOptOther = in_array(strtolower(trim($optVal)), ['other', 'others'], true);
                  $isChecked = ($isOtherSelected && $isThisOptOther) || (!$isOtherSelected && (string)$editVal === (string)$optVal);
                ?>
                  <label style="display:inline-flex; align-items:center; gap:6px; font-size:12px; font-weight:normal; cursor:pointer; margin:0;">
                    <input type="radio" 
                           class="<?= $hasOtherOpt ? 'js-radio-has-other' : '' ?>"
                           name="<?= e($fKey) ?>" 
                           value="<?= e($optVal) ?>" 
                           data-field-key="<?= e($fKey) ?>"
                           data-is-required="<?= $req ? '1' : '0' ?>"
                           <?= $isChecked ? 'checked' : '' ?> 
                           <?= $req ? 'required' : '' ?> 
                           <?= $disabledAttr ?>>
                    <span><?= e($optLbl) ?></span>
                  </label>
                <?php endforeach; ?>
              </div>

              <?php if ($hasOtherOpt): ?>
                <div class="field-other-wrap js-other-wrap-<?= e($fKey) ?>" style="margin-top:8px; <?= $isOtherSelected ? '' : 'display:none;' ?>">
                  <label style="font-size:11.5px; font-weight:600; color:#475569; display:block; margin-bottom:4px;">
                    <?= e($gf['label']) ?> (Please specify) <?= $req ? '<span class="req">*</span>' : '' ?>
                  </label>
                  <input class="input js-other-input" 
                         type="text" 
                         name="<?= e($fKey) ?>_other" 
                         id="<?= e($fKey) ?>_other" 
                         value="<?= e($otherTextVal) ?>" 
                         placeholder="<?= e($gf['other_placeholder'] ?? 'Please specify ' . strtolower($gf['label']) . '...') ?>" 
                         <?= ($isOtherSelected && $req) ? 'required' : '' ?> 
                         <?= $disabledAttr ?>>
                </div>
              <?php endif; ?>

            <?php elseif ($fType === 'checkbox'): ?>
              <label style="display:inline-flex; align-items:center; gap:8px; font-size:12.5px; font-weight:normal; cursor:pointer; margin-top:6px;">
                <input type="checkbox" name="<?= e($fKey) ?>" value="1" <?= !empty($editVal) ? 'checked' : '' ?> <?= $disabledAttr ?>>
                <span><?= e($gf['placeholder'] ?: 'Confirm / Checked') ?></span>
              </label>

            <?php elseif ($fType === 'acknowledgement'): ?>
              <div style="background:#FFFBEB; border:1px solid #FDE68A; border-radius:8px; padding:12px 16px; margin:6px 0;">
                <label style="display:inline-flex; align-items:flex-start; gap:10px; font-size:13px; font-weight:600; color:#92400E; cursor:pointer; margin:0;">
                  <input type="checkbox" name="<?= e($fKey) ?>" value="1" <?= !empty($editVal) ? 'checked' : '' ?> <?= $req ? 'required' : '' ?> <?= $disabledAttr ?> style="margin-top:2px;">
                  <span><?= e($gf['label']) ?> <?= $req ? '<span class="req">*</span>' : '' ?></span>
                </label>
                <?php if (!empty($gf['help_text'])): ?>
                  <div style="font-size:11.5px; color:#B45309; margin-left:24px; margin-top:3px;"><?= e($gf['help_text']) ?></div>
                <?php endif; ?>
              </div>

            <?php elseif ($fType === 'date'): ?>
              <?php $isWhitelistedDate = in_array($fKey, ['valid_upto', 'expiry_date', 'planned_end_date', 'project_end_date'], true); ?>
              <input class="input" type="date" name="<?= e($fKey) ?>" value="<?= e((string)$editVal) ?>" <?= !$isWhitelistedDate ? 'max="' . app_ist_today() . '"' : '' ?> <?= $req ? 'required' : '' ?> <?= $disabledAttr ?>>

            <?php elseif ($fType === 'time'): ?>
              <input class="input" type="time" name="<?= e($fKey) ?>" value="<?= e((string)$editVal) ?>" <?= $req ? 'required' : '' ?> <?= $disabledAttr ?>>

            <?php elseif ($fType === 'datetime'): ?>
              <input class="input" type="datetime-local" name="<?= e($fKey) ?>" value="<?= e((string)$editVal) ?>" <?= $req ? 'required' : '' ?> <?= $disabledAttr ?>>

            <?php elseif ($fType === 'integer'): ?>
              <?php
                $intId = ($fKey === 'registered_students') ? 'upercentRegisteredStudents' : (($fKey === 'passed_students') ? 'upercentPassedStudents' : '');
              ?>
              <input class="input js-calc-trigger" type="number" step="1" <?= $intId ? 'id="' . $intId . '"' : '' ?> name="<?= e($fKey) ?>" value="<?= e((string)$editVal) ?>" placeholder="<?= e($gf['placeholder'] ?? '') ?>" data-field-key="<?= e($fKey) ?>" <?= $req ? 'required' : '' ?> <?= isset($gf['min']) && $gf['min'] !== null ? 'min="' . (int)$gf['min'] . '"' : '' ?> <?= isset($gf['max']) && $gf['max'] !== null ? 'max="' . (int)$gf['max'] . '"' : '' ?> <?= $disabledAttr ?>>

            <?php elseif ($fType === 'decimal'): ?>
              <?php
                $decId = ($fKey === 'pass_percentage') ? 'upercentPassPercentage' : '';
              ?>
              <input class="input js-calc-trigger" type="number" step="any" <?= $decId ? 'id="' . $decId . '"' : '' ?> name="<?= e($fKey) ?>" value="<?= e((string)$editVal) ?>" placeholder="<?= e($gf['placeholder'] ?? '') ?>" data-field-key="<?= e($fKey) ?>" <?= $req ? 'required' : '' ?> <?= isset($gf['min']) && $gf['min'] !== null ? 'min="' . (float)$gf['min'] . '"' : '' ?> <?= isset($gf['max']) && $gf['max'] !== null ? 'max="' . (float)$gf['max'] . '"' : '' ?> <?= $disabledAttr ?>>

            <?php elseif ($fType === 'percentage'): ?>
              <div style="position:relative; display:flex; align-items:center;">
                <input class="input js-calc-trigger" type="number" step="any" min="0" max="100" name="<?= e($fKey) ?>" value="<?= e((string)$editVal) ?>" placeholder="<?= e($gf['placeholder'] ?? '0.00') ?>" data-field-key="<?= e($fKey) ?>" <?= $req ? 'required' : '' ?> <?= $disabledAttr ?> style="padding-right:32px;">
                <span style="position:absolute; right:12px; font-weight:700; color:#64748B; pointer-events:none;">%</span>
              </div>

            <?php elseif ($fType === 'academic_year'): ?>
              <select class="select" name="<?= e($fKey) ?>" data-field-key="<?= e($fKey) ?>" <?= $req ? 'required' : '' ?> <?= $disabledAttr ?>>
                <option value="" disabled <?= empty($editVal) ? 'selected' : '' ?>>Select Academic Year</option>
                <?php foreach (supported_academic_years() as $ay): ?>
                  <option value="<?= e($ay) ?>" <?= ($editVal === $ay || (empty($editVal) && $ay === $activeYear)) ? 'selected' : '' ?>><?= e($ay) ?></option>
                <?php endforeach; ?>
              </select>

            <?php elseif ($fType === 'academic_dept'): ?>
              <select class="select" name="<?= e($fKey) ?>" data-field-key="<?= e($fKey) ?>" <?= $req ? 'required' : '' ?> <?= $disabledAttr ?>>
                <option value="" disabled <?= empty($editVal) ? 'selected' : '' ?>>Select Department</option>
                <?php foreach (departments_all() as $d): ?>
                  <option value="<?= e($d) ?>" <?= ($editVal === $d || (empty($editVal) && $d === ($user['department'] ?? ''))) ? 'selected' : '' ?>><?= e($d) ?></option>
                <?php endforeach; ?>
              </select>

            <?php elseif ($fType === 'faculty_select'): ?>
              <?php
                $facultyList = db()->query("SELECT id, name, department FROM users WHERE status = 1 AND role IN ('Faculty', 'Coordinator', 'HoD') ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC);
                $targetDeptField = $gf['target_dept_field'] ?? 'faculty_dept';
              ?>
              <select class="select js-faculty-select" name="<?= e($fKey) ?>" data-field-key="<?= e($fKey) ?>" data-target-dept="<?= e($targetDeptField) ?>" <?= $req ? 'required' : '' ?> <?= $disabledAttr ?>>
                <option value="" disabled <?= empty($editVal) ? 'selected' : '' ?>>Select Faculty Member</option>
                <?php foreach ($facultyList as $fac): ?>
                  <option value="<?= e($fac['name']) ?>" data-dept="<?= e($fac['department'] ?? '') ?>" <?= ($editVal === $fac['name']) ? 'selected' : '' ?>><?= e($fac['name'] . ' (' . ($fac['department'] ?? 'Unassigned') . ')') ?></option>
                <?php endforeach; ?>
              </select>

            <?php elseif ($fType === 'calculated'): ?>
              <div style="position:relative; display:flex; align-items:center;">
                <input class="input js-calc-field" type="text" name="<?= e($fKey) ?>" value="<?= e((string)$editVal) ?>" placeholder="<?= e($gf['placeholder'] ?? 'Calculated Automatically') ?>" data-field-key="<?= e($fKey) ?>" data-formula="<?= e($gf['formula'] ?? '') ?>" readonly style="background:#F1F5F9; font-weight:700; color:#1E3A8A; cursor:not-allowed; <?= (!empty($gf['is_percentage']) || str_contains($fKey, 'percent') || str_contains($fKey, 'index')) ? 'padding-right:32px;' : '' ?>">
                <?php if (!empty($gf['is_percentage']) || str_contains($fKey, 'percent') || str_contains($fKey, 'index')): ?>
                  <span style="position:absolute; right:12px; font-weight:700; color:#1E3A8A; pointer-events:none;">%</span>
                <?php endif; ?>
              </div>

            <?php elseif ($fType === 'repeated_group'): ?>
              <?php
                $drivenBy = $gf['driven_by'] ?? '';
                $subFields = $gf['subfields'] ?? [];
                $savedRows = is_array($editVal) ? $editVal : (json_decode((string)$editVal, true) ?: []);
                $rowCount = count($savedRows);
              ?>
              <div class="js-repeated-group-container" data-field-key="<?= e($fKey) ?>" data-driven-by="<?= e($drivenBy) ?>" data-subfields='<?= htmlspecialchars(json_encode($subFields), ENT_QUOTES, 'UTF-8') ?>' style="grid-column:1 / -1; background:#F8FAFC; border:1px solid #CBD5E1; border-radius:8px; padding:16px;">
                <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:12px;">
                  <strong style="color:#0F172A; font-size:13.5px;"><?= e($gf['label']) ?></strong>
                  <span class="badge" style="background:#E2E8F0; color:#334155; font-size:11px; font-weight:600;"><span class="js-group-count-badge"><?= $rowCount ?></span> items configured</span>
                </div>
                <div class="js-repeated-rows-wrapper" style="display:flex; flex-direction:column; gap:12px;">
                  <?php if (empty($savedRows)): ?>
                    <div class="js-empty-group-notice" style="font-size:12px; color:#64748B; font-style:italic; padding:8px 0;">
                      Set "<?= e(ucwords(str_replace('_', ' ', $drivenBy))) ?>" above to generate rows.
                    </div>
                  <?php else: ?>
                    <?php foreach ($savedRows as $rIdx => $rData): ?>
                      <div class="js-repeated-row" data-row-index="<?= $rIdx ?>" style="background:#FFFFFF; border:1px solid #E2E8F0; border-radius:6px; padding:12px; display:grid; grid-template-columns:repeat(<?= max(1, count($subFields)) ?>, 1fr); gap:12px; align-items:center;">
                        <?php foreach ($subFields as $sf): ?>
                          <div class="field" style="margin:0;">
                            <label style="font-size:11px; font-weight:600; color:#475569; margin-bottom:4px;"><?= e($sf['label']) ?> #<?= $rIdx + 1 ?> <span class="req">*</span></label>
                            <input class="input js-repeated-input" type="text" name="<?= e($fKey) ?>[<?= $rIdx ?>][<?= e($sf['key']) ?>]" value="<?= e((string)($rData[$sf['key']] ?? '')) ?>" placeholder="Enter <?= e(strtolower($sf['label'])) ?>" required>
                          </div>
                        <?php endforeach; ?>
                      </div>
                    <?php endforeach; ?>
                  <?php endif; ?>
                </div>
              </div>

            <?php elseif ($fType === 'bulk_student_list'): ?>
              <?php
                $templateKey = $gf['template'] ?? $selectedType;
              ?>
              <div style="background:#F0FDF4; border:1px solid #BBF7D0; border-radius:8px; padding:16px;">
                <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:10px;">
                  <div>
                    <strong style="color:#166534; font-size:13px;"><?= e($gf['label']) ?></strong>
                    <div style="font-size:12px; color:#15803D; margin-top:2px;">Upload formatted CSV or Excel (.xlsx) file containing student records with CGPA / status.</div>
                  </div>
                  <a href="/bulk-import.php?action=template&module=<?= urlencode($templateKey) ?>" class="btn btn-secondary btn-sm" style="display:inline-flex; align-items:center; gap:6px; font-size:12px; font-weight:600; text-decoration:none; padding:6px 12px; border-radius:6px; background:#FFFFFF; border:1px solid #86EFAC; color:#166534;">
                    Download Official Template (.xlsx)
                  </a>
                </div>
                <input class="input" type="file" name="<?= e($fKey) ?>" accept=".csv,.xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,text/csv" <?= $req && empty($editVal) ? 'required' : '' ?> style="background:#FFFFFF;">
                <?php if (!empty($editVal)): ?>
                  <div style="font-size:11.5px; color:#15803D; margin-top:6px;">Current file: <strong><?= e(is_array($editVal) ? ($editVal['file_name'] ?? 'Attached') : (string)$editVal) ?></strong></div>
                <?php endif; ?>
              </div>

            <?php elseif ($fType === 'tel'): ?>
              <input class="input" type="tel" name="<?= e($fKey) ?>" value="<?= e((string)$editVal) ?>" placeholder="<?= e($gf['placeholder'] ?: 'e.g. +91 98765 43210') ?>" <?= $req ? 'required' : '' ?> <?= $disabledAttr ?>>

            <?php elseif ($fType === 'url'): ?>
              <input class="input" type="url" name="<?= e($fKey) ?>" value="<?= e((string)$editVal) ?>" placeholder="<?= e($gf['placeholder'] ?: 'https://') ?>" <?= $req ? 'required' : '' ?> <?= $disabledAttr ?>>

            <?php elseif ($fType === 'email'): ?>
              <input class="input" type="email" name="<?= e($fKey) ?>" value="<?= e((string)$editVal) ?>" placeholder="<?= e($gf['placeholder'] ?: 'user@example.com') ?>" <?= $req ? 'required' : '' ?> <?= $disabledAttr ?>>

            <?php elseif ($fType === 'readonly'): ?>
              <?php
                $roId = ($fKey === 'pass_percentage') ? 'upercentPassPercentage' : '';
              ?>
              <input class="input" type="text" <?= $roId ? 'id="' . $roId . '"' : '' ?> name="<?= e($fKey) ?>" value="<?= e((string)($editVal ?: ($gf['placeholder'] ?? 'Calculated Automatically'))) ?>" readonly style="background:#F1F5F9; font-weight:600; color:#475569; cursor:not-allowed;">

            <?php elseif ($fType === 'specialized'): ?>
              <div style="background:#EFF6FF; border:1px solid #BFDBFE; padding:10px 14px; border-radius:6px; font-size:12px; color:#1D4ED8; font-weight:600;">
                Institutional specialized calculation component: <?= e($gf['label']) ?>
              </div>

            <?php elseif ($fType === 'table_grid'): ?>
              <div class="table-grid-wrap" style="background:#F8FAFC; border:1px solid #CBD5E1; border-radius:8px; padding:12px;">
                <textarea class="input" name="<?= e($fKey) ?>" placeholder="Enter tabular or itemized data..." rows="3" <?= $req ? 'required' : '' ?> <?= $disabledAttr ?>><?= e((string)$editVal) ?></textarea>
                <div style="font-size:11px; color:#64748B; margin-top:4px;">Tabular data entry / itemized details</div>
              </div>

            <?php elseif ($fType === 'file'): ?>
              <?php $fieldName = in_array($fKey, ['proof', 'proof_file', 'supporting_proof', 'proof_attachment'], true) ? 'proof' : $fKey; ?>
              <input class="input" type="file" name="<?= e($fieldName) ?>" accept=".pdf,.jpg,.jpeg,.png,application/pdf" <?= $req ? 'required' : '' ?> <?= $disabledAttr ?>>

            <?php else: ?>
              <input class="input" type="text" name="<?= e($fKey) ?>" value="<?= e((string)$editVal) ?>" placeholder="<?= e($gf['placeholder'] ?? '') ?>" <?= $req ? 'required' : '' ?> <?= isset($gf['min_length']) && $gf['min_length'] !== null ? 'minlength="' . (int)$gf['min_length'] . '"' : '' ?> <?= isset($gf['max_length']) && $gf['max_length'] !== null ? 'maxlength="' . (int)$gf['max_length'] . '"' : '' ?> <?= $disabledAttr ?>>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      <?php endif; ?>

      <?php if ($selectedType === 'journal'): ?>
        <?php /* Fields follow the IQAC "Journal Publications" report template. Every
                 author is picked from the faculty list; title fields are capitals only. */ ?>
        <?php render_publication_author_fields($user, $activeYear, 'paper'); ?>

        <div class="field" style="grid-column:span 2"><label>Title of the Paper <span class="req">*</span> <span class="card-sub">— CAPITAL LETTERS, digits and spaces only</span></label>
          <input class="input js-caps" name="paper_title" maxlength="500" pattern="[A-Z0-9 ]+" title="Use CAPITAL LETTERS (A-Z), digits and spaces only — no punctuation." autocomplete="off" required></div>
        <div class="field"><label>Journal Name <span class="req">*</span> <span class="card-sub">— CAPITAL LETTERS, digits and spaces only</span></label>
          <input class="input js-caps" name="journal_name" maxlength="255" pattern="[A-Z0-9 ]+" title="Use CAPITAL LETTERS (A-Z), digits and spaces only — no punctuation." autocomplete="off" required></div>
        <div class="field"><label>Journal Type <span class="req">*</span></label>
          <select class="select" name="journal_type" required>
            <option value="" disabled selected>Select journal type</option>
            <?php foreach (journal_types() as $jt): ?><option value="<?= e($jt) ?>"><?= e($jt) ?></option><?php endforeach; ?>
          </select></div>
        <div class="field"><label>ISSN Number <span class="req">*</span></label>
          <input class="input js-upper" name="issn" maxlength="9" pattern="\d{4}-?\d{3}[\dXx]" placeholder="e.g. 1234-5678" title="8 characters, e.g. 1234-5678 (the last may be X)" required></div>
        <div class="field"><label>Volume &amp; Issue No <span class="req">*</span></label>
          <input class="input js-upper" name="volume_issue" maxlength="150" pattern="[A-Za-z0-9 .,:\/()\-]+" placeholder="e.g. VOL 10, ISSUE 2" title="Letters, digits, spaces and . , : / ( ) - only" required></div>
        <?php render_publication_date_fields(); ?>
        <div class="field"><label>DOI <span class="card-sub">(if the article has one — e.g. 10.1234/ABC123)</span></label>
          <input class="input" name="doi" maxlength="255" placeholder="10.1234/ABC123 or https://doi.org/10.1234/ABC123" autocomplete="off"></div>
        <div class="field"><label>Link to Journal Website <span class="req">*</span></label><input class="input" name="journal_link" type="url" required></div>
        <?php render_proof_field($editRecord); ?>

      <?php elseif ($selectedType === 'book'): ?>
        <?php
          ob_start();
          render_exam_session_field($effectiveYear);
          $bookSessionField = ob_get_clean();
        ?>
        <?php render_publication_author_fields($user, $activeYear, 'book / chapter', $bookSessionField); ?>

        <div class="field"><label>Book / Book Chapter <span class="req">*</span></label>
          <select class="select" name="publication_category" required>
            <option value="" disabled selected>Select</option>
            <?php foreach (book_categories() as $bc): ?><option value="<?= e($bc) ?>"><?= e($bc) ?></option><?php endforeach; ?>
          </select></div>
        <div class="field" style="grid-column:span 2"><label>Title of the Book / Book Chapter <span class="req">*</span></label>
          <input class="input js-trim" name="title" maxlength="500" autocomplete="off" required></div>
        <div class="field"><label>Publisher Name <span class="req">*</span></label>
          <input class="input js-trim" name="publisher_name" maxlength="255" required></div>
        <div class="field"><label>ISSN / ISBN Number <span class="req">*</span></label>
          <input class="input js-upper" name="isbn" maxlength="30" pattern="[0-9Xx\- ]{8,20}" placeholder="e.g. 978-93-5019-123-4 or 1234-5678" title="ISBN-13, ISBN-10 or ISSN — digits, hyphens and a final X only" autocomplete="off" required></div>
        <div class="field"><label>DOI <span class="card-sub">(if it has one — e.g. 10.1007/978-3-031-45678-1_12)</span></label>
          <input class="input" name="doi" maxlength="255" placeholder="10.1234/ABC123 or https://doi.org/10.1234/ABC123" autocomplete="off"></div>
        <?php render_publication_date_fields(); ?>
        <div class="field"><label>Document Link <span class="req">*</span></label><input class="input" name="document_link" type="url" required></div>

      <?php elseif ($selectedType === 'conference'): ?>
        <?php
          $confMain = publication_main_author_options($user);
          $selectedMainAuthorId = (int)($editRecord['main_author_id'] ?? 0);
          if ($selectedMainAuthorId === 0 && !empty($editRecord['faculty_name'])) {
              foreach ($confMain as $f) {
                  if (trim($f['name']) === trim((string)$editRecord['faculty_name'])) {
                      $selectedMainAuthorId = (int)$f['id'];
                      break;
                  }
              }
          }
          if ($selectedMainAuthorId === 0 && count($confMain) === 1) {
              $selectedMainAuthorId = (int)$confMain[0]['id'];
          }
          $initialConfDept = $editRecord['department'] ?? '';
          if ($initialConfDept === '' && $selectedMainAuthorId > 0) {
              foreach ($confMain as $f) {
                  if ((int)$f['id'] === $selectedMainAuthorId) {
                      $initialConfDept = $f['department'] ?? '';
                      break;
                  }
              }
          }
        ?>
        <div class="field"><label>Main Author <span class="req">*</span> <span class="card-sub">— from the faculty list</span></label>
          <select class="select" name="main_author_id" id="confMainAuthor" required>
            <?php if (count($confMain) !== 1): ?><option value="" disabled <?= $selectedMainAuthorId === 0 ? 'selected' : '' ?>>Select faculty</option><?php endif; ?>
            <?php foreach ($confMain as $f): ?>
              <option value="<?= (int) $f['id'] ?>" data-dept="<?= e($f['department'] ?? '') ?>" <?= $selectedMainAuthorId === (int)$f['id'] ? 'selected' : '' ?>><?= e($f['name'] . ' — ' . ($f['department'] ?: 'No dept')) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="field"><label>Department <span class="card-sub">— the Main Author's</span></label>
          <input class="input" id="confMainDept" name="department" readonly tabindex="-1" style="background:var(--bg-subtle, #f3f4f6); cursor:not-allowed;" value="<?= e($initialConfDept) ?>">
        </div>
        <?php render_academic_year_field(); ?>
        <div class="field"><label>Author Type <span class="req">*</span></label>
          <select class="select" name="author_type" required>
            <option value="" disabled <?= empty($editRecord['author_type']) ? 'selected' : '' ?>>Select Author Type</option>
            <option value="First Author" <?= ($editRecord['author_type'] ?? '') === 'First Author' ? 'selected' : '' ?>>First Author</option>
            <option value="Corresponding Author" <?= ($editRecord['author_type'] ?? '') === 'Corresponding Author' ? 'selected' : '' ?>>Corresponding Author</option>
            <option value="Co-Author" <?= ($editRecord['author_type'] ?? '') === 'Co-Author' ? 'selected' : '' ?>>Co-Author</option>
          </select>
        </div>
        <div class="field" style="grid-column:span 2"><label>Title of the Paper <span class="req">*</span></label>
          <input class="input js-trim" name="paper_title" maxlength="500" value="<?= e($editRecord['paper_title'] ?? '') ?>" autocomplete="off" required>
        </div>
        <div class="field"><label>Conference Name <span class="req">*</span></label>
          <input class="input js-trim" name="conference_name" maxlength="255" value="<?= e($editRecord['conference_name'] ?? '') ?>" required>
        </div>
        <div class="field"><label>Type <span class="req">*</span></label>
          <select class="select" name="conference_type" required>
            <option value="" disabled <?= empty($editRecord['conference_type']) ? 'selected' : '' ?>>Select Type</option>
            <option value="National" <?= ($editRecord['conference_type'] ?? '') === 'National' ? 'selected' : '' ?>>National</option>
            <option value="International" <?= ($editRecord['conference_type'] ?? '') === 'International' ? 'selected' : '' ?>>International</option>
          </select>
        </div>
        <div class="field"><label>ISBN / ISSN Number</label>
          <input class="input js-upper" name="isbn" maxlength="30" value="<?= e($editRecord['isbn'] ?? '') ?>" placeholder="e.g. 978-93-5019-123-4">
        </div>
        <div class="field"><label>Venue <span class="req">*</span></label>
          <input class="input" name="venue" maxlength="255" value="<?= e($editRecord['venue'] ?? '') ?>" placeholder="e.g. Chennai, India" required>
        </div>
        <div class="field"><label>Conference Date <span class="req">*</span> <span class="card-sub">(dd/mm/yyyy)</span></label>
          <input class="input" name="conference_date" type="date" value="<?= e($editRecord['conference_date'] ?? '') ?>" max="<?= app_ist_today() ?>" required>
        </div>
        <div class="field"><label>Year of Publication <span class="req">*</span></label>
          <select class="select" name="publication_year" required>
            <option value="" disabled <?= empty($editRecord['publication_year']) ? 'selected' : '' ?>>Select year</option>
            <?php foreach (publication_years() as $y): ?>
              <option value="<?= $y ?>" <?= ((string)($editRecord['publication_year'] ?? '') === (string)$y) ? 'selected' : '' ?>><?= $y ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="field"><label>DOI <span class="card-sub">(if available — e.g. 10.1234/ABC123)</span></label>
          <input class="input" name="doi" maxlength="255" value="<?= e($editRecord['doi'] ?? '') ?>" placeholder="10.1234/ABC123 or https://doi.org/10.1234/ABC123" autocomplete="off">
        </div>
        <div class="field"><label>Proceedings Link <span class="card-sub">(if available)</span></label>
          <input class="input" name="proceedings_link" type="url" value="<?= e($editRecord['proceedings_link'] ?? '') ?>" placeholder="https://...">
        </div>
        <div class="field" style="grid-column:span 2"><label>Co-Authors <span class="card-sub">(optional — other authors separated by commas)</span></label>
          <input class="input js-trim" name="co_authors" maxlength="500" value="<?= e($editRecord['co_authors'] ?? '') ?>" placeholder="e.g. Dr. A. Kumar, Prof. S. Devi">
        </div>
        <?php render_proof_field($editRecord, true); ?>

      <?php elseif ($selectedType === 'patent'): ?>
        <?php
          require_once __DIR__ . '/inc/patent_handler.php';
          $patentCategories = ['Patent Published', 'Patent Granted', 'Design', 'Copyrights'];
          $currCat = $editRecord['category'] ?? 'Patent Published';
          if ($currCat === 'Patent') $currCat = 'Patent Published';
          if ($currCat === 'Copyright') $currCat = 'Copyrights';
          $existingCoAuthors = !empty($editRecord['id']) ? patent_get_coauthors((int)$editRecord['id']) : [];
          $existingAttachments = !empty($editRecord['id']) ? patent_get_attachments((int)$editRecord['id']) : [];
        ?>
        <div class="field"><label>Category <span class="req">*</span></label>
          <select class="select" name="category" id="patentCategorySelect" required onchange="updatePatentLabels(this.value)">
            <?php foreach ($patentCategories as $pc): ?>
              <option value="<?= e($pc) ?>" <?= ($currCat === $pc) ? 'selected' : '' ?>><?= e($pc) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="field" style="grid-column:span 2"><label id="patentTitleLabel">Title of the Patent / Copyright / Design <span class="req">*</span></label><input class="input" name="title" value="<?= e($editRecord['title'] ?? '') ?>" required></div>
        <div class="field"><label id="patentNumberLabel">Patent / Registration Number <span class="req">*</span></label><input class="input" name="patent_number" value="<?= e($editRecord['patent_number'] ?? '') ?>" required></div>
        <div class="field"><label id="patentDateLabel">Date of Publication / Grant <span class="req">*</span> <span class="card-sub">(dd/mm/yyyy)</span></label><input class="input" name="publication_date" type="date" value="<?= e($editRecord['publication_date'] ?? '') ?>" max="<?= app_ist_today() ?>" required></div>
        
        <!-- Author Method / Co-Authors section: submitting faculty member is identified via auth -->
        <div class="field" style="grid-column:span 2; background:#F8FAFC; border:1px solid #E2E8F0; border-radius:8px; padding:16px;">
          <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:10px; flex-wrap:wrap; gap:8px;">
            <div>
              <label style="font-weight:700; font-size:13.5px; color:#1E293B; margin:0; display:flex; align-items:center; gap:6px;">
                <?= icon('users', 16) ?> Author Method / Co-Authors
              </label>
              <div class="card-sub" style="font-size:12px; color:#64748B; margin-top:2px;">
                Add one or more co-authors or co-inventors. (Submitting faculty member is logged in and recorded automatically).
              </div>
            </div>
            <button type="button" class="btn btn-sm btn-outline" onclick="addPatentCoAuthorField('')" style="display:inline-flex; align-items:center; gap:4px; font-weight:600;">
              <?= icon('plus', 13) ?> Add Co-Author (+)
            </button>
          </div>
          <div id="patentCoAuthorsList" style="display:flex; flex-direction:column; gap:8px;">
            <!-- Rendered via JS -->
          </div>
        </div>

        <!-- Document Link -->
        <div class="field" style="grid-column:span 2;">
          <label>Document Link <span class="req">*</span> <span class="card-sub">(Official patent office URL or registry web link starting with http:// or https://)</span></label>
          <input class="input" name="document_link" type="url" value="<?= e($editRecord['document_link'] ?? '') ?>" placeholder="https://..." required>
        </div>

        <!-- Proof / Attachments (Multiple Document Types: Patent Copy, Certificate, Supporting Document) -->
        <div class="field" style="grid-column:span 2; background:#F8FAFC; border:1px solid #E2E8F0; border-radius:8px; padding:16px;">
          <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:10px; flex-wrap:wrap; gap:8px;">
            <div>
              <label style="font-weight:700; font-size:13.5px; color:#1E293B; margin:0; display:flex; align-items:center; gap:6px;">
                <?= icon('paperclip', 16) ?> Proof / Attachments (Multiple Documents) <span class="req">*</span>
              </label>
              <div class="card-sub" style="font-size:12px; color:#64748B; margin-top:2px;">
                Upload official copies: Patent Copy, Certificate, or Supporting Documents. Allowed formats: PDF (.pdf), JPG, JPEG, PNG (max 2 MB per file).
              </div>
            </div>
            <button type="button" class="btn btn-sm btn-outline" onclick="addPatentAttachmentRow()" style="display:inline-flex; align-items:center; gap:4px; font-weight:600;">
              <?= icon('plus', 13) ?> Add Document (+)
            </button>
          </div>

          <?php if (!empty($existingAttachments)): ?>
            <div style="margin-bottom:12px; background:#fff; border:1px solid #E2E8F0; border-radius:6px; padding:12px;">
              <div style="font-size:12px; font-weight:700; color:#334155; margin-bottom:8px; text-transform:uppercase; letter-spacing:0.5px;">
                Existing Attachments on File
              </div>
              <div style="display:flex; flex-direction:column; gap:6px;">
                <?php foreach ($existingAttachments as $ea): ?>
                  <div style="display:flex; align-items:center; justify-content:space-between; background:#F8FAFC; border:1px solid #E2E8F0; border-radius:6px; padding:8px 12px; font-size:12.5px;">
                    <div style="display:flex; align-items:center; gap:10px;">
                      <label style="margin:0; display:inline-flex; align-items:center; gap:8px; cursor:pointer;">
                        <input type="checkbox" name="keep_attachments[]" value="<?= (int)$ea['id'] ?>" checked>
                        <span style="display:inline-block; padding:2px 8px; border-radius:4px; font-size:11px; font-weight:700; background:#E0E7FF; color:#3730A3;">
                          <?= e($ea['doc_type']) ?>
                        </span>
                        <strong style="color:#0F172A;"><?= e($ea['file_name']) ?></strong>
                      </label>
                    </div>
                    <div>
                      <a href="/proof.php?file=<?= urlencode($ea['file_path']) ?>" target="_blank" rel="noopener" class="btn btn-outline btn-sm" style="font-size:11px; height:26px; padding:2px 8px; display:inline-flex; align-items:center; gap:3px;">
                        <?= icon('external-link', 11) ?> View
                      </a>
                    </div>
                  </div>
                <?php endforeach; ?>
              </div>
              <div class="card-sub" style="font-size:11px; margin-top:6px; color:#64748B;">
                Uncheck any attachment above if you wish to remove it upon saving.
              </div>
            </div>
          <?php endif; ?>

          <div id="patentAttachmentsList" style="display:flex; flex-direction:column; gap:8px;">
            <!-- Dynamic attachment upload entries -->
          </div>
        </div>
        <script>
        var initialPatentCoAuthors = <?= json_encode(!empty($existingCoAuthors) ? array_values($existingCoAuthors) : []) ?>;
        var existingAttachmentsCount = <?= count($existingAttachments) ?>;

        function updatePatentLabels(cat) {
          var numLbl = document.getElementById('patentNumberLabel');
          var dateLbl = document.getElementById('patentDateLabel');
          var titleLbl = document.getElementById('patentTitleLabel');
          if (!numLbl || !dateLbl) return;
          if (cat === 'Patent Granted') {
            numLbl.innerHTML = 'Patent Grant Number <span class="req">*</span>';
            dateLbl.innerHTML = 'Date of Grant <span class="req">*</span> <span class="card-sub">(dd/mm/yyyy)</span>';
            if (titleLbl) titleLbl.innerHTML = 'Title of the Granted Patent <span class="req">*</span>';
          } else if (cat === 'Patent Published') {
            numLbl.innerHTML = 'Patent Application / Publication Number <span class="req">*</span>';
            dateLbl.innerHTML = 'Date of Publication <span class="req">*</span> <span class="card-sub">(dd/mm/yyyy)</span>';
            if (titleLbl) titleLbl.innerHTML = 'Title of the Published Patent <span class="req">*</span>';
          } else if (cat === 'Design') {
            numLbl.innerHTML = 'Design Registration Number <span class="req">*</span>';
            dateLbl.innerHTML = 'Date of Design Registration <span class="req">*</span> <span class="card-sub">(dd/mm/yyyy)</span>';
            if (titleLbl) titleLbl.innerHTML = 'Title of the Design <span class="req">*</span>';
          } else if (cat === 'Copyrights') {
            numLbl.innerHTML = 'Copyright Number / ROC Number <span class="req">*</span>';
            dateLbl.innerHTML = 'Date of Registration / Issue <span class="req">*</span> <span class="card-sub">(dd/mm/yyyy)</span>';
            if (titleLbl) titleLbl.innerHTML = 'Title of Work / Copyright <span class="req">*</span>';
          }
        }

        function addPatentCoAuthorField(val) {
          val = val || '';
          var list = document.getElementById('patentCoAuthorsList');
          if (!list) return;
          var rowId = 'pat_ca_' + Math.random().toString(36).substring(2, 9);
          var row = document.createElement('div');
          row.id = rowId;
          row.style.cssText = 'display:flex; gap:8px; align-items:center;';
          row.innerHTML = '<input type="text" name="co_authors[]" class="input" placeholder="Enter Co-Author / Co-Inventor Full Name" value="' + val.replace(/"/g, '&quot;') + '" style="flex-grow:1;">' +
            '<button type="button" class="btn btn-outline btn-sm" onclick="removePatentCoAuthorField(\'' + rowId + '\')" style="color:#DC2626; border-color:#FCA5A5; padding:6px 10px;" title="Remove Co-Author">&times; Remove</button>';
          list.appendChild(row);
        }

        function removePatentCoAuthorField(rowId) {
          var el = document.getElementById(rowId);
          if (el) el.remove();
        }

        function addPatentAttachmentRow(defaultType) {
          defaultType = defaultType || 'Patent Copy';
          var list = document.getElementById('patentAttachmentsList');
          if (!list) return;
          var rowId = 'pat_att_' + Math.random().toString(36).substring(2, 9);
          var row = document.createElement('div');
          row.id = rowId;
          row.style.cssText = 'display:flex; gap:10px; align-items:center; background:#fff; padding:8px 12px; border:1px solid #CBD5E1; border-radius:6px; flex-wrap:wrap;';
          
          var isFirstUpload = list.children.length === 0 && existingAttachmentsCount === 0;
          var reqAttr = isFirstUpload ? 'required' : '';

          row.innerHTML = '<div style="width:180px; flex-shrink:0;">' +
              '<select class="select" name="patent_doc_types[]" style="width:100%;">' +
                '<option value="Patent Copy"' + (defaultType === 'Patent Copy' ? ' selected' : '') + '>Patent Copy</option>' +
                '<option value="Certificate"' + (defaultType === 'Certificate' ? ' selected' : '') + '>Certificate</option>' +
                '<option value="Supporting Document"' + (defaultType === 'Supporting Document' ? ' selected' : '') + '>Supporting Document</option>' +
              '</select>' +
            '</div>' +
            '<div style="flex-grow:1; min-width:220px;">' +
              '<input type="file" name="patent_files[]" class="input" accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png" ' + reqAttr + ' style="width:100%;">' +
            '</div>' +
            '<div>' +
              '<button type="button" class="btn btn-outline btn-sm" onclick="removePatentAttachmentRow(\'' + rowId + '\')" style="color:#DC2626; border-color:#FCA5A5; padding:6px 10px;" title="Remove Document">&times; Remove</button>' +
            '</div>';
          list.appendChild(row);
        }

        function removePatentAttachmentRow(rowId) {
          var el = document.getElementById(rowId);
          if (el) el.remove();
        }

        document.addEventListener('DOMContentLoaded', function() {
          var sel = document.getElementById('patentCategorySelect');
          if (sel) updatePatentLabels(sel.value);

          // Preload co-authors if editing
          if (initialPatentCoAuthors && initialPatentCoAuthors.length > 0) {
            for (var i = 0; i < initialPatentCoAuthors.length; i++) {
              addPatentCoAuthorField(initialPatentCoAuthors[i]);
            }
          }

          // If no existing attachments on file, add one initial attachment row
          if (existingAttachmentsCount === 0) {
            addPatentAttachmentRow('Patent Copy');
          }
        });
        </script>

      <?php elseif ($selectedType === 'fdp'): ?>
        <?php
          $evTypeLabelMap = [
            'FDP' => 'Name of the FDP',
            'Workshop' => 'Name of the Workshop',
            'Seminar' => 'Name of the Seminar',
            'STTP' => 'Name of the STTP',
            'Training' => 'Name of the Training Programme',
            'Conference' => 'Name of the Conference',
          ];
          $currentEvType = $editRecord['event_type'] ?? 'FDP';
          if (!array_key_exists($currentEvType, $evTypeLabelMap)) {
              $currentEvType = 'FDP';
          }
          $currentTitleLabel = $evTypeLabelMap[$currentEvType] ?? 'Name of the ' . $currentEvType;
          $evTypes = ['Conference', 'FDP', 'Workshop', 'Seminar', 'STTP', 'Training'];
        ?>
        <div class="field"><label>Faculty Name <span class="req">*</span></label>
          <input class="input" name="faculty_name" value="<?= e($editRecord['faculty_name'] ?? $user['name']) ?>" required>
        </div>
        <?php render_dept_field($user, $departments, 'Department', true); ?>
        <?php render_academic_year_field(); ?>
        <?php render_exam_session_field($effectiveYear, 'Academic Session'); ?>
        <div class="field"><label for="fdp_event_type">Event Type <span class="req">*</span></label>
          <select class="select" name="event_type" id="fdp_event_type" required>
            <?php foreach ($evTypes as $et): ?>
              <option value="<?= e($et) ?>"<?= $et === $currentEvType ? ' selected' : '' ?>><?= e($et) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="field" style="grid-column:span 2"><label id="fdp_title_label"><span class="js-fdp-title-label-text"><?= e($currentTitleLabel) ?></span> <span class="req">*</span></label>
          <input class="input" name="title" id="fdp_title_input" value="<?= e($editRecord['title'] ?? '') ?>" required>
        </div>
        <div class="field"><label>Mode <span class="req">*</span></label>
          <select class="select" name="mode" required>
            <?php foreach (['Online', 'Offline', 'Hybrid'] as $m): ?>
              <option value="<?= e($m) ?>"<?= ($editRecord['mode'] ?? '') === $m ? ' selected' : '' ?>><?= e($m) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="field"><label>Organized By <span class="req">*</span> <span class="card-sub">(Institution / Agency)</span></label>
          <input class="input" name="organized_by" value="<?= e($editRecord['organized_by'] ?? '') ?>" required>
        </div>
        <div class="field"><label for="fdp_from_date">From Date <span class="req">*</span> <span class="card-sub">(dd/mm/yyyy)</span></label>
          <input class="input" name="from_date" id="fdp_from_date" type="date" value="<?= e($editRecord['from_date'] ?? '') ?>" max="<?= app_ist_today() ?>" required>
        </div>
        <div class="field"><label for="fdp_to_date">To Date <span class="req">*</span> <span class="card-sub">(dd/mm/yyyy)</span></label>
          <input class="input" name="to_date" id="fdp_to_date" type="date" value="<?= e($editRecord['to_date'] ?? '') ?>" max="<?= app_ist_today() ?>" required>
        </div>
        <div class="field"><label for="fdp_duration">Duration <span class="req">*</span> <span class="card-sub">(Calculated automatically)</span></label>
          <input class="input" name="duration" id="fdp_duration" value="<?= e($editRecord['duration'] ?? '') ?>" readonly placeholder="Auto-calculated from dates" style="background:#f8fafc; font-weight:600;" required>
          <div id="fdp_duration_error" style="color:var(--danger, #ef4444); font-size:12px; margin-top:4px; display:none;"></div>
        </div>
        <?php 
          $fdpAttConfig = $activeSection['attachment_config'] ?? [];
          if (empty($fdpAttConfig['label']) || $fdpAttConfig['label'] === 'Proof / Attachment') {
              $fdpAttConfig['label'] = 'Upload Certificate';
          }
          render_proof_field($editRecord, true, $fdpAttConfig); 
        ?>
        <div class="field" style="grid-column:span 2"><label for="fdp_certificate_link">Certificate Link (Optional) <span class="card-sub">(https://...)</span></label>
          <input class="input" name="certificate_link" id="fdp_certificate_link" type="url" value="<?= e($editRecord['certificate_link'] ?? '') ?>" placeholder="https://example.com/certificate.pdf">
        </div>

      <?php elseif ($selectedType === 'mou'): ?>
        <?php render_dept_field($user, $departments, 'Department', true); ?>
        <?php render_academic_year_field(); ?>
        <?php render_exam_session_field($effectiveYear, 'Academic Session'); ?>
        <div class="field"><label>Signed Date <span class="req">*</span> <span class="card-sub">(dd/mm/yyyy)</span></label><input class="input" name="signed_date" type="date" value="<?= e($editRecord['signed_date'] ?? '') ?>" max="<?= app_ist_today() ?>" required></div>
        <div class="field" style="grid-column:span 2"><label>Name &amp; Address of the Collaborating Body <span class="req">*</span> <span class="card-sub">(Industry / Institution / Agency)</span></label><input class="input" name="organization" value="<?= e($editRecord['organization'] ?? '') ?>" required></div>
        <div class="field"><label>Valid upto <span class="req">*</span> <span class="card-sub">(dd/mm/yyyy)</span></label><input class="input" name="valid_upto" type="date" value="<?= e($editRecord['valid_upto'] ?? '') ?>" required></div>
        <div class="field" style="grid-column:span 2"><label>Purpose of Collaboration <span class="req">*</span></label><input class="input" name="purpose" value="<?= e($editRecord['purpose'] ?? '') ?>" required></div>
        <div class="field"><label>Document Link <span class="req">*</span></label><input class="input" name="document_link" type="url" value="<?= e($editRecord['document_link'] ?? '') ?>" required></div>

      <?php elseif ($selectedType === 'event'): ?>
        <?php render_dept_field($user, $departments, 'Department', true); ?>
        <?php render_academic_year_field(); ?>
        <?php render_exam_session_field($effectiveYear); ?>
        <div class="field"><label>Date <span class="req">*</span> <span class="card-sub">(dd/mm/yyyy)</span></label><input class="input" name="event_date" type="date" max="<?= app_ist_today() ?>" required></div>
        <div class="field" style="grid-column:span 2"><label>Event Title <span class="req">*</span></label><input class="input" name="event_title" required></div>
        <div class="field"><label>Event Type <span class="req">*</span></label>
          <select class="select js-other" name="event_type" data-other="event_type_other" required><option>Seminar</option><option>Workshop</option><option>Webinar</option><option>FDP</option><option>Conference</option><option>Symposium</option><option>Guest Lecture</option><option>Others</option></select>
          <input class="input js-other-text" name="event_type_other" placeholder="Specify the event type" style="margin-top:8px;display:none"></div>
        <?php render_event_mode_fields(); ?>
        <div class="field" style="grid-column:span 2"><label>Chief Guest / Resource Person <span class="req">*</span> <span class="card-sub">— Name &amp; Designation (with Contact Details)</span></label><input class="input" name="resource_person" required></div>
        <div class="field"><label>No. of Participants <span class="req">*</span></label><input class="input" name="participants" type="number" min="1" required></div>
        <div class="field"><label>Sponsorship <span class="req">*</span> <span class="card-sub">(if any, write N/A if none)</span></label><input class="input" name="sponsorship" required></div>
        <div class="field" style="grid-column:span 2"><label>Web Link to Event Report <span class="req">*</span></label><input class="input" name="report_link" type="url" required></div>

      <?php elseif ($selectedType === 'nptel'): ?>
        <?php
          // Classification follows the participant, never the uploader.
          $nptelFaculty = nptel_participant_faculty($user);
          $nptelDepts   = nptel_student_departments($user, $departments);
          $nptelOwnDept = null;
          foreach ($nptelDepts as $nd) {
              if (department_names_match($nd, $user['department'] ?? '')) { $nptelOwnDept = $nd; break; }
          }
        ?>
        <div class="field"><label>Participant Type (Category) <span class="req">*</span> <span class="card-sub">— who earned the certificate</span></label>
          <select class="select" name="category" id="nptelType" required>
            <option value="" disabled selected>Select Faculty or Student</option>
            <?php foreach (nptel_participant_types() as $pt): ?>
              <option value="<?= e($pt) ?>"><?= e($pt) ?></option>
            <?php endforeach; ?>
          </select></div>
        <?php render_academic_year_field(); ?>
        <?php render_exam_session_field($effectiveYear); ?>

        <div class="field js-nptel-part" data-for="Faculty" hidden><label>Faculty Participant <span class="req">*</span></label>
          <select class="select" name="participant_user_id" id="nptelFaculty">
            <?php if (count($nptelFaculty) !== 1): ?><option value="">Select faculty member</option><?php endif; ?>
            <?php foreach ($nptelFaculty as $nf): ?>
              <option value="<?= (int) $nf['id'] ?>" data-dept="<?= e($nf['department'] ?? '') ?>"><?= e($nf['name'] . ' — ' . ($nf['department'] ?: 'No dept') . ' (' . $nf['role'] . ')') ?></option>
            <?php endforeach; ?>
          </select></div>
        <div class="field js-nptel-part" data-for="Faculty" hidden><label>Department <span class="card-sub">— the faculty member's</span></label>
          <input class="input" id="nptelFacultyDept" readonly style="background:var(--bg-subtle, #f3f4f6); cursor:not-allowed;"></div>

        <div class="field js-nptel-part" data-for="Student" hidden><label>Student Register No. <span class="req">*</span></label>
          <input class="input" name="reg_no" maxlength="30" placeholder="e.g. 311522104001"></div>
        <div class="field js-nptel-part" data-for="Student" hidden><label>Student Name <span class="req">*</span></label>
          <input class="input" name="candidate_name"></div>
        <div class="field js-nptel-part" data-for="Student" hidden><label>Student's Department <span class="req">*</span></label>
          <select class="select" name="department">
            <?php foreach ($nptelDepts as $nd): ?>
              <option value="<?= e($nd) ?>" <?= $nd === $nptelOwnDept ? 'selected' : '' ?>><?= e($nd) ?></option>
            <?php endforeach; ?>
          </select></div>

        <div class="field" style="grid-column:span 2"><label>Course Title <span class="req">*</span></label><input class="input" name="course_title" required></div>
        <div class="field"><label>Session <span class="req">*</span></label><input class="input" name="session" placeholder="e.g. Jul 2025 - Dec 2025" required></div>
        <div class="field"><label>Grade <span class="req">*</span></label>
          <select class="select" name="grade" required>
            <option value="" disabled selected>Select grade</option>
            <?php foreach (nptel_grades() as $g): ?>
              <option value="<?= e($g) ?>"><?= e($g) ?></option>
            <?php endforeach; ?>
          </select></div>
        <div class="field"><label>NPTEL Topper <span class="req">*</span></label>
          <select class="select" name="is_topper" required>
            <option value="" disabled selected>Select Yes or No</option>
            <option value="1">Yes</option>
            <option value="0">No</option>
          </select></div>
        <div class="field" style="grid-column:span 2"><label>Certificate Link <span class="req">*</span></label><input class="input" name="certificate_link" type="url" required></div>

        <script>
        (function () {
          var type = document.getElementById('nptelType');
          var fac  = document.getElementById('nptelFaculty');
          var dept = document.getElementById('nptelFacultyDept');
          if (!type) return;
          // Only the chosen participant's fields are shown, required and submitted.
          function sync() {
            document.querySelectorAll('.js-nptel-part').forEach(function (box) {
              var on = box.getAttribute('data-for') === type.value;
              box.hidden = !on;
              box.querySelectorAll('input, select').forEach(function (el) {
                el.disabled = !on;
                if (el.name) el.required = on;
              });
            });
            if (fac && dept) {
              var opt = fac.options[fac.selectedIndex];
              dept.value = opt ? (opt.getAttribute('data-dept') || '') : '';
            }
          }
          type.addEventListener('change', sync);
          if (fac) fac.addEventListener('change', sync);
          sync();
          // Run again once an edit or saved draft has filled the form in.
          document.addEventListener('DOMContentLoaded', function () { setTimeout(sync, 0); });
        })();
        </script>

      <?php elseif ($selectedType === 'internship'): ?>
        <div class="field"><label>Reg. No <span class="req">*</span></label><input class="input" name="reg_no" value="<?= e($editRecord['reg_no'] ?? '') ?>" required></div>
        <div class="field"><label>Name of the student <span class="req">*</span></label><input class="input" name="student_name" value="<?= e($editRecord['student_name'] ?? '') ?>" required></div>
        <?php render_dept_field($user, $departments, 'Dept / Branch', true); ?>
        <?php render_academic_year_field(); ?>
        <?php render_exam_session_field($effectiveYear); ?>
        <div class="field" style="grid-column:span 2"><label>Title of Internship <span class="req">*</span></label><input class="input" name="title" value="<?= e($editRecord['title'] ?? '') ?>" required></div>
        <div class="field" style="grid-column:span 2"><label>Industry/Institution Name &amp; Address <span class="req">*</span></label><input class="input" name="industry" value="<?= e($editRecord['industry'] ?? '') ?>" required></div>
        <div class="field"><label>Duration <span class="req">*</span></label><input class="input" name="duration" value="<?= e($editRecord['duration'] ?? '') ?>" placeholder="e.g. 1 month" required></div>
        <div class="field"><label>No. of Days <span class="req">*</span></label><input class="input" name="days" value="<?= e($editRecord['days'] ?? '') ?>" type="number" min="1" required></div>
        <div class="field" style="grid-column:span 2"><label>Link to the Certificate / Document <span class="req">*</span></label><input class="input" name="certificate_link" value="<?= e($editRecord['certificate_link'] ?? '') ?>" type="url" required></div>

      <?php elseif ($selectedType === 'placement'): ?>
        <?php render_dept_field($user, $departments, 'Dept / Branch', true); ?>
        <?php render_academic_year_field(); ?>
        <div class="field">
          <label for="academic_session">Academic Session <span class="req">*</span></label>
          <select class="select" id="academic_session" name="academic_session" required>
            <?php
              $ayList = academic_years();
              $currSess = $editRecord['academic_session'] ?? $editRecord['exam_session'] ?? $effectiveYear;
              if (!empty($currSess) && !in_array($currSess, $ayList, true)) {
                  echo '<option value="' . e($currSess) . '" selected>' . e($currSess) . '</option>';
              }
              foreach ($ayList as $ay):
                $sel = ($ay === $currSess) ? ' selected' : '';
            ?>
              <option value="<?= e($ay) ?>"<?= $sel ?>><?= e($ay) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="field"><label>Reg. No <span class="req">*</span></label><input class="input" name="reg_no" required></div>
        <div class="field"><label>Student Name <span class="req">*</span></label><input class="input" name="student_name" required></div>
        <div class="field">
          <label for="job_title">Job Role <span class="req">*</span></label>
          <select class="select js-other" id="job_title" name="job_title" data-other="job_title_other" required>
            <option value="">Select Job Role</option>
            <?php
              $roles = placement_job_roles();
              $currRole = $editRecord['job_title'] ?? '';
              $foundInList = false;
              foreach ($roles as $r) {
                  $sel = (strcasecmp($r, $currRole) === 0) ? ' selected' : '';
                  if ($sel) $foundInList = true;
                  echo '<option value="' . e($r) . '"' . $sel . '>' . e($r) . '</option>';
              }
              if (!empty($currRole) && !$foundInList && $currRole !== 'Others') {
                  echo '<option value="' . e($currRole) . '" selected>' . e($currRole) . '</option>';
              }
            ?>
          </select>
          <input class="input js-other-text" name="job_title_other" placeholder="Specify Job Role" style="margin-top:8px; display:none;">
        </div>
        <div class="field"><label>Mode <span class="req">*</span> <span class="card-sub">(On Campus / Off Campus)</span></label><select class="select" name="mode" required><option>On Campus</option><option>Off Campus</option></select></div>
        <div class="field" style="grid-column:span 2"><label>Company Name &amp; Address <span class="req">*</span> <span class="card-sub">(with Contact Details)</span></label><input class="input" name="company" required></div>
        <div class="field">
          <label for="pay_scale">Pay Scale <span class="req">*</span></label>
          <div class="input-suffix-wrapper" style="position:relative; display:flex; align-items:center;">
            <input class="input" id="pay_scale" name="pay_scale" type="number" step="any" min="0.01" placeholder="e.g. 7.5" required style="padding-right:58px;" value="<?= e(!empty($editRecord['pay_scale']) ? (is_numeric($editRecord['pay_scale']) ? $editRecord['pay_scale'] : preg_replace('/[^0-9.]/', '', $editRecord['pay_scale'])) : '') ?>">
            <span class="input-suffix-tag" style="position:absolute; right:14px; font-size:12px; font-weight:700; color:var(--ink-muted, #64748B); pointer-events:none; background:var(--surface, #fff); padding-left:4px; letter-spacing:0.5px;">LPA</span>
          </div>
        </div>
        <div class="field" style="grid-column:span 2"><label>Web Link to Appointment Order <span class="req">*</span></label><input class="input" name="appointment_order_link" type="url" required></div>

      <?php elseif ($selectedType === 'nss'): ?>
        <?php render_dept_field($user, $departments, 'Department', true); ?>
        <?php render_academic_year_field(); ?>
        <div class="field">
          <label for="academic_session">Academic Session <span class="req">*</span></label>
          <select class="select" id="academic_session" name="academic_session" required>
            <?php
              $currNssSess = $editRecord['academic_session'] ?? $editRecord['exam_session'] ?? $effectiveYear;
              foreach (academic_years() as $ay):
            ?>
              <option value="<?= e($ay) ?>" <?= $ay === $currNssSess ? 'selected' : '' ?>><?= e($ay) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="field"><label>Date <span class="req">*</span> <span class="card-sub">(dd/mm/yyyy)</span></label><input class="input" name="activity_date" type="date" max="<?= app_ist_today() ?>" required></div>
        <div class="field">
          <label for="activity_type">Activity Type <span class="req">*</span></label>
          <select class="select" id="activity_type" name="activity_type" required>
            <?php
              $currActType = $editRecord['activity_type'] ?? 'NSS';
              foreach (nss_activity_types() as $actType):
            ?>
              <option value="<?= e($actType) ?>" <?= $actType === $currActType ? 'selected' : '' ?>><?= e($actType) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="field" style="grid-column:span 2"><label>Name of the Activity <span class="req">*</span></label><input class="input" name="activity_name" required></div>
        <div class="field"><label>Venue <span class="req">*</span></label><input class="input" name="venue" required></div>
        <div class="field"><label>No. of Students Participated <span class="req">*</span></label><input class="input" name="participants" type="number" min="1" required></div>
        <div class="field" style="grid-column:span 2"><label>Name of External Agency / Member Involved <span class="req">*</span> <span class="card-sub">— Name &amp; Designation (with Contact Details)</span></label><input class="input" name="external_agency" required></div>
        <div class="field" style="grid-column:span 2"><label>Web Link to Event Report <span class="req">*</span></label><input class="input" name="report_link" type="url" required></div>

      <?php elseif ($selectedType === 'online_course'): ?>
        <?php render_dept_field($user, $departments, 'Department', true); ?>
        <?php render_academic_year_field(); ?>
        <?php render_exam_session_field($effectiveYear); ?>
        <div class="field"><label>Candidate Name <span class="req">*</span></label><input class="input" name="candidate_name" required></div>
        <div class="field"><label>Category <span class="req">*</span></label><select class="select" name="category" required><option>Faculty</option><option>Student</option></select></div>
        <div class="field" style="grid-column:span 2"><label>Course Title <span class="req">*</span></label><input class="input" name="course_title" required></div>
        <div class="field"><label>Provider <span class="req">*</span> <span class="card-sub">(Coursera / NPTEL / Udemy / …)</span></label><input class="input" name="provider" required></div>
        <div class="field"><label>Duration <span class="req">*</span></label><input class="input" name="duration" placeholder="e.g. 8 weeks" required></div>
        <div class="field"><label>Month &amp; Year <span class="req">*</span> <span class="card-sub">(mm/yyyy)</span></label><input class="input" name="month_year" placeholder="e.g. 03/2026" required></div>
        <div class="field"><label>Certificate Link <span class="req">*</span></label><input class="input" name="certificate_link" type="url" required></div>

      <?php elseif ($selectedType === 'co_curricular'): ?>
        <?php render_dept_field($user, $departments, 'Dept / Branch', true); ?>
        <?php render_academic_year_field(); ?>
        <?php render_academic_session_field($effectiveYear, $editRecord['academic_session'] ?? $editRecord['exam_session'] ?? null); ?>
        <div class="field"><label>Reg. No <span class="req">*</span></label><input class="input" name="reg_no" value="<?= e($editRecord['reg_no'] ?? '') ?>" required></div>
        <div class="field"><label>Name of the Student <span class="req">*</span></label><input class="input" name="student_name" value="<?= e($editRecord['student_name'] ?? '') ?>" required></div>
        <div class="field" style="grid-column:span 2"><label>Name of the Function / Programme <span class="req">*</span></label><input class="input" name="function_name" value="<?= e($editRecord['function_name'] ?? '') ?>" required></div>
        <div class="field"><label>Name of the Event <span class="req">*</span></label><input class="input" name="event_name" value="<?= e($editRecord['event_name'] ?? '') ?>" required></div>
        <div class="field">
          <label for="co_event_type">Event Type <span class="req">*</span></label>
          <?php
            $coTypes = ['Symposium', 'Hackathon', 'Ideathon', 'Others'];
            $currCoType = $editRecord['event_type'] ?? '';
            $isCustomCo = !empty($currCoType) && !in_array($currCoType, ['Symposium', 'Hackathon', 'Ideathon'], true);
          ?>
          <select class="select js-co-event-type" id="co_event_type" name="event_type" required>
            <option value="">Select Event Type</option>
            <?php foreach ($coTypes as $opt):
              $sel = ($currCoType === $opt || ($opt === 'Others' && $isCustomCo)) ? 'selected' : '';
            ?>
              <option value="<?= e($opt) ?>" <?= $sel ?>><?= e($opt) ?></option>
            <?php endforeach; ?>
          </select>
          <div class="js-other-event-wrap" style="margin-top:8px; display:<?= ($currCoType === 'Others' || $isCustomCo) ? 'block' : 'none' ?>;">
            <label style="font-size:12px; font-weight:600; color:var(--ink-muted,#64748b);">Other Event Type <span class="req">*</span></label>
            <input class="input js-other-event-input" name="other_event_type" placeholder="Enter event type" value="<?= e($editRecord['other_event_type'] ?? ($isCustomCo ? $currCoType : '')) ?>" <?= ($currCoType === 'Others' || $isCustomCo) ? 'required' : '' ?>>
          </div>
        </div>
        <div class="field"><label>Date of the Event <span class="req">*</span> <span class="card-sub">(dd/mm/yyyy)</span></label><input class="input" name="event_date" type="date" value="<?= e($editRecord['event_date'] ?? '') ?>" max="<?= app_ist_today() ?>" required></div>
        <div class="field">
          <label>Team / Individual <span class="req">*</span></label>
          <select class="select js-team-toggle" name="team_individual" required>
            <option value="Individual" <?= ($editRecord['team_individual'] ?? 'Individual') === 'Individual' ? 'selected' : '' ?>>Individual</option>
            <option value="Team" <?= ($editRecord['team_individual'] ?? '') === 'Team' ? 'selected' : '' ?>>Team</option>
          </select>
        </div>
        <div class="field js-team-section" style="grid-column:span 2; display:<?= ($editRecord['team_individual'] ?? '') === 'Team' ? 'block' : 'none' ?>; background:var(--bg-subtle, #f8fafc); border:1px solid var(--border, #e2e8f0); border-radius:10px; padding:16px; margin-top:8px;">
          <div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:12px; flex-wrap:wrap; gap:8px;">
            <div>
              <strong style="font-size:14px; color:var(--ink, #1e293b);">Team Members (Additional Participating Students)</strong>
              <div class="card-sub" style="font-size:12px; margin-top:2px;">Add each student member of the team below.</div>
            </div>
            <button type="button" class="btn btn-secondary btn-sm js-add-member-btn" style="height:32px; font-size:12px; display:inline-flex; align-items:center; gap:6px;">
              <?= icon('plus', 13) ?> + Add Team Member
            </button>
          </div>
          <div class="js-members-container" style="display:flex; flex-direction:column; gap:10px;">
            <?php
              $existingMembers = [];
              if (!empty($editRecord['team_members'])) {
                  $existingMembers = json_decode($editRecord['team_members'], true) ?: [];
              }
              if (!empty($existingMembers)):
                foreach ($existingMembers as $mIdx => $m):
            ?>
              <div class="js-member-row" style="display:grid; grid-template-columns: 1fr 1fr 1fr auto; gap:10px; align-items:end; background:var(--surface, #ffffff); border:1px solid var(--border, #e2e8f0); border-radius:8px; padding:10px 12px; margin-top:6px;">
                <div>
                  <label style="font-size:11px; font-weight:600; color:var(--ink-muted,#64748b);">Member <span class="js-member-num"><?= $mIdx + 1 ?></span> Reg. No <span class="req">*</span></label>
                  <input class="input" name="team_member_reg_no[]" value="<?= e($m['reg_no'] ?? '') ?>" placeholder="e.g. 21CS001" required>
                </div>
                <div>
                  <label style="font-size:11px; font-weight:600; color:var(--ink-muted,#64748b);">Student Name <span class="req">*</span></label>
                  <input class="input" name="team_member_name[]" value="<?= e($m['name'] ?? '') ?>" placeholder="e.g. Student Name" required>
                </div>
                <div>
                  <label style="font-size:11px; font-weight:600; color:var(--ink-muted,#64748b);">Department</label>
                  <input class="input" name="team_member_dept[]" value="<?= e($m['department'] ?? '') ?>" placeholder="e.g. CSE / IT">
                </div>
                <div>
                  <button type="button" class="btn btn-ghost btn-sm js-remove-member-btn" style="color:var(--danger, #dc2626); height:36px; padding:0 10px;" title="Remove Member">
                    <?= icon('trash', 13) ?> Remove
                  </button>
                </div>
              </div>
            <?php
                endforeach;
              endif;
            ?>
          </div>
        </div>
        <div class="field"><label>Level <span class="req">*</span></label><select class="select" name="level_secured" required><option <?= ($editRecord['level_secured'] ?? '') === 'University' ? 'selected' : '' ?>>University</option><option <?= ($editRecord['level_secured'] ?? '') === 'State' ? 'selected' : '' ?>>State</option><option <?= ($editRecord['level_secured'] ?? '') === 'National' ? 'selected' : '' ?>>National</option><option <?= ($editRecord['level_secured'] ?? '') === 'International' ? 'selected' : '' ?>>International</option></select></div>
        <div class="field"><label>Position Secured <span class="req">*</span></label><input class="input" name="position_secured" placeholder="e.g. First / Winner / Participant" value="<?= e($editRecord['position_secured'] ?? '') ?>" required></div>
        <div class="field" style="grid-column:span 2"><label>Name of the Organising Institution <span class="req">*</span></label><input class="input" name="organising_institution" value="<?= e($editRecord['organising_institution'] ?? '') ?>" required></div>
        <div class="field" style="grid-column:span 2"><label>Other Details / Remarks</label><textarea class="input" name="other_details" rows="3" placeholder="Enter any additional details, remarks, or notes..."><?= e($editRecord['other_details'] ?? '') ?></textarea></div>
        <div class="field" style="grid-column:span 2"><label>Link to the Certificate / Document <span class="req">*</span></label><input class="input" name="certificate_link" type="url" value="<?= e($editRecord['certificate_link'] ?? '') ?>" required></div>

      <?php elseif ($selectedType === 'extra_curricular'): ?>
        <?php render_dept_field($user, $departments, 'Dept / Branch', true); ?>
        <?php render_academic_year_field(); ?>
        <?php render_academic_session_field($effectiveYear, $editRecord['academic_session'] ?? $editRecord['exam_session'] ?? null); ?>
        <div class="field"><label>Reg. No <span class="req">*</span></label><input class="input" name="reg_no" value="<?= e($editRecord['reg_no'] ?? '') ?>" required></div>
        <div class="field"><label>Student Name <span class="req">*</span></label><input class="input" name="student_name" value="<?= e($editRecord['student_name'] ?? '') ?>" required></div>
        <div class="field" style="grid-column:span 2"><label>Name of the Function / Programme <span class="req">*</span></label><input class="input" name="function_name" value="<?= e($editRecord['function_name'] ?? '') ?>" required></div>
        <div class="field"><label>Name of the Event <span class="req">*</span></label><input class="input" name="event_name" value="<?= e($editRecord['event_name'] ?? '') ?>" required></div>
        <div class="field">
          <label for="activity_type">Activity Type <span class="req">*</span></label>
          <select class="select" id="activity_type" name="activity_type" required>
            <option value="">Select Activity Type</option>
            <option value="Sports" <?= ($editRecord['activity_type'] ?? '') === 'Sports' ? 'selected' : '' ?>>Sports</option>
            <option value="Cultural" <?= ($editRecord['activity_type'] ?? '') === 'Cultural' ? 'selected' : '' ?>>Cultural</option>
          </select>
        </div>
        <div class="field"><label>Date of the Event <span class="req">*</span> <span class="card-sub">(dd/mm/yyyy)</span></label><input class="input" name="event_date" type="date" value="<?= e($editRecord['event_date'] ?? '') ?>" max="<?= app_ist_today() ?>" required></div>
        <div class="field">
          <label>Team / Individual <span class="req">*</span></label>
          <select class="select js-team-toggle" name="team_individual" required>
            <option value="Individual" <?= ($editRecord['team_individual'] ?? 'Individual') === 'Individual' ? 'selected' : '' ?>>Individual</option>
            <option value="Team" <?= ($editRecord['team_individual'] ?? '') === 'Team' ? 'selected' : '' ?>>Team</option>
          </select>
        </div>
        <div class="field js-team-section" style="grid-column:span 2; display:<?= ($editRecord['team_individual'] ?? '') === 'Team' ? 'block' : 'none' ?>; background:var(--bg-subtle, #f8fafc); border:1px solid var(--border, #e2e8f0); border-radius:10px; padding:16px; margin-top:8px;">
          <div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:12px; flex-wrap:wrap; gap:8px;">
            <div>
              <strong style="font-size:14px; color:var(--ink, #1e293b);">Team Members (Additional Participating Students)</strong>
              <div class="card-sub" style="font-size:12px; margin-top:2px;">Add each student member of the team below.</div>
            </div>
            <button type="button" class="btn btn-secondary btn-sm js-add-member-btn" style="height:32px; font-size:12px; display:inline-flex; align-items:center; gap:6px;">
              <?= icon('plus', 13) ?> + Add Team Member
            </button>
          </div>
          <div class="js-members-container" style="display:flex; flex-direction:column; gap:10px;">
            <?php
              $existingMembers = [];
              if (!empty($editRecord['team_members'])) {
                  $existingMembers = json_decode($editRecord['team_members'], true) ?: [];
              }
              if (!empty($existingMembers)):
                foreach ($existingMembers as $mIdx => $m):
            ?>
              <div class="js-member-row" style="display:grid; grid-template-columns: 1fr 1fr 1fr auto; gap:10px; align-items:end; background:var(--surface, #ffffff); border:1px solid var(--border, #e2e8f0); border-radius:8px; padding:10px 12px; margin-top:6px;">
                <div>
                  <label style="font-size:11px; font-weight:600; color:var(--ink-muted,#64748b);">Member <span class="js-member-num"><?= $mIdx + 1 ?></span> Reg. No <span class="req">*</span></label>
                  <input class="input" name="team_member_reg_no[]" value="<?= e($m['reg_no'] ?? '') ?>" placeholder="e.g. 21CS001" required>
                </div>
                <div>
                  <label style="font-size:11px; font-weight:600; color:var(--ink-muted,#64748b);">Student Name <span class="req">*</span></label>
                  <input class="input" name="team_member_name[]" value="<?= e($m['name'] ?? '') ?>" placeholder="e.g. Student Name" required>
                </div>
                <div>
                  <label style="font-size:11px; font-weight:600; color:var(--ink-muted,#64748b);">Department</label>
                  <input class="input" name="team_member_dept[]" value="<?= e($m['department'] ?? '') ?>" placeholder="e.g. CSE / IT">
                </div>
                <div>
                  <button type="button" class="btn btn-ghost btn-sm js-remove-member-btn" style="color:var(--danger, #dc2626); height:36px; padding:0 10px;" title="Remove Member">
                    <?= icon('trash', 13) ?> Remove
                  </button>
                </div>
              </div>
            <?php
                endforeach;
              endif;
            ?>
          </div>
        </div>
        <div class="field"><label>Level <span class="req">*</span></label><select class="select" name="level_secured" required><option <?= ($editRecord['level_secured'] ?? '') === 'University' ? 'selected' : '' ?>>University</option><option <?= ($editRecord['level_secured'] ?? '') === 'State' ? 'selected' : '' ?>>State</option><option <?= ($editRecord['level_secured'] ?? '') === 'National' ? 'selected' : '' ?>>National</option><option <?= ($editRecord['level_secured'] ?? '') === 'International' ? 'selected' : '' ?>>International</option></select></div>
        <div class="field"><label>Position Secured <span class="req">*</span></label><input class="input" name="position_secured" placeholder="e.g. First / Winner / Participant" value="<?= e($editRecord['position_secured'] ?? '') ?>" required></div>
        <div class="field" style="grid-column:span 2"><label>Name of the Organising Institution <span class="req">*</span></label><input class="input" name="organising_institution" value="<?= e($editRecord['organising_institution'] ?? '') ?>" required></div>
        <div class="field" style="grid-column:span 2"><label>Other Details</label><textarea class="input" name="other_details" rows="3" placeholder="Enter any additional information about the activity..."><?= e($editRecord['other_details'] ?? '') ?></textarea></div>
        <div class="field" style="grid-column:span 2"><label>Link to the Certificate / Document <span class="req">*</span></label><input class="input" name="certificate_link" type="url" value="<?= e($editRecord['certificate_link'] ?? '') ?>" required></div>

      <?php elseif ($selectedType === 'student_achievement'): ?>
        <?php render_dept_field($user, $departments, 'Dept / Branch', true); ?>
        <?php render_academic_year_field(); ?>
        <?php render_academic_session_field($effectiveYear, $editRecord['academic_session'] ?? $editRecord['exam_session'] ?? null); ?>
        <div class="field"><label>Reg. No <span class="req">*</span></label><input class="input" name="reg_no" required></div>
        <div class="field"><label>Name of the student <span class="req">*</span></label><input class="input" name="student_name" required></div>
        <div class="field" style="grid-column:span 2"><label>Name of the Function / Programme <span class="req">*</span></label><input class="input" name="function_name" required></div>
        <div class="field"><label>Name of the Event <span class="req">*</span></label><input class="input" name="event_name" required></div>
        <div class="field"><label>Event Type <span class="req">*</span></label><input class="input" name="event_type" placeholder="e.g. Technical / Sports / Cultural" required></div>
        <div class="field"><label>Date of the Event <span class="req">*</span> <span class="card-sub">(dd/mm/yyyy)</span></label><input class="input" name="event_date" type="date" max="<?= app_ist_today() ?>" required></div>
        <div class="field"><label>Team / Individual <span class="req">*</span></label><select class="select" name="team_individual" required><option>Individual</option><option>Team</option></select></div>
        <div class="field"><label>Level <span class="req">*</span></label><select class="select" name="level_secured" required><option>University</option><option>State</option><option>National</option><option>International</option></select></div>
        <div class="field"><label>Position Secured <span class="req">*</span></label><input class="input" name="position_secured" placeholder="e.g. First / Winner / Participant" required></div>
        <div class="field" style="grid-column:span 2"><label>Name of the Organising Institution <span class="req">*</span></label><input class="input" name="organising_institution" required></div>
        <div class="field" style="grid-column:span 2"><label>Link to the Certificate / Document <span class="req">*</span></label><input class="input" name="certificate_link" type="url" required></div>

      <?php elseif ($selectedType === 'summer_training'): ?>
        <?php render_dept_field($user, $departments, 'Dept / Branch', true); ?>
        <?php render_academic_year_field(); ?>
        <?php render_exam_session_field($effectiveYear); ?>
        <div class="field"><label>Reg. No <span class="req">*</span></label><input class="input" name="reg_no" value="<?= e($editRecord['reg_no'] ?? '') ?>" required></div>
        <div class="field"><label>Name of the student <span class="req">*</span></label><input class="input" name="student_name" value="<?= e($editRecord['student_name'] ?? '') ?>" required></div>
        <div class="field" style="grid-column:span 2"><label>Title of Training <span class="req">*</span></label><input class="input" name="title" value="<?= e($editRecord['title'] ?? '') ?>" required></div>
        <div class="field" style="grid-column:span 2"><label>Industry/Institution Name &amp; Address <span class="req">*</span></label><input class="input" name="industry" value="<?= e($editRecord['industry'] ?? '') ?>" required></div>
        <div class="field"><label>Duration <span class="req">*</span></label><input class="input" name="duration" value="<?= e($editRecord['duration'] ?? '') ?>" placeholder="e.g. 1 month" required></div>
        <div class="field"><label>No. of Days <span class="req">*</span></label><input class="input" name="days" value="<?= e($editRecord['days'] ?? '') ?>" type="number" min="1" required></div>
        <div class="field" style="grid-column:span 2"><label>Link to the Certificate / Document <span class="req">*</span></label><input class="input" name="certificate_link" value="<?= e($editRecord['certificate_link'] ?? '') ?>" type="url" required></div>

      <?php elseif ($selectedType === 'value_added'): ?>
        <?php render_dept_field($user, $departments, 'Department', true); ?>
        <?php render_academic_year_field(); ?>
        <?php render_exam_session_field($effectiveYear); ?>
        <div class="field"><label>From Date <span class="req">*</span> <span class="card-sub">(dd/mm/yyyy)</span></label><input class="input" name="from_date" type="date" value="<?= e($editRecord['from_date'] ?? '') ?>" max="<?= app_ist_today() ?>" required></div>
        <div class="field"><label>To Date <span class="req">*</span> <span class="card-sub">(dd/mm/yyyy)</span></label><input class="input" name="to_date" type="date" value="<?= e($editRecord['to_date'] ?? '') ?>" max="<?= app_ist_today() ?>" required></div>
        <div class="field" style="grid-column:span 2"><label>Course Title <span class="req">*</span></label><input class="input" name="course_title" value="<?= e($editRecord['course_title'] ?? '') ?>" placeholder="e.g. Full-Stack Web Development & Cloud Deployment" required></div>
        <div class="field"><label>Mode <span class="req">*</span></label><select class="select" name="mode" required><option <?= (($editRecord['mode'] ?? '') === 'Online') ? 'selected' : '' ?>>Online</option><option <?= (($editRecord['mode'] ?? 'Offline') === 'Offline') ? 'selected' : '' ?>>Offline</option><option <?= (($editRecord['mode'] ?? '') === 'Hybrid') ? 'selected' : '' ?>>Hybrid</option></select></div>
        <div class="field"><label>No. of Participants <span class="req">*</span></label><input class="input" name="participants" type="number" min="1" value="<?= e($editRecord['participants'] ?? '') ?>" placeholder="e.g. 45" required></div>

        <!-- Resource Person Information Header -->
        <div style="grid-column:span 2; margin-top:8px; margin-bottom:2px; padding-bottom:6px; border-bottom:1px solid #E2E8F0;">
          <h4 style="margin:0; font-size:13.5px; font-weight:700; color:#131D3B; letter-spacing:0.3px;">Resource Person Information</h4>
        </div>

        <?php if (!empty($editRecord['resource_person']) && empty($editRecord['resource_person_name'])): ?>
          <div style="grid-column:span 2; background:#F8FAFC; border:1px solid #CBD5E1; border-radius:8px; padding:10px 14px; margin-bottom:4px;">
            <div style="font-size:12px; font-weight:600; color:#475569; margin-bottom:2px;">Historical Combined Resource Person:</div>
            <div style="font-size:13px; color:#1E293B;"><?= e($editRecord['resource_person']) ?></div>
            <div style="font-size:11px; color:#64748B; margin-top:3px;">(Fill in the structured fields below to upgrade this historical record.)</div>
          </div>
        <?php endif; ?>

        <!-- Row 1: Resource Person Name | Designation -->
        <div class="field"><label>Resource Person Name <span class="req">*</span></label><input class="input" name="resource_person_name" value="<?= e($editRecord['resource_person_name'] ?? '') ?>" placeholder="e.g. Dr. Example Kumar" required></div>
        <div class="field"><label>Designation <span class="req">*</span></label><input class="input" name="designation" value="<?= e($editRecord['designation'] ?? '') ?>" placeholder="e.g. Senior Research Scientist" required></div>

        <!-- Row 2: Company / Institution Name | Contact Number -->
        <div class="field"><label>Company / Institution Name <span class="req">*</span></label><input class="input" name="company_name" value="<?= e($editRecord['company_name'] ?? '') ?>" placeholder="e.g. Example Research Centre" required></div>
        <div class="field"><label>Contact Number <span class="card-sub">(Optional)</span></label><input class="input" name="contact_number" type="tel" value="<?= e($editRecord['contact_number'] ?? '') ?>" placeholder="e.g. +91 98765 43210"></div>

        <!-- Row 3: Email Address | Resource Person Address -->
        <div class="field"><label>Email Address <span class="card-sub">(Optional)</span></label><input class="input" name="email" type="email" value="<?= e($editRecord['email'] ?? '') ?>" placeholder="e.g. expert@example.com"></div>
        <div class="field"><label>Resource Person Address <span class="card-sub">(Optional)</span></label><textarea class="input" name="resource_person_address" rows="2" placeholder="e.g. Personal / professional contact address"><?= e($editRecord['resource_person_address'] ?? '') ?></textarea></div>

        <!-- Row 4: Company / Institution Address -->
        <div class="field" style="grid-column:span 2"><label>Company / Institution Address <span class="card-sub">(Optional)</span></label><textarea class="input" name="company_address" rows="2" placeholder="e.g. Official campus / corporate address"><?= e($editRecord['company_address'] ?? '') ?></textarea></div>

      <?php elseif ($selectedType === 'training'): ?>
        <?php render_dept_field($user, $departments, 'Department', true); ?>
        <?php render_academic_year_field(); ?>
        <?php render_exam_session_field($effectiveYear); ?>
        <div class="field"><label>Date <span class="req">*</span> <span class="card-sub">(dd/mm/yyyy)</span></label><input class="input" name="event_date" type="date" max="<?= app_ist_today() ?>" required></div>
        <div class="field" style="grid-column:span 2"><label>Event Title <span class="req">*</span></label><input class="input" name="event_title" required></div>
        <div class="field"><label>Event Type <span class="req">*</span></label><select class="select" name="event_type" required><option>Career Guidance</option><option>Counselling</option><option>ICT</option><option>Life Skills</option><option>Soft Skills</option></select></div>
        <?php render_event_mode_fields(); ?>
        <div class="field"><label>No. of Participants <span class="req">*</span></label><input class="input" name="participants" type="number" min="1" required></div>
        <div class="field"><label>Sponsorship <span class="req">*</span> <span class="card-sub">(if any, write N/A if none)</span></label><input class="input" name="sponsorship" required></div>
        <div class="field" style="grid-column:span 2"><label>Chief Guest / Resource Person <span class="req">*</span> <span class="card-sub">— Name &amp; Designation (with Contact Details)</span></label><input class="input" name="resource_person" required></div>
        <div class="field" style="grid-column:span 2"><label>Web Link to Event Report <span class="req">*</span></label><input class="input" name="report_link" type="url" required></div>
      <?php endif; ?>

      <?php require __DIR__ . '/inc/inst_upload_forms.php'; ?>

        <!-- Proof / attachment — Every metric form includes an anchored Proof / Attachment section -->
        <?php 
          if (!in_array($selectedType, ['journal', 'fdp', 'conference'], true)) {
              $attReq = !empty($activeSection['attachment_config']['required']);
              if (!isset($activeSection['attachment_config']['required'])) {
                  $attReq = !str_starts_with($selectedType, 'inst_');
              }
          }

          $hasCustomProof = false;
          if (!empty($activeSection['form_config']) && is_array($activeSection['form_config'])) {
              foreach ($activeSection['form_config'] as $cfgF) {
                  if (($cfgF['type'] ?? '') === 'file' || in_array(($cfgF['key'] ?? ''), ['proof', 'proof_file', 'supporting_proof', 'proof_attachment'], true)) {
                      $hasCustomProof = true;
                      break;
                  }
              }
          }

          if (!in_array($selectedType, ['journal', 'fdp', 'patent', 'inst_pass_percentage', 'inst_student_cgpa'], true) && !$hasCustomProof) {
              $proofLabel = match ($selectedType) {
                  'inst_research_centre' => 'Recognition Letter',
                  'mou' => 'Upload MoU Copy',
                  'inst_mou_interactions' => 'Report',
                  'inst_sports_state', 'inst_sports_national' => 'Certificate',
                  default => 'Proof / Attachment',
              };
              $cfg = $activeSection['attachment_config'] ?? null;
              if (in_array($selectedType, ['inst_sports', 'inst_sports_state', 'inst_sports_national'], true)) {
                  $cfg = ['label' => 'Certificate', 'allowed_types' => ['pdf', 'jpg', 'jpeg', 'png'], 'required' => true];
                  $attReq = true;
              } elseif ($selectedType === 'inst_research_centre') {
                  $cfg = ['label' => 'Recognition Letter', 'allowed_types' => ['pdf'], 'required' => true];
                  $attReq = true;
              } elseif ($selectedType === 'inst_mou_interactions') {
                  $cfg = ['label' => 'Report', 'allowed_types' => ['pdf'], 'required' => true];
                  $attReq = true;
              } elseif ($selectedType === 'mou') {
                  $cfg = ['label' => 'Upload MoU Copy', 'allowed_types' => ['pdf'], 'required' => true];
                  $attReq = true;
              }
              render_proof_field($editRecord, $attReq, $cfg ?: $proofLabel);
          }
        ?>
      </div>
      </fieldset>

      <!-- Save this entry and add another of the same type, move on to the next
           metric, or finish on the last one. -->
      <div class="upload-actions">
        <?php if ($isFormDisabled): ?>
          <button type="button" class="btn btn-secondary" disabled style="cursor:not-allowed; opacity:0.85; font-weight:600; display:inline-flex; align-items:center; gap:6px;">
            <?= icon('lock', 16) ?> <?= $isRecordEmLocked ? 'EM1 Closed — Record Locked' : ($isEmLocked ? 'EM1 Closed — Submissions Locked' : 'Academic Year Locked') ?>
          </button>
          <div class="spacer"></div>
          <?php if ($editRecord): ?>
            <a class="btn btn-ghost" href="<?= e(url('approvals.php')) ?>"><?= icon('arrow-left') ?> Back to Approvals</a>
          <?php else: ?>
            <?php if ($prevSec): ?>
              <a class="btn btn-ghost" href="<?= e(url('upload.php?section=' . $prevSec['id'] . '&type=' . $prevSec['default_type'])) ?>"><?= icon('arrow-left') ?> Back: <?= e($prevSec['title']) ?></a>
            <?php endif; ?>
            <?php if ($nextSec): ?>
              <a href="<?= e(url('upload.php?section=' . $nextSec['id'] . '&type=' . $nextSec['default_type'])) ?>" class="btn btn-outline">
                Next: <?= e($nextSec['title']) ?> <?= icon('arrow-right') ?>
              </a>
            <?php endif; ?>
          <?php endif; ?>
        <?php elseif ($editId > 0 || !empty($editRecord)): ?>
          <button type="submit" name="nav" value="submit" class="btn btn-primary" style="background:#1D4ED8;border-color:#1D4ED8;font-weight:600;display:inline-flex;align-items:center;gap:6px">
            <?= icon('check') ?> Save &amp; Resubmit Record
          </button>
          <div class="spacer"></div>
          <a class="btn btn-ghost" href="<?= e(url('approvals.php')) ?>"><?= icon('arrow-left') ?> Cancel &amp; Back to Approvals</a>
        <?php else: ?>
          <button type="submit" name="nav" value="add" class="btn btn-outline"><?= icon('plus') ?> Save &amp; add another</button>
          <div class="spacer"></div>
          <?php if ($prevSec): ?>
            <a class="btn btn-ghost" href="<?= e(url('upload.php?section=' . $prevSec['id'] . '&type=' . $prevSec['default_type'])) ?>"><?= icon('arrow-left') ?> Back: <?= e($prevSec['title']) ?></a>
          <?php endif; ?>
          <?php if ($nextSec): ?>
            <button type="submit" name="nav" value="next" class="btn btn-primary">
              Next: <?= e($nextSec['title']) ?> <?= icon('arrow-right') ?>
            </button>
          <?php else: ?>
            <button type="submit" name="nav" value="submit" class="btn btn-primary"><?= icon('check') ?> Submit for Review</button>
          <?php endif; ?>
        <?php endif; ?>
      </div>

      <?php if (!empty($editRecord)): ?>
        <script>
        document.addEventListener('DOMContentLoaded', function() {
          const editData = <?= json_encode($editRecord) ?>;
          if (!editData) return;
          for (const [key, val] of Object.entries(editData)) {
            if (val === null || val === undefined || key === 'id' || key === 'proof_file') continue;
            let el = document.querySelector(`[name="${key}"]`);
            if (!el && key === 'exam_session') {
              el = document.querySelector('[name="academic_session"]');
            }
            if (!el && key === 'academic_session') {
              el = document.querySelector('[name="exam_session"]');
            }
            if (el) {
              if (key === 'pay_scale') {
                const numVal = String(val).replace(/[^0-9.]/g, '');
                el.value = numVal || val;
                continue;
              }
              if (el.tagName === 'SELECT') {
                el.value = val;
                if (el.classList.contains('js-other')) {
                  el.dispatchEvent(new Event('change'));
                }
              } else if (el.type !== 'file' && el.type !== 'hidden') {
                el.value = val;
              }
            }
          }
          <?php if (!empty($activeEditRequest['specific_field'])): ?>
            const targetField = <?= json_encode($activeEditRequest['specific_field']) ?>;
            const targetEl = document.querySelector(`[name="${targetField}"]`) || document.querySelector(`[name*="${targetField.toLowerCase()}"]`);
            if (targetEl) {
              targetEl.style.border = '2px solid #2563EB';
              targetEl.style.boxShadow = '0 0 0 4px rgba(37, 99, 235, 0.15)';
              targetEl.style.background = '#F0FDF4';
              targetEl.focus();
            }
          <?php endif; ?>
        });
        </script>
      <?php endif; ?>
    </form>

    <script>
      // Automatic 'Other' Dropdown & Radio Specification Field Synchronization
      function initDynamicOtherOptions() {
        // Select dropdowns with 'Other' option
        document.querySelectorAll('select.js-select-has-other').forEach(function (sel) {
          var fieldKey = sel.getAttribute('data-field-key');
          var isReq = sel.getAttribute('data-is-required') === '1';
          var wrap = sel.closest('.field') ? sel.closest('.field').querySelector('.js-other-wrap-' + fieldKey) : document.querySelector('.js-other-wrap-' + fieldKey);
          var input = wrap ? wrap.querySelector('.js-other-input') : null;
          if (!wrap || !input) return;

          function syncSelect() {
            var val = (sel.value || '').toLowerCase().trim();
            var isOther = (val === 'other' || val === 'others');
            wrap.style.display = isOther ? 'block' : 'none';
            input.required = (isOther && isReq);
            if (isOther && document.activeElement === sel) {
              input.focus();
            }
          }

          sel.addEventListener('change', syncSelect);
          syncSelect();
        });

        // Radio option groups with 'Other' option
        document.querySelectorAll('.field').forEach(function (fWrap) {
          var radios = fWrap.querySelectorAll('input[type="radio"].js-radio-has-other');
          if (!radios.length) return;
          var first = radios[0];
          var fieldKey = first.getAttribute('data-field-key') || first.name;
          var isReq = first.getAttribute('data-is-required') === '1';
          var wrap = fWrap.querySelector('.js-other-wrap-' + fieldKey);
          var input = wrap ? wrap.querySelector('.js-other-input') : null;
          if (!wrap || !input) return;

          function syncRadio() {
            var checked = fWrap.querySelector('input[type="radio"][name="' + first.name + '"]:checked');
            var val = checked ? (checked.value || '').toLowerCase().trim() : '';
            var isOther = (val === 'other' || val === 'others');
            wrap.style.display = isOther ? 'block' : 'none';
            input.required = (isOther && isReq);
            if (isOther && document.activeElement && document.activeElement.type === 'radio') {
              input.focus();
            }
          }

          radios.forEach(function (r) {
            r.addEventListener('change', syncRadio);
          });
          syncRadio();
        });
      }

      if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initDynamicOtherOptions);
      } else {
        initDynamicOtherOptions();
      }

      document.querySelectorAll('.js-other').forEach(function (sel) {
        var box = sel.parentElement.querySelector('.js-other-text');
        if (!box) return;
        function sync() {
          var on = (sel.value || '').toLowerCase() === 'others' || (sel.value || '').toLowerCase() === 'other';
          box.style.display = on ? '' : 'none';
          box.required = on;
          if (!on) box.value = '';
        }
        sel.addEventListener('change', sync);
        sync();
      });

      // Co-Curricular Event Type Others Toggle
      document.querySelectorAll('.js-co-event-type').forEach(function (sel) {
        var wrap = sel.parentElement.querySelector('.js-other-event-wrap');
        var input = wrap ? wrap.querySelector('.js-other-event-input') : null;
        if (!wrap || !input) return;
        function syncCoType() {
          var isOther = sel.value === 'Others';
          wrap.style.display = isOther ? 'block' : 'none';
          input.required = isOther;
          if (!isOther) {
            input.value = '';
          }
        }
        sel.addEventListener('change', syncCoType);
        syncCoType();
      });

      // Team / Individual Toggle
      document.querySelectorAll('.js-team-toggle').forEach(function (sel) {
        var form = sel.closest('form');
        if (!form) return;
        var section = form.querySelector('.js-team-section');
        if (!section) return;
        function syncTeam() {
          var isTeam = sel.value === 'Team';
          section.style.display = isTeam ? 'block' : 'none';
          section.querySelectorAll('input').forEach(function (inp) {
            if (inp.name === 'team_member_reg_no[]' || inp.name === 'team_member_name[]') {
              inp.required = isTeam;
            }
          });
          if (isTeam) {
            var container = section.querySelector('.js-members-container');
            if (container && container.querySelectorAll('.js-member-row').length === 0) {
              addTeamMemberRow(container);
            }
          }
        }
        sel.addEventListener('change', syncTeam);
        syncTeam();
      });

      function renumberTeamMembers(container) {
        if (!container) return;
        var rows = container.querySelectorAll('.js-member-row');
        rows.forEach(function (row, idx) {
          var numEl = row.querySelector('.js-member-num');
          if (numEl) numEl.textContent = (idx + 1);
        });
      }

      function addTeamMemberRow(container, regVal, nameVal, deptVal) {
        if (!container) return;
        var form = container.closest('form');
        var teamSel = form ? form.querySelector('.js-team-toggle') : null;
        var isTeam = teamSel ? teamSel.value === 'Team' : true;
        var nextNum = container.querySelectorAll('.js-member-row').length + 1;
        var row = document.createElement('div');
        row.className = 'js-member-row';
        row.style.cssText = 'display:grid; grid-template-columns: 1fr 1fr 1fr auto; gap:10px; align-items:end; background:var(--surface, #ffffff); border:1px solid var(--border, #e2e8f0); border-radius:8px; padding:10px 12px; margin-top:6px;';
        row.innerHTML = '<div>' +
          '<label style="font-size:11px; font-weight:600; color:var(--ink-muted,#64748b);">Member <span class="js-member-num">' + nextNum + '</span> Reg. No <span class="req">*</span></label>' +
          '<input class="input" name="team_member_reg_no[]" value="' + (regVal ? String(regVal).replace(/"/g, '&quot;') : '') + '" placeholder="e.g. 21CS001"' + (isTeam ? ' required' : '') + '>' +
        '</div>' +
        '<div>' +
          '<label style="font-size:11px; font-weight:600; color:var(--ink-muted,#64748b);">Student Name <span class="req">*</span></label>' +
          '<input class="input" name="team_member_name[]" value="' + (nameVal ? String(nameVal).replace(/"/g, '&quot;') : '') + '" placeholder="e.g. Student Name"' + (isTeam ? ' required' : '') + '>' +
        '</div>' +
        '<div>' +
          '<label style="font-size:11px; font-weight:600; color:var(--ink-muted,#64748b);">Department</label>' +
          '<input class="input" name="team_member_dept[]" value="' + (deptVal ? String(deptVal).replace(/"/g, '&quot;') : '') + '" placeholder="e.g. CSE / IT">' +
        '</div>' +
        '<div>' +
          '<button type="button" class="btn btn-ghost btn-sm js-remove-member-btn" style="color:var(--danger, #dc2626); height:36px; padding:0 10px;" title="Remove Member">' +
            'Remove' +
          '</button>' +
        '</div>';
        container.appendChild(row);
        renumberTeamMembers(container);
      }

      document.addEventListener('click', function (e) {
        var addBtn = e.target.closest('.js-add-member-btn');
        if (addBtn) {
          var form = addBtn.closest('form');
          if (form) {
            var container = form.querySelector('.js-members-container');
            if (container) {
              addTeamMemberRow(container);
              container.dispatchEvent(new Event('input', { bubbles: true }));
            }
          }
          return;
        }

        var removeBtn = e.target.closest('.js-remove-member-btn');
        if (removeBtn) {
          var row = removeBtn.closest('.js-member-row');
          if (row) {
            var container = row.parentElement;
            row.remove();
            if (container) {
              renumberTeamMembers(container);
              container.dispatchEvent(new Event('input', { bubbles: true }));
            }
          }
          return;
        }
      });

      // Event Mode: show the venue and / or online fields the chosen mode needs.
      // Hidden fields keep their values so switching back loses nothing; the
      // server drops whatever the final mode does not use.
      (function () {
        var modeSel = document.querySelector('.js-event-mode');
        if (!modeSel) return;
        var blocks = document.querySelectorAll('[data-event-mode-for]');
        function syncMode() {
          var mode = modeSel.value;
          blocks.forEach(function (b) {
            var on = mode !== '' && b.getAttribute('data-event-mode-for').split(' ').indexOf(mode) !== -1;
            b.style.display = on ? '' : 'none';
            b.querySelectorAll('[data-mode-required]').forEach(function (input) { input.required = on; });
          });
        }
        modeSel.addEventListener('change', syncMode);
        syncMode();
        window.addEventListener('load', syncMode);   // after edit / draft values are filled in
      })();

      // Journal / Book authors: show one name + position pair per co-author, offer
      // positions 1..total only, and flag a repeated faculty member or
      // position before the form is sent (the server checks all of it again).
      // Hidden rows keep their values, so lowering the count loses nothing.
      (function () {
        var countSel = document.getElementById('pubCoCount');
        if (!countSel) return;
        var mainSel  = document.getElementById('pubMainAuthor');
        var deptBox  = document.getElementById('pubMainDept');
        var totalBox = document.getElementById('pubTotalAuthors');
        var msgBox   = document.getElementById('pubAuthorMsg');
        var mainPos  = document.querySelector('[name="main_author_position"]');

        function ordinal(n) {
          var s = ['th', 'st', 'nd', 'rd'], v = n % 100;
          return n + (s[(v - 20) % 10] || s[v] || s[0]) + ' Author';
        }

        function sync() {
          var count = parseInt(countSel.value, 10) || 0;
          var total = count + 1;
          if (totalBox) totalBox.textContent = total;
          if (deptBox && mainSel) {
            var opt = mainSel.options[mainSel.selectedIndex];
            deptBox.value = opt ? (opt.getAttribute('data-dept') || '') : '';
          }

          var authors = [{ label: 'Main Author', who: mainSel, pos: mainPos }];
          document.querySelectorAll('[data-co-row]').forEach(function (box) {
            var i = parseInt(box.getAttribute('data-co-row'), 10);
            var on = i <= count;
            box.style.display = on ? '' : 'none';
            box.querySelectorAll('select').forEach(function (s) { s.required = on; s.setCustomValidity(''); });
          });
          for (var i = 1; i <= count; i++) {
            authors.push({
              label: 'Co-Author ' + i,
              who: document.querySelector('[name="co_author_id_' + i + '"]'),
              pos: document.querySelector('[name="co_author_pos_' + i + '"]')
            });
          }

          document.querySelectorAll('.js-pub-pos').forEach(function (s) {
            Array.prototype.forEach.call(s.options, function (o) {
              if (o.value === '') return;
              var off = parseInt(o.value, 10) > total;
              o.disabled = off;
              o.hidden = off;
            });
          });

          var problems = [], seenWho = {}, seenPos = {};
          authors.forEach(function (a) {
            if (a.who) a.who.setCustomValidity('');
            if (a.pos) a.pos.setCustomValidity('');
          });
          authors.forEach(function (a) {
            if (a.who && a.who.value) {
              if (seenWho[a.who.value]) {
                var m = a.label + ' is the same faculty member as ' + seenWho[a.who.value] + '.';
                a.who.setCustomValidity(m); problems.push(m);
              } else {
                seenWho[a.who.value] = a.label;
              }
            }
            if (a.pos && a.pos.value) {
              var p = parseInt(a.pos.value, 10);
              if (p > total) {
                var m2 = a.label + ': choose a position from 1st Author to ' + ordinal(total) + '.';
                a.pos.setCustomValidity(m2); problems.push(m2);
              } else if (seenPos[p]) {
                var m3 = a.label + ' and ' + seenPos[p] + ' are both ' + ordinal(p) + '. Every author needs a different position.';
                a.pos.setCustomValidity(m3); problems.push(m3);
              } else {
                seenPos[p] = a.label;
              }
            }
          });
          if (msgBox) {
            msgBox.textContent = problems.join(' ');
            msgBox.style.display = problems.length ? '' : 'none';
          }
        }

        document.querySelectorAll('#pubCoCount, .js-pub-author, .js-pub-pos').forEach(function (s) {
          s.addEventListener('change', sync);
        });
        sync();
        window.addEventListener('load', sync);   // after edit / draft values are filled in

        // Title fields: capitals as you type; spaces trimmed and collapsed on leaving.
        document.querySelectorAll('.js-caps, .js-upper').forEach(function (el) {
          el.addEventListener('input', function () {
            var at = el.selectionStart, up = el.value.toUpperCase();
            if (up !== el.value) { el.value = up; try { el.setSelectionRange(at, at); } catch (e) {} }
          });
          el.addEventListener('blur', function () {
            el.value = el.value.replace(/\s+/g, ' ').trim();
          });
        });
        // Book title / publisher: case and punctuation kept as typed; only
        // the spaces are trimmed and collapsed on leaving.
        document.querySelectorAll('.js-trim').forEach(function (el) {
          el.addEventListener('blur', function () {
            el.value = el.value.replace(/\s+/g, ' ').trim();
          });
        });
      })();

      // Synchronize Main Author and Department for Journal and Conference forms
      (function () {
        function setupAuthorDeptSync(authorSelectId, deptInputId) {
          var authorSel = document.getElementById(authorSelectId);
          var deptInput = document.getElementById(deptInputId);
          if (!authorSel || !deptInput) return;

          function syncDept() {
            var opt = authorSel.options[authorSel.selectedIndex];
            deptInput.value = opt ? (opt.getAttribute('data-dept') || '') : '';
          }

          authorSel.addEventListener('change', syncDept);
          if (!deptInput.value || authorSel.value) {
            syncDept();
          }
          window.addEventListener('load', syncDept);
        }

        setupAuthorDeptSync('pubMainAuthor', 'pubMainDept');
        setupAuthorDeptSync('confMainAuthor', 'confMainDept');
      })();

      var proofInput = document.getElementById('proofInput');
      if (proofInput) {
        var container = proofInput.closest('.atts-proof-container');
        var maxBytes = container && container.dataset.maxBytes ? parseInt(container.dataset.maxBytes, 10) : (2 * 1024 * 1024);
        var maxMb = container && container.dataset.maxMb ? parseFloat(container.dataset.maxMb) : 2;
        var allowedStr = container && container.dataset.allowed ? container.dataset.allowed : 'pdf';
        var allowedList = allowedStr.split(',').map(function(s) { return s.trim().toLowerCase(); });

        var proofErr = document.getElementById('proofSizeError');
        var proofInfo = document.getElementById('proofSelectedInfo');
        var proofName = document.getElementById('proofSelectedName');
        var proofSize = document.getElementById('proofSelectedSize');
        var removeBtn = document.getElementById('proofRemoveBtn');

        if (removeBtn) {
          removeBtn.addEventListener('click', function(e) {
            e.preventDefault();
            proofInput.value = '';
            if (proofInfo) proofInfo.style.display = 'none';
            if (proofErr) proofErr.style.display = 'none';
          });
        }

        proofInput.addEventListener('change', function () {
          var file = this.files && this.files[0];
          if (!file) {
            if (proofInfo) proofInfo.style.display = 'none';
            return;
          }

          // Check file size
          if (file.size > maxBytes) {
            var sizeMb = (file.size / (1024 * 1024)).toFixed(2);
            alert('File size exceeds the ' + maxMb + ' MB limit (' + sizeMb + ' MB). Only attachments of ' + maxMb + ' MB or less can be selected.');
            this.value = '';
            if (proofInfo) proofInfo.style.display = 'none';
            if (proofErr) {
              proofErr.textContent = 'Selected file (' + sizeMb + ' MB) exceeds ' + maxMb + ' MB limit. Selection cleared. Please choose a file ≤ ' + maxMb + ' MB.';
              proofErr.style.display = 'block';
            }
            return false;
          }

          // Check file extension
          var ext = file.name.split('.').pop().toLowerCase();
          if (allowedList.indexOf(ext) === -1) {
            alert('Only ' + allowedList.join(', ').toUpperCase() + ' files are allowed as proof attachments.');
            this.value = '';
            if (proofInfo) proofInfo.style.display = 'none';
            if (proofErr) {
              proofErr.textContent = 'Only ' + allowedList.join(', ').toUpperCase() + ' files are supported. Selection cleared.';
              proofErr.style.display = 'block';
            }
            return false;
          }

          if (proofErr) {
            proofErr.style.display = 'none';
          }

          // Format size
          var formattedSize = (file.size < 1024 * 1024)
            ? (file.size / 1024).toFixed(1) + ' KB'
            : (file.size / (1024 * 1024)).toFixed(2) + ' MB';

          if (proofName) proofName.textContent = file.name;
          if (proofSize) proofSize.textContent = formattedSize;
          if (proofInfo) proofInfo.style.display = 'inline-flex';
        });
      }

      // Reactive conditional field evaluation for dynamic form studio submissions
      (function () {
        function evaluateConditionalFields() {
          var condEls = document.querySelectorAll('[data-cond-field]');
          if (!condEls.length) return;

          condEls.forEach(function (el) {
            var triggerKey = el.getAttribute('data-cond-field');
            var op = el.getAttribute('data-cond-op') || 'equals';
            var triggerVal = el.getAttribute('data-cond-val');

            var form = el.closest('form');
            if (!form) return;

            var triggerInputs = form.querySelectorAll('[name="' + triggerKey + '"], [name="' + triggerKey + '[]"]');
            var curVal = '';
            if (triggerInputs.length === 1 && triggerInputs[0].type === 'checkbox') {
              curVal = triggerInputs[0].checked ? (triggerInputs[0].value || '1') : '';
            } else if (triggerInputs.length > 0 && triggerInputs[0].type === 'radio') {
              var checkedRadio = form.querySelector('[name="' + triggerKey + '"]:checked');
              curVal = checkedRadio ? checkedRadio.value : '';
            } else if (triggerInputs.length > 0) {
              curVal = triggerInputs[0].value;
            }

            var isVisible = false;
            var strCur = String(curVal).trim().toLowerCase();
            var strTrig = String(triggerVal).trim().toLowerCase();

            switch (op) {
              case 'equals':
                isVisible = (strCur === strTrig);
                break;
              case 'not_equals':
                isVisible = (strCur !== strTrig);
                break;
              case 'contains':
                isVisible = (strCur.indexOf(strTrig) !== -1);
                break;
              case 'is_empty':
                isVisible = (strCur === '');
                break;
              case 'is_not_empty':
                isVisible = (strCur !== '');
                break;
              case 'greater_than':
                isVisible = (parseFloat(curVal) > parseFloat(triggerVal));
                break;
              case 'less_than':
                isVisible = (parseFloat(curVal) < parseFloat(triggerVal));
                break;
              default:
                isVisible = true;
            }

            if (isVisible) {
              el.style.display = '';
              el.querySelectorAll('input, select, textarea').forEach(function (inp) {
                inp.removeAttribute('disabled');
                if (el.dataset.wasRequired === '1') inp.setAttribute('required', 'required');
              });
            } else {
              el.style.display = 'none';
              el.querySelectorAll('input, select, textarea').forEach(function (inp) {
                if (inp.hasAttribute('required')) {
                  el.dataset.wasRequired = '1';
                  inp.removeAttribute('required');
                }
                inp.setAttribute('disabled', 'disabled');
              });
            }
          });
        }

        document.addEventListener('change', evaluateConditionalFields);
        document.addEventListener('input', evaluateConditionalFields);
        if (document.readyState === 'loading') {
          document.addEventListener('DOMContentLoaded', evaluateConditionalFields);
        } else {
          evaluateConditionalFields();
        }
      })();

      // FDP / Unified Activity Form dynamic title, labels & duration calculation
      (function () {
        var evTypeSelect = document.getElementById('fdp_event_type');
        var fromDateInput = document.getElementById('fdp_from_date');
        var toDateInput = document.getElementById('fdp_to_date');
        var durationInput = document.getElementById('fdp_duration');
        var durationError = document.getElementById('fdp_duration_error');
        var titleLabelText = document.querySelector('.js-fdp-title-label-text');
        var formTitleText = document.querySelector('.js-form-title-text');
        var isEditing = <?= !empty($editRecord) ? 'true' : 'false' ?>;
        var editId = <?= json_encode((int)($editRecord['id'] ?? $editId ?? 0)) ?>;

        var labelMap = {
          'FDP': 'Name of the FDP',
          'Workshop': 'Name of the Workshop',
          'Seminar': 'Name of the Seminar',
          'STTP': 'Name of the STTP',
          'Training': 'Name of the Training Programme',
          'Conference': 'Name of the Conference'
        };

        function updateLabelsAndTitle() {
          if (!evTypeSelect) return;
          var val = evTypeSelect.value || 'FDP';
          if (titleLabelText) {
            titleLabelText.textContent = labelMap[val] || ('Name of the ' + val);
          }
          if (formTitleText) {
            if (isEditing && editId > 0) {
              formTitleText.textContent = 'Edit ' + val + ' #' + editId;
            } else {
              formTitleText.textContent = 'New ' + val;
            }
          }
        }

        function calculateDuration() {
          if (!fromDateInput || !toDateInput || !durationInput) return;
          var fromVal = fromDateInput.value;
          var toVal = toDateInput.value;

          if (!fromVal || !toVal) {
            if (durationError) durationError.style.display = 'none';
            return;
          }

          var d1 = new Date(fromVal + 'T00:00:00');
          var d2 = new Date(toVal + 'T00:00:00');

          if (isNaN(d1.getTime()) || isNaN(d2.getTime())) {
            return;
          }

          if (d2 < d1) {
            if (durationError) {
              durationError.textContent = 'To Date cannot be before From Date.';
              durationError.style.display = 'block';
            }
            durationInput.value = '';
            durationInput.setCustomValidity('To Date cannot be before From Date.');
          } else {
            if (durationError) {
              durationError.style.display = 'none';
            }
            durationInput.setCustomValidity('');
            // Inclusive calendar date difference:
            var diffMs = d2.getTime() - d1.getTime();
            var diffDays = Math.round(diffMs / (1000 * 60 * 60 * 24)) + 1;
            var text = diffDays === 1 ? '1 day' : diffDays + ' days';
            durationInput.value = text;
          }
        }

        if (evTypeSelect) {
          evTypeSelect.addEventListener('change', function () {
            updateLabelsAndTitle();
          });
          updateLabelsAndTitle();
        }

        if (fromDateInput && toDateInput) {
          fromDateInput.addEventListener('change', calculateDuration);
          toDateInput.addEventListener('change', calculateDuration);
          fromDateInput.addEventListener('input', calculateDuration);
          toDateInput.addEventListener('input', calculateDuration);
          if (fromDateInput.value && toDateInput.value && !durationInput.value) {
            calculateDuration();
          }
        }
      })();

      (function () {
        var form = document.querySelector('.card-body form');
        if (!form) return;
        var isEditing = <?= !empty($editRecord) ? 'true' : 'false' ?>;
        if (isEditing) return; // Do not overwrite active record edit with unrelated draft!
        var activeYear = <?= json_encode($activeYear) ?>;
        var recordType = <?= json_encode($selectedType) ?>;

        function getStorageKey() {
          if (recordType === 'fdp') {
            var evEl = form.querySelector('[name="event_type"]');
            var ev = (evEl ? evEl.value : 'FDP') || 'FDP';
            return 'atts_upload_draft_' + activeYear + '_fdp_' + ev;
          }
          return 'atts_upload_draft_' + activeYear + '_' + recordType;
        }

        var submittedDraftType = <?= json_encode($submittedDraftType) ?>;
        if (submittedDraftType) {
          try {
            sessionStorage.removeItem('atts_upload_draft_' + activeYear + '_' + submittedDraftType);
            sessionStorage.removeItem('faculty_upload_draft_' + <?= json_encode((int)$user['id']) ?> + '_' + submittedDraftType);
            if (submittedDraftType === 'fdp') {
              ['Conference', 'FDP', 'Workshop', 'Seminar', 'STTP', 'Training'].forEach(function (et) {
                sessionStorage.removeItem('atts_upload_draft_' + activeYear + '_fdp_' + et);
              });
            }
          } catch (e) {}
        }

        function showDraftStatus(text) {
          var statusEl = document.querySelector('.js-draft-status');
          if (!statusEl) return;
          statusEl.textContent = text;
          statusEl.style.opacity = '1';
          setTimeout(function () {
            statusEl.style.opacity = '0';
          }, 2000);
        }

        function getDraftData() {
          var draft = {};
          var elements = form.querySelectorAll('input, select, textarea');
          elements.forEach(function (el) {
            var name = el.name;
            if (!name || name === 'csrf' || name === 'record_type' || name === 'proof' || name === 'nav') return;
            if (el.type === 'file' || el.type === 'password' || el.type === 'hidden') return;

            if (name.endsWith('[]')) {
              var cleanName = name.slice(0, -2);
              if (!draft[cleanName]) draft[cleanName] = [];
              draft[cleanName].push(el.value);
              return;
            }

            if (el.type === 'checkbox') {
              draft[name] = el.checked;
            } else if (el.type === 'radio') {
              if (el.checked) {
                draft[name] = el.value;
              }
            } else {
              draft[name] = el.value;
            }
          });
          return draft;
        }

        function hasDraftData(draft) {
          if (!draft || typeof draft !== 'object') return false;
          var keys = Object.keys(draft);
          for (var i = 0; i < keys.length; i++) {
            var k = keys[i];
            if (k === 'faculty_name' || k === 'department' || k === 'academic_year') continue;
            var val = draft[k];
            if (Array.isArray(val) && val.some(function(v){ return v && String(v).trim() !== ''; })) return true;
            if (typeof val === 'string' && val.trim() !== '') return true;
            if (typeof val === 'boolean' && val) return true;
          }
          return false;
        }

        function saveDraft() {
          try {
            var draft = getDraftData();
            var key = getStorageKey();
            if (hasDraftData(draft)) {
              sessionStorage.setItem(key, JSON.stringify(draft));
              showDraftStatus('Draft saved');
            } else {
              sessionStorage.removeItem(key);
            }
          } catch (e) {
            console.warn('Unable to save form draft to sessionStorage:', e);
          }
        }

        var saveTimeout = null;
        function debouncedSaveDraft() {
          clearTimeout(saveTimeout);
          saveTimeout = setTimeout(saveDraft, 200);
        }

        var isRestoring = false;
        function restoreDraft() {
          try {
            var key = getStorageKey();
            var raw = sessionStorage.getItem(key);
            if (!raw) return;
            var draft = JSON.parse(raw);
            if (!draft || typeof draft !== 'object') return;

            isRestoring = true;
            var restoredAny = false;

            Object.keys(draft).forEach(function (name) {
              var el = form.elements[name];
              if (!el) return;
              if (el.tagName === 'SELECT') {
                el.value = draft[name];
                el.dispatchEvent(new Event('change', { bubbles: true }));
                restoredAny = true;
              }
            });

            Object.keys(draft).forEach(function (name) {
              var el = form.elements[name];
              if (!el) return;
              if (el.tagName === 'SELECT') return;

              var nodes = (el instanceof NodeList || el instanceof HTMLCollection) ? Array.prototype.slice.call(el) : [el];

              nodes.forEach(function (input) {
                if (!input || input.type === 'file' || input.type === 'password' || input.type === 'hidden') return;

                if (input.type === 'checkbox') {
                  input.checked = !!draft[name];
                  restoredAny = true;
                } else if (input.type === 'radio') {
                  input.checked = (input.value === draft[name]);
                  restoredAny = true;
                } else {
                  input.value = draft[name];
                  restoredAny = true;
                }
              });
            });

            // If FDP dates were restored, trigger duration recalculation
            if (recordType === 'fdp') {
              var fromEl = form.querySelector('[name="from_date"]');
              if (fromEl) {
                fromEl.dispatchEvent(new Event('input', { bubbles: true }));
              }
            }

            // Restore dynamic team members
            if (Array.isArray(draft['team_member_reg_no']) && draft['team_member_reg_no'].length > 0) {
              var container = form.querySelector('.js-members-container');
              if (container) {
                container.innerHTML = '';
                draft['team_member_reg_no'].forEach(function (reg, i) {
                  var mName = (draft['team_member_name'] && draft['team_member_name'][i]) || '';
                  var mDept = (draft['team_member_dept'] && draft['team_member_dept'][i]) || '';
                  addTeamMemberRow(container, reg, mName, mDept);
                });
                restoredAny = true;
              }
            }

            document.querySelectorAll('.js-other').forEach(function (sel) {
              var otherName = sel.getAttribute('data-other');
              var box = otherName ? form.elements[otherName] : null;
              if (box) {
                var on = sel.value === 'Others';
                box.style.display = on ? '' : 'none';
                box.required = on;
                if (on && draft[otherName] !== undefined) {
                  box.value = draft[otherName];
                }
              }
            });

            var coSel = form.querySelector('.js-co-event-type');
            if (coSel) {
              coSel.dispatchEvent(new Event('change', { bubbles: true }));
              if (coSel.value === 'Others' && draft['other_event_type']) {
                var oInput = form.querySelector('.js-other-event-input');
                if (oInput) oInput.value = draft['other_event_type'];
              }
            }

            var teamSel = form.querySelector('.js-team-toggle');
            if (teamSel) {
              teamSel.dispatchEvent(new Event('change', { bubbles: true }));
            }

            if (restoredAny) {
              showDraftStatus('Draft restored');
            }
          } catch (e) {
            console.warn('Unable to restore form draft from sessionStorage:', e);
          } finally {
            isRestoring = false;
          }
        }

        // FDP draft switching on event type change
        if (recordType === 'fdp') {
          var evSelect = form.querySelector('[name="event_type"]');
          if (evSelect) {
            evSelect.addEventListener('change', function () {
              if (isRestoring) return;
              // Reset event-specific fields before restoring new draft
              ['title', 'from_date', 'to_date', 'duration', 'certificate_link'].forEach(function (fn) {
                var fEl = form.elements[fn];
                if (fEl) fEl.value = '';
              });
              restoreDraft();
            });
          }
        }

        form.addEventListener('input', function () {
          if (isRestoring) return;
          debouncedSaveDraft();
        });
        form.addEventListener('change', function () {
          if (isRestoring) return;
          saveDraft();
        });

        document.querySelectorAll('.js-category-tab').forEach(function (tab) {
          tab.addEventListener('click', function () {
            clearTimeout(saveTimeout);
            saveDraft();
          });
        });

        window.addEventListener('beforeunload', function () {
          clearTimeout(saveTimeout);
          saveDraft();
        });
        window.addEventListener('pagehide', function () {
          clearTimeout(saveTimeout);
          saveDraft();
        });
        var serverDraft = <?= json_encode($editRecord ?? null) ?>;
        function restoreServerDraft() {
          if (!serverDraft || typeof serverDraft !== 'object') return false;
          try {
            isRestoring = true;
            Object.keys(serverDraft).forEach(function (name) {
              var el = form.elements[name];
              if (!el) return;
              if (el.tagName === 'SELECT') {
                el.value = serverDraft[name];
                el.dispatchEvent(new Event('change', { bubbles: true }));
              }
            });
            Object.keys(serverDraft).forEach(function (name) {
              var el = form.elements[name];
              if (!el) return;
              if (el.type === 'file' || el.type === 'hidden') return;
              if (el.tagName !== 'SELECT') {
                el.value = serverDraft[name];
              }
            });
            isRestoring = false;
            return true;
          } catch (e) {
            isRestoring = false;
            return false;
          }
        }

        function initDraftLifecycle() {
          if (serverDraft) {
            restoreServerDraft();
          } else {
            restoreDraft();
          }
          updateDraftUI(getDraftData());
        }

        if (document.readyState === 'loading') {
          document.addEventListener('DOMContentLoaded', initDraftLifecycle);
        } else {
          initDraftLifecycle();
        }
      })();

      function switchUploadMode(mode) {
        var indContainer = document.getElementById('individualUploadContainer');
        var bulkContainer = document.getElementById('smartbulkUploadContainer');
        var btnInd = document.getElementById('tabBtnIndividual');
        var btnBulk = document.getElementById('tabBtnBulk');
        var desc = document.getElementById('modeDescriptionText');

        if (mode === 'bulk') {
          if (indContainer) indContainer.style.display = 'none';
          if (bulkContainer) bulkContainer.style.display = 'block';
          if (btnInd) btnInd.classList.remove('active');
          if (btnBulk) btnBulk.classList.add('active');
          if (desc) desc.innerHTML = 'Batch import multiple students via verified Excel spreadsheet (.xlsx) &amp; companion PDF certificates.';
          try {
            var u = new URL(window.location.href);
            u.searchParams.set('mode', 'bulk');
            window.history.replaceState({}, '', u.toString());
          } catch (e) {}
        } else {
          if (bulkContainer) bulkContainer.style.display = 'none';
          if (indContainer) indContainer.style.display = 'block';
          if (btnBulk) btnBulk.classList.remove('active');
          if (btnInd) btnInd.classList.add('active');
          if (desc) desc.innerHTML = 'Submit or edit an individual student record with live validation and proof attachment.';
          try {
            var u = new URL(window.location.href);
            u.searchParams.delete('mode');
            window.history.replaceState({}, '', u.toString());
          } catch (e) {}
        }
      }
    </script>
  </div>
</div>
</div> <!-- /#individualUploadContainer -->

<?php if ($selectedType === 'inst_student_cgpa'): ?>
  <?php
    $sumDept = $userDept ?: ($user['department'] ?? 'CSE');
    $summaryData = get_student_cgpa_summary($sumDept, $effectiveYear);
  ?>
  <div class="card" id="cgpaSummarySection" style="margin-top:20px; border-top:3px solid #FF4F01;">
    <div class="card-head" style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px;">
      <div>
        <div class="card-title" style="display:flex; align-items:center; gap:8px;">
          <?= icon('award', 18) ?> Year-Wise Students Above 8.5 CGPA
        </div>
        <div class="card-sub">
          Academic Year: <strong><?= e($effectiveYear) ?></strong> &bull; Department: <strong id="cgpaSummaryDeptBadge"><?= e($sumDept) ?></strong>
        </div>
      </div>
      <div>
        <span class="badge" style="font-size:12px; font-weight:700; background:#FFF7ED; color:#C2410C; border:1px solid #FFEDD5; padding:6px 12px; border-radius:8px;">
          Grand Total: <strong id="cgpaSummaryGrandTotalTop" style="font-size:14px; margin-left:4px;"><?= (int)$summaryData['total']['above_8_5'] ?></strong> Students
        </span>
      </div>
    </div>
    <div class="card-body" style="padding:20px;">
      <!-- Four Summary Cards Grid -->
      <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(210px, 1fr)); gap:14px; margin-bottom:20px;">
        <?php foreach (['I Year', 'II Year', 'III Year', 'IV Year'] as $yLabel): 
          $yData = $summaryData['years'][$yLabel] ?? ['above_8_5' => 0, 'records' => 0];
        ?>
          <div style="background:#fff; border:1px solid var(--border,#e2e8f0); border-radius:10px; padding:16px; box-shadow:0 1px 3px rgba(0,0,0,0.03); border-top:3px solid #FF4F01;">
            <div style="font-size:13px; font-weight:700; color:var(--navy,#131D3B); margin-bottom:8px; display:flex; justify-content:space-between; align-items:center;">
              <span><?= e($yLabel) ?></span>
              <span style="font-size:11px; font-weight:600; color:#64748b; background:#f1f5f9; padding:2px 6px; border-radius:4px;"><?= (int)$yData['records'] ?> <?= (int)$yData['records'] === 1 ? 'batch' : 'batches' ?></span>
            </div>
            <div style="display:flex; justify-content:space-between; align-items:baseline;">
              <span style="font-size:12px; color:#64748b;">Above 8.5 CGPA:</span>
              <span style="font-size:22px; font-weight:800; color:#FF4F01; font-variant-numeric:tabular-nums;" id="card_85_<?= md5($yLabel) ?>">
                <?= (int)$yData['above_8_5'] ?>
              </span>
            </div>
          </div>
        <?php endforeach; ?>
      </div>

      <!-- Clean Breakdown Table -->
      <div class="table-wrap" style="border:1px solid var(--border,#e2e8f0); border-radius:8px; overflow:hidden;">
        <table class="data" style="margin:0; width:100%;">
          <thead>
            <tr style="background:#f8fafc;">
              <th style="padding-left:16px; font-weight:700; color:var(--navy,#131D3B);">Class / Year</th>
              <th style="text-align:right; padding-right:16px; font-weight:700; color:#FF4F01;">Total Students Above 8.5 CGPA</th>
            </tr>
          </thead>
          <tbody id="cgpaSummaryTableBody">
            <?php foreach (['I Year', 'II Year', 'III Year', 'IV Year'] as $yLabel): 
              $yData = $summaryData['years'][$yLabel] ?? ['above_8_5' => 0, 'records' => 0];
            ?>
              <tr>
                <td style="padding-left:16px; font-weight:600; color:#1E293B;"><?= e($yLabel) ?></td>
                <td style="text-align:right; padding-right:16px; font-weight:700; font-variant-numeric:tabular-nums; color:#FF4F01;"><?= (int)$yData['above_8_5'] ?></td>
              </tr>
            <?php endforeach; ?>
            <tr style="background:#FFF7ED; font-weight:800; border-top:2px solid #FFEDD5;">
              <td style="padding-left:16px; color:#9A3412; font-size:14px;">Grand Total</td>
              <td style="text-align:right; padding-right:16px; font-size:16px; color:#C2410C; font-variant-numeric:tabular-nums;" id="tableGrandTotal"><?= (int)$summaryData['total']['above_8_5'] ?></td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <script>
    function refreshCgpaSummary(dept) {
      if (!dept) return;
      const url = 'upload.php?action=fetch_cgpa_summary&department=' + encodeURIComponent(dept) + '&academic_year=' + encodeURIComponent(<?= json_encode($effectiveYear) ?>);
      fetch(url)
        .then(function(res) { return res.json(); })
        .then(function(data) {
          if (!data || !data.success || !data.summary) return;
          const s = data.summary;
          const badge = document.getElementById('cgpaSummaryDeptBadge');
          if (badge) badge.textContent = s.department;

          const topGrandTotal = document.getElementById('cgpaSummaryGrandTotalTop');
          if (topGrandTotal) topGrandTotal.textContent = s.total.above_8_5;

          const yearKeys = ['I Year', 'II Year', 'III Year', 'IV Year'];
          const keyHashes = {
            'I Year': <?= json_encode(md5('I Year')) ?>,
            'II Year': <?= json_encode(md5('II Year')) ?>,
            'III Year': <?= json_encode(md5('III Year')) ?>,
            'IV Year': <?= json_encode(md5('IV Year')) ?>
          };

          let tbodyHtml = '';
          yearKeys.forEach(function(yk) {
            const yd = s.years[yk] || { above_8_5: 0, records: 0 };
            const h = keyHashes[yk];
            const el85 = document.getElementById('card_85_' + h);
            if (el85) el85.textContent = yd.above_8_5;

            tbodyHtml += '<tr>' +
              '<td style="padding-left:16px; font-weight:600; color:#1E293B;">' + yk + '</td>' +
              '<td style="text-align:right; padding-right:16px; font-weight:700; font-variant-numeric:tabular-nums; color:#FF4F01;">' + yd.above_8_5 + '</td>' +
            '</tr>';
          });

          tbodyHtml += '<tr style="background:#FFF7ED; font-weight:800; border-top:2px solid #FFEDD5;">' +
            '<td style="padding-left:16px; color:#9A3412; font-size:14px;">Grand Total</td>' +
            '<td style="text-align:right; padding-right:16px; font-size:16px; color:#C2410C; font-variant-numeric:tabular-nums;" id="tableGrandTotal">' + s.total.above_8_5 + '</td>' +
          '</tr>';

          const tbody = document.getElementById('cgpaSummaryTableBody');
          if (tbody) tbody.innerHTML = tbodyHtml;
        })
        .catch(function(err) {
          console.error('Failed to refresh CGPA summary', err);
        });
    }

    document.addEventListener('DOMContentLoaded', function() {
      const deptSel = document.querySelector('select[name="department"]');
      if (deptSel) {
        deptSel.addEventListener('change', function() {
          refreshCgpaSummary(this.value);
        });
      }
    });
  </script>
<?php endif; ?>

<!-- My recent records -->
<?php if (($activeSection['metric_type'] ?? '') === 'generic'): ?>
  <?php
    require_once __DIR__ . '/inc/metric_studio.php';
    $genRecords = generic_metric_records_for($activeSection['key'] ?? $activeSection['id'], (int)$user['id']);
  ?>
  <div class="card">
    <div class="card-head">
      <div>
        <div class="card-title">My Submissions — <?= e($activeSection['title']) ?></div>
        <div class="card-sub"><?= count($genRecords) ?> records submitted for this metric</div>
      </div>
    </div>
    <div class="card-body" style="padding:0">
      <?php if (empty($genRecords)): ?>
        <div class="empty"><div class="ic"><?= icon('upload', 20) ?></div><p>No submissions yet for <?= e($activeSection['title']) ?>.</p></div>
      <?php else: ?>
        <div class="table-wrap"><table class="data"><thead><tr>
          <th style="padding-left:24px">Record Title</th><th>Academic Year</th><th>Details</th><th>Proof</th><th>Status</th><th>Submitted</th><th>Action</th>
        </tr></thead><tbody>
        <?php foreach ($genRecords as $gr): 
          $statusBadge = ['Draft'=>'neutral','Submitted'=>'info','Approved'=>'success','Rejected'=>'danger'];
          $summaryBits = [];
          if (!empty($gr['data_parsed']) && is_array($gr['data_parsed'])) {
            foreach (array_slice($gr['data_parsed'], 0, 3) as $k => $v) {
              if (is_scalar($v) && $v !== '') {
                $summaryBits[] = e($k) . ': <strong>' . e(mb_strimwidth((string)$v, 0, 35, '…')) . '</strong>';
              }
            }
          }
        ?>
          <tr>
            <td style="padding-left:24px">
              <div style="font-weight:600; color:var(--c-navy, #131d3b);"><?= e($gr['title'] ?: 'Untitled Submission') ?></div>
            </td>
            <td><span class="badge badge-neutral"><?= e($gr['academic_year']) ?></span></td>
            <td style="font-size:12px; color:var(--c-muted, #64748b);">
              <?= !empty($summaryBits) ? implode(' &bull; ', $summaryBits) : '—' ?>
            </td>
            <td>
              <?php if (!empty($gr['proof_file'])): 
                $proofList = json_decode((string)$gr['proof_file'], true);
                if (is_array($proofList) && !empty($proofList)):
                  foreach ($proofList as $idx => $pf): ?>
                    <a href="<?= e(url('download.php?proof=' . urlencode((string)$pf))) ?>" target="_blank" class="btn btn-ghost btn-sm" style="padding:2px 8px; font-size:12px; gap:4px; margin-right:4px;">
                      <?= icon('file-text', 12) ?> Proof <?= $idx + 1 ?>
                    </a>
                  <?php endforeach;
                else: ?>
                  <a href="<?= e(url('download.php?proof=' . urlencode((string)$gr['proof_file']))) ?>" target="_blank" class="btn btn-ghost btn-sm" style="padding:2px 8px; font-size:12px; gap:4px;">
                    <?= icon('file-text', 12) ?> View Proof
                  </a>
                <?php endif; ?>
              <?php else: ?>
                <span style="font-size:12px; color:var(--c-muted, #94a3b8);">None</span>
              <?php endif; ?>
            </td>
            <td>
              <span class="badge badge-<?= $statusBadge[$gr['status']] ?? 'neutral' ?>"><?= e($gr['status']) ?></span>
            </td>
            <td class="card-sub" title="<?= e(date('d M Y, h:i A', strtotime($gr['created_at']))) ?>">
              <?= e(time_ago($gr['created_at'])) ?>
            </td>
            <td>
              <?php if ($gr['status'] !== 'Approved'): ?>
                <form method="post" onsubmit="return confirm('Delete this record? This action cannot be undone.');" style="display:inline;">
                  <?= csrf_field() ?>
                  <input type="hidden" name="delete_generic_id" value="<?= (int)$gr['id'] ?>">
                  <input type="hidden" name="section_key" value="<?= e($activeSection['id']) ?>">
                  <button type="submit" class="btn btn-ghost btn-sm" style="color:#d9534f; padding:2px 8px;" title="Delete record">
                    <?= icon('trash-2', 13) ?>
                  </button>
                </form>
              <?php else: ?>
                <span style="font-size:11px; color:var(--c-muted, #94a3b8); font-weight:600;">Locked</span>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody></table></div>
      <?php endif; ?>
    </div>
  </div>
<?php else: ?>
<?php
  $mTypeRaw = isset($_GET['mtype']) ? (string) $_GET['mtype'] : null;
  if ($mTypeRaw === null) {
      $mType = $selectedType;
  } elseif ($mTypeRaw === '' || $mTypeRaw === 'all') {
      $mType = '';
  } elseif (isset($types[$mTypeRaw])) {
      $mType = $mTypeRaw;
  } else {
      $mType = $selectedType;
  }
  $mStatus = (string) input('mstatus');
  if (!in_array($mStatus, ['Draft', 'HOD Pending', 'Dean Pending', 'Submitted', 'Approved', 'Rejected'], true)) { $mStatus = ''; }
  $mQ      = trim((string) input('mq'));
  // Event Mode filter: offered while the list can hold events (all types or an event type).
  $mModeOn = $mType === '' || is_event_type($mType);
  $mMode   = $mModeOn ? event_mode_normalize(input('mmode')) : null;

  $shown = $myRecords;
  if ($mType   !== '') { $shown = array_filter($shown, fn($r) => $r['_type_key'] === $mType); }
  if ($mMode   !== null) { $shown = array_filter($shown, fn($r) => is_event_type($r['_type_key'] ?? '') && event_mode_normalize($r['mode'] ?? '') === $mMode); }
  if ($mStatus !== '') { $shown = array_filter($shown, fn($r) => ($r['status'] ?? '') === $mStatus); }
  if ($mQ      !== '') {
    $needle = mb_strtolower($mQ);
    $shown = array_filter($shown, fn($r) => mb_strpos(mb_strtolower((string) ($r['_title'] ?? '')), $needle) !== false);
  }
  $shown = array_values($shown);
  $mFilter = $mType !== '' || $mStatus !== '' || $mQ !== '' || $mMode !== null;
?>
<?php $mActive = ($mType !== '' ? 1 : 0) + ($mStatus !== '' ? 1 : 0) + ($mQ !== '' ? 1 : 0) + ($mMode !== null ? 1 : 0); ?>
<div class="card">
  <div class="card-head">
    <div><div class="card-title">My Submissions</div>
      <div class="card-sub"><?= $mFilter ? count($shown) . ' of ' . count($myRecords) : count($myRecords) . ' total' ?> records</div></div>
  </div>
  <form method="get" class="fbar fbar-flush">
    <input type="hidden" name="type" value="<?= e($selectedType) ?>">

    <label class="fb-field"><span class="fb-k">Record type</span>
      <select name="mtype" onchange="this.form.submit()">
        <option value="">All</option>
        <?php foreach ($types as $key => $t): ?>
          <option value="<?= e($key) ?>" <?= $mType === $key ? 'selected' : '' ?>><?= e($t['label']) ?></option>
        <?php endforeach; ?>
      </select>
    </label>

    <?php if ($mModeOn): ?>
      <label class="fb-field" title="Online / Offline / Hybrid — applies to events"><span class="fb-k">Event Mode</span>
        <select name="mmode" onchange="this.form.submit()">
          <option value="">All Modes</option>
          <?php foreach (event_modes() as $m): ?>
            <option value="<?= e($m) ?>" <?= $mMode === $m ? 'selected' : '' ?>><?= e($m) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
    <?php endif; ?>

    <label class="fb-field"><span class="fb-k">Status</span>
      <select name="mstatus" onchange="this.form.submit()">
        <option value="">All</option>
        <?php foreach (['Approved', 'Dean Pending', 'HOD Pending', 'Submitted', 'Draft', 'Rejected'] as $o): ?>
          <option value="<?= $o ?>" <?= $mStatus === $o ? 'selected' : '' ?>><?= $o ?></option>
        <?php endforeach; ?>
      </select>
    </label>

    <label class="fb-field fb-search">
      <?= icon('search', 15) ?>
      <input type="search" name="mq" value="<?= e($mQ) ?>" placeholder="Search title…" aria-label="Search your submissions">
      <button type="submit" class="fb-go" title="Search" aria-label="Search"><?= icon('arrow-right', 14) ?></button>
    </label>

    <span class="fbar-end">
      <?php if ($mActive): ?>
        <span class="fbar-count"><?= (int) ($mActive) ?> active</span>
        <a class="fbar-clear" href="<?= e(url('upload.php?type=' . $selectedType)) ?>"><?= icon('x', 13) ?> Clear all</a>
      <?php else: ?>
        <span class="fbar-note">All your submissions</span>
      <?php endif; ?>
    </span>
  </form>
  <div class="card-body" style="padding:0">
    <?php if (empty($shown)): ?>
      <div class="empty"><div class="ic"><?= icon($mFilter ? 'filter' : 'upload', 20) ?></div><p><?= $mFilter ? 'No submissions match these filters' : 'No submissions yet' ?></p></div>
    <?php else: ?>
      <div class="table-wrap"><table class="data"><thead><tr>
        <th style="padding-left:24px">Record</th><th>Type</th><th>Proof</th><th>Status</th><th>Submitted</th>
      </tr></thead><tbody>
      <?php foreach (array_slice($shown, 0, 50) as $r):
        $statusBadge = ['Draft'=>'neutral','Submitted'=>'info','HOD Pending'=>'info','Dean Pending'=>'warning','Approved'=>'success','Rejected'=>'danger'];
      ?>
        <tr>
          <td style="padding-left:24px"><div style="font-weight:500;max-width:350px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis"><?= e($r['_title']) ?></div></td>
          <td><span class="badge badge-neutral"><?= e($r['_type_label']) ?></span><?php if (is_event_type($r['_type_key'] ?? '')): ?> <?= event_mode_badge($r['mode'] ?? null) ?><?php endif; ?></td>
          <td>
            <?= render_proof_cell($r['proof_file'] ?? null, $r['_type_key'] ?? null, (int)($r['id'] ?? 0), $r['certificate_link'] ?? $r['document_link'] ?? null) ?>
          </td>
          <td>
            <span class="badge badge-<?= $statusBadge[$r['status']] ?? 'neutral' ?>"><?= e($r['status']) ?></span>
            <?php if (($r['status'] ?? '') === 'Draft'): ?>
              <a href="<?= e(url('upload.php?type=' . urlencode($r['_type_key']) . '&edit_id=' . (int)$r['id'])) ?>" class="btn btn-ghost btn-sm" style="margin-left:6px; padding:2px 8px; font-size:11px;" title="<?= record_requires_approval($r['_type_key']) ? 'Submit and Review this draft' : 'Submit this draft' ?>"><?= icon('check', 12) ?> <?= record_requires_approval($r['_type_key']) ? 'Submit and Review' : 'Submit' ?></a>
            <?php endif; ?>
          </td>
          <td class="card-sub" title="<?= e(date('d M Y, h:i A', strtotime($r['created_at']))) ?>"><?= e(time_ago($r['created_at'])) ?></td>
        </tr>
      <?php endforeach; ?></tbody></table></div>
    <?php endif; ?>
  </div>
</div>
<?php endif; ?>

<script>
// ATTS Form Studio Dynamic Interactive Engine
document.addEventListener('DOMContentLoaded', function() {
  const form = document.querySelector('form.card-body, form[method="post"]');
  if (!form) return;

  // 1. Live Formula Calculations
  function evaluateFormulas() {
    const calcFields = document.querySelectorAll('.js-calc-field');
    if (!calcFields.length) return;

    // Gather current numeric values from form
    const values = {};
    const inputs = form.querySelectorAll('input, select, textarea');
    inputs.forEach(inp => {
      const name = inp.getAttribute('name') || inp.getAttribute('data-field-key');
      if (!name) return;
      const cleanName = name.replace(/\[.*\]/, '');
      const rawVal = inp.value ? inp.value.trim() : '';
      const numVal = parseFloat(rawVal);
      values[cleanName] = isNaN(numVal) ? 0 : numVal;
      values[name] = isNaN(numVal) ? 0 : numVal;
    });

    calcFields.forEach(cf => {
      const formula = cf.getAttribute('data-formula');
      if (!formula) return;

      try {
        // Handle Division by zero explicitly before eval
        let expr = formula.replace(/\{([a-zA-Z0-9_]+)\}/g, function(match, token) {
          return '(' + (values[token] !== undefined ? values[token] : 0) + ')';
        });

        // Check for safe tokens: digits, parentheses, +, -, *, /, ., spaces
        if (!/^[\d\s\(\)\+\-\*\/\.]*$/.test(expr)) {
          return;
        }

        // Division by zero safeguard
        if (expr.includes('/')) {
          // Check denominator
          const divParts = expr.split('/');
          if (divParts.length > 1) {
            const denomExpr = divParts[1].replace(/\).*/, '');
            try {
              const denomVal = Function('"use strict"; return (' + denomExpr + ')')();
              if (denomVal <= 0) {
                cf.value = '0.00';
                return;
              }
            } catch (e) {}
          }
        }

        const result = Function('"use strict"; return (' + expr + ')')();
        if (typeof result === 'number' && !isNaN(result) && isFinite(result)) {
          const isPct = formula.includes('100') || cf.getAttribute('data-field-key', '').includes('index') || cf.getAttribute('data-field-key', '').includes('percent');
          if (isPct) {
            cf.value = result.toFixed(2);
          } else if (Number.isInteger(result)) {
            cf.value = result.toString();
          } else {
            cf.value = result.toFixed(2);
          }
        } else {
          cf.value = '0.00';
        }
      } catch (err) {
        // Keep previous or show 0.00
      }
    });
  }

  // Trigger calculations on input
  form.addEventListener('input', evaluateFormulas);
  form.addEventListener('change', evaluateFormulas);
  evaluateFormulas(); // Initial run

  // 2. Dynamic Count-Driven Repeated Groups
  const groupContainers = document.querySelectorAll('.js-repeated-group-container');
  groupContainers.forEach(container => {
    const fKey = container.getAttribute('data-field-key');
    const drivenBy = container.getAttribute('data-driven-by');
    let subFields = [];
    try {
      subFields = JSON.parse(container.getAttribute('data-subfields') || '[]');
    } catch(e) {}

    if (!drivenBy) return;

    const countInput = form.querySelector('[name="' + drivenBy + '"], [data-field-key="' + drivenBy + '"]');
    if (!countInput) return;

    const wrapper = container.querySelector('.js-repeated-rows-wrapper');
    const badge = container.querySelector('.js-group-count-badge');

    function syncRows(interactive) {
      const targetCount = Math.max(0, parseInt(countInput.value) || 0);
      const currentRows = wrapper.querySelectorAll('.js-repeated-row');
      const currentCount = currentRows.length;

      if (targetCount === currentCount) return;

      if (targetCount < currentCount) {
        // Check if any row to be discarded has entered values
        if (interactive) {
          let hasEnteredData = false;
          for (let i = targetCount; i < currentCount; i++) {
            const inps = currentRows[i].querySelectorAll('input, select, textarea');
            inps.forEach(inp => {
              if (inp.value && inp.value.trim() !== '') hasEnteredData = true;
            });
          }

          if (hasEnteredData) {
            const confirmDiscard = confirm('Decreasing count from ' + currentCount + ' to ' + targetCount + ' will remove populated rows. Continue?');
            if (!confirmDiscard) {
              countInput.value = currentCount;
              return;
            }
          }
        }

        // Remove extra rows
        for (let i = currentCount - 1; i >= targetCount; i--) {
          currentRows[i].remove();
        }
      } else {
        // Add new rows
        const emptyNotice = wrapper.querySelector('.js-empty-group-notice');
        if (emptyNotice) emptyNotice.remove();

        for (let idx = currentCount; idx < targetCount; idx++) {
          const rowDiv = document.createElement('div');
          rowDiv.className = 'js-repeated-row';
          rowDiv.setAttribute('data-row-index', idx);
          rowDiv.style.cssText = 'background:#FFFFFF; border:1px solid #E2E8F0; border-radius:6px; padding:12px; display:grid; grid-template-columns:repeat(' + Math.max(1, subFields.length) + ', 1fr); gap:12px; align-items:center;';

          subFields.forEach(sf => {
            const fieldDiv = document.createElement('div');
            fieldDiv.className = 'field';
            fieldDiv.style.margin = '0';

            const label = document.createElement('label');
            label.style.cssText = 'font-size:11px; font-weight:600; color:#475569; margin-bottom:4px;';
            label.innerHTML = (sf.label || 'Item') + ' #' + (idx + 1) + ' <span class="req">*</span>';

            const input = document.createElement('input');
            input.className = 'input js-repeated-input';
            input.type = 'text';
            input.name = fKey + '[' + idx + '][' + sf.key + ']';
            input.placeholder = 'Enter ' + (sf.label || 'value').toLowerCase();
            input.required = true;

            fieldDiv.appendChild(label);
            fieldDiv.appendChild(input);
            rowDiv.appendChild(fieldDiv);
          });

          wrapper.appendChild(rowDiv);
        }
      }

      const finalRows = wrapper.querySelectorAll('.js-repeated-row');
      if (badge) badge.textContent = finalRows.length;

      if (finalRows.length === 0 && !wrapper.querySelector('.js-empty-group-notice')) {
        const notice = document.createElement('div');
        notice.className = 'js-empty-group-notice';
        notice.style.cssText = 'font-size:12px; color:#64748B; font-style:italic; padding:8px 0;';
        notice.textContent = 'Set "' + drivenBy.replace(/_/g, ' ') + '" above to generate rows.';
        wrapper.appendChild(notice);
      }
    }

    countInput.addEventListener('input', function() { syncRows(true); });
    countInput.addEventListener('change', function() { syncRows(true); });
    syncRows(false); // Initial load without confirm popup
  });

  // 3. Faculty Select auto-fill Faculty Department
  const facultySelects = document.querySelectorAll('.js-faculty-select');
  facultySelects.forEach(fSel => {
    const targetDeptKey = fSel.getAttribute('data-target-dept') || 'faculty_dept';
    function updateFacultyDept() {
      const selectedOpt = fSel.options[fSel.selectedIndex];
      if (!selectedOpt) return;
      const dept = selectedOpt.getAttribute('data-dept') || '';
      const deptInput = form.querySelector('[name="' + targetDeptKey + '"], [data-field-key="' + targetDeptKey + '"]');
      if (deptInput && dept) {
        deptInput.value = dept;
        deptInput.dispatchEvent(new Event('change', { bubbles: true }));
      }
    }
    fSel.addEventListener('change', updateFacultyDept);
    if (fSel.value) updateFacultyDept();
  });

  // 4. Conditional Fields Controller
  const condFields = document.querySelectorAll('[data-cond-field]');
  function updateConditionals() {
    condFields.forEach(el => {
      const condField = el.getAttribute('data-cond-field');
      const condOp = el.getAttribute('data-cond-op') || 'equals';
      const condVal = (el.getAttribute('data-cond-val') || '').toLowerCase().trim();

      const ctrl = form.querySelector('[name="' + condField + '"], [data-field-key="' + condField + '"]');
      if (!ctrl) return;

      const currentVal = (ctrl.value || '').toLowerCase().trim();
      let isVisible = false;

      if (condOp === 'equals') {
        isVisible = (currentVal === condVal);
      } else if (condOp === 'not_equals') {
        isVisible = (currentVal !== condVal && currentVal !== '');
      } else if (condOp === 'not_empty') {
        isVisible = (currentVal !== '');
      }

      el.style.display = isVisible ? '' : 'none';

      // Toggle required attribute on child inputs so validation doesn't block hidden fields
      const inputs = el.querySelectorAll('input, select, textarea');
      inputs.forEach(inp => {
        if (!isVisible) {
          if (inp.hasAttribute('required')) {
            inp.setAttribute('data-was-required', '1');
            inp.removeAttribute('required');
          }
        } else {
          if (inp.getAttribute('data-was-required') === '1') {
            inp.setAttribute('required', 'required');
          }
        }
      });
    });
  }

  form.addEventListener('change', updateConditionals);
  updateConditionals(); // Initial run
});
</script>

<?php require __DIR__ . '/inc/footer.php'; ?>
