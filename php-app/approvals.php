<?php
require_once __DIR__ . '/inc/auth.php';
require_once __DIR__ . '/models/Record.php';
require_once __DIR__ . '/models/Department.php';

$user = require_role(['Admin', 'HoD', 'Dean', 'Coordinator']);
$canProcess = in_array($user['role'], ['Admin', 'Dean'], true);

// A Coordinator or HoD may only review their own department; Admin/Dean may review any.

$scopeDept = in_array($user['role'], ['HoD', 'Coordinator'], true) ? ($user['department'] ?? null) : null;

// The system-wide active academic year
$activeYear = active_academic_year();

/** Resolve proof attachment filename and public URL safely with no state leakage. */
function approvals_resolve_proof(array $r): array {
    $proof = !empty($r['proof_file']) ? $r['proof_file'] : (
        $r['proofs'] ?? $r['document_link'] ?? $r['certificate_link'] ?? 
        $r['report_link'] ?? $r['proceedings_link'] ?? $r['appointment_order_link'] ?? null
    );
    $url = !empty($proof) ? proof_url($proof) : '';
    return [$proof, $url];
}

// Handle all review, edit request, and approval actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    if (input('process_action') !== '') {
        if (!$canProcess) {
            flash('error', 'Unauthorized: Only Dean and Administrator can process edit requests.');
            redirect('/approvals.php?tab=requests');
        }
        $pAction       = (string) input('process_action');
        $ticketId      = (int) input('ticket_id');
        $adminComments = trim((string) input('admin_comments'));

        [$ok, $msg] = edit_request_process($ticketId, $pAction, $adminComments, (int) $user['id'], (string) $user['role']);
        flash($ok ? 'success' : 'error', $msg);
        redirect('/approvals.php?tab=requests');
    }    if ($user['role'] !== 'Admin' && academic_year_is_locked($activeYear)) {
        flash('error', "Academic year {$activeYear} cycle is locked by Administrator. Workflow actions are frozen for all roles.");
        redirect('/approvals.php');
    }
    $action = (string) input('review_action');

    // SECURITY: HoD must never be able to approve or reject records directly!
    if ($user['role'] === 'HoD' && in_array($action, ['approve', 'reject', 'approve_all'], true)) {
        flash('error', 'HoD is a reviewer only and cannot approve or reject submitted records. To request changes, use Request Edit to Dean.');
        redirect('/approvals.php');
    }

    if ($action === 'create_edit_request' || $action === 'request_edit') {
        if (!in_array($user['role'], ['HoD', 'Admin'], true)) {
            flash('error', 'Only HoD or Admin can submit an Edit Request.');
            redirect('/approvals.php');
        }
        $fromTab = (string) input('from_tab');
        $targetTab = ($fromTab === 'requests') ? 'requests' : 'records';
        [$ok, $msg] = edit_request_create($_POST, $user);
        flash($ok ? 'success' : 'error', $msg);
        redirect('/approvals.php?tab=' . $targetTab);
    } elseif ($action === 'approve_edit_request') {
        if (!in_array($user['role'], ['Dean', 'Admin'], true)) {
            flash('error', 'Only Dean or Admin can approve Edit Requests.');
            redirect('/approvals.php');
        }
        $reqId   = (int) input('request_id');
        $comment = (string) input('decision_comment');
        [$ok, $msg] = edit_request_review($reqId, 'approve', $comment, $user);
        flash($ok ? 'success' : 'error', $msg);
        redirect('/approvals.php?tab=requests');
    } elseif ($action === 'reject_edit_request') {
        if (!in_array($user['role'], ['Dean', 'Admin'], true)) {
            flash('error', 'Only Dean or Admin can reject Edit Requests.');
            redirect('/approvals.php');
        }
        $reqId   = (int) input('request_id');
        $comment = (string) input('decision_comment');
        [$ok, $msg] = edit_request_review($reqId, 'reject', $comment, $user);
        flash($ok ? 'success' : 'error', $msg);
        redirect('/approvals.php?tab=requests');
    } elseif ($action === 'acknowledge_review') {
        if (!in_array($user['role'], ['HoD', 'Admin'], true)) {
            flash('error', 'Only HoD or Admin can acknowledge record review.');
            redirect('/approvals.php');
        }
        $type = (string) input('record_type');
        $id   = (int)    input('record_id');
        [$ok, $msg] = record_acknowledge_review($type, $id, $user);
        flash($ok ? 'success' : 'error', $msg);
        redirect('/approvals.php?tab=records');
    } elseif ($action === 'dean_request_edit') {
        if (!in_array($user['role'], ['Dean', 'Admin'], true)) {
            flash('error', 'Only Dean or Admin can request edits on records.');
            redirect('/approvals.php');
        }
        $type = (string) input('record_type');
        $id   = (int)    input('record_id');
        $reason = trim((string) input('reason'));
        $field = trim((string) input('specific_field'));
        $currVal = trim((string) input('current_value'));
        $reqVal = trim((string) input('requested_value'));
        [$ok, $msg] = record_request_edit_by_dean($type, $id, $user, $reason, $field, $currVal, $reqVal);
        flash($ok ? 'success' : 'error', $msg);
        $fromTab = (string) input('from_tab');
        redirect('/approvals.php?tab=' . ($fromTab ?: 'records'));
    } elseif ($action === 'approve_all') {
        if ($user['role'] === 'HoD') {
            flash('error', 'HoD is a reviewer only and cannot approve records directly.');
            redirect('/approvals.php');
        }
        [$ok, $msg] = records_bulk_approve((string) input('department'), (int) $user['id'], $scopeDept, $user['role'], $activeYear);
        flash($ok ? 'success' : 'error', $msg);
        redirect('/approvals.php');
    } else {
        if ($user['role'] === 'HoD' && in_array($action, ['approve', 'reject'], true)) {
            flash('error', 'HoD is a reviewer only and cannot approve or reject submitted records.');
            redirect('/approvals.php');
        }
        $type   = (string) input('record_type');
        $id     = (int)    input('record_id');
        $remark = (string) input('review_remark');
        [$ok, $msg] = record_review($type, $id, $action, $remark, $user['id'], $scopeDept, $user['role'], $activeYear);
        flash($ok ? 'success' : 'error', $msg);
        $fromTab = (string) input('from_tab');
        redirect('/approvals.php' . ($fromTab ? '?tab=' . $fromTab : ''));
    }
}

$types       = record_types();
$departments = departments_all();

// Filters
$filterDept = in_array($user['role'], ['Admin', 'Dean'], true) ? (trim((string) input('department')) ?: null) : null;
$filterType = (string) input('type');
if (!isset($types[$filterType])) { $filterType = ''; }
$search = trim((string) input('q'));
// Event Mode filter: offered while the list can hold events (all types or an event type).
$filterModeOn = $filterType === '' || is_event_type($filterType);
$filterMode   = $filterModeOn ? event_mode_normalize(input('event_mode')) : null;

// Department scope
$effectiveDept = $scopeDept ?? $filterDept;

$currentTab = (string) input('tab');
$defaultTab = match ($user['role']) {
    'Dean'        => 'requests',
    'Coordinator' => 'pending',
    'HoD'         => 'records',
    default       => 'pending',
};
if (!in_array($currentTab, ['records', 'requests', 'pending', 'corrections', 'history'], true)) {
    $currentTab = $defaultTab;
}
if ($user['role'] === 'HoD' && $currentTab === 'pending') {
    $currentTab = 'records';
}

$records = pending_records($effectiveDept, null, $user['role'], $activeYear);

if ($user['role'] === 'HoD' || ($user['role'] === 'Dean' && $currentTab === 'records') || ($user['role'] === 'Admin' && $currentTab === 'records')) {
    $allDeptRecords = [];
    $targetDept = ($user['role'] === 'HoD') ? $scopeDept : $filterDept;
    foreach ($types as $key => $t) {
        $recs = records_list($key, $targetDept, null, null, null, null, $activeYear);
        foreach ($recs as $r) {
            $r['_type_key']   = $key;
            $r['_type_label'] = $t['label'];
            $r['_title']      = $r[$t['title_col']] ?? '(untitled)';
            $allDeptRecords[] = $r;
        }
    }
    usort($allDeptRecords, fn($a, $b) => strtotime($b['created_at'] ?? '1970-01-01') <=> strtotime($a['created_at'] ?? '1970-01-01'));
    $records = $allDeptRecords;
}

if ($user['role'] === 'HoD') {
    $editRequests = edit_requests_list($scopeDept, null, null, (int)$user['id']);
} elseif ($user['role'] === 'Coordinator') {
    $editRequests = edit_requests_list($scopeDept, 'Approved', null);
} elseif ($user['role'] === 'Dean') {
    $editRequests = edit_requests_list($filterDept, null, null);
} else {     $editRequests = edit_requests_list($filterDept, null, null);
}

$pendingRequests = array_values(array_filter($editRequests, fn($er) => $er['status'] === 'Pending'));
$historyRequests = array_values(array_filter($editRequests, fn($er) => in_array($er['status'], ['Approved', 'Rejected', 'Completed'], true)));

$authorizedCorrections = [];
if ($user['role'] === 'Coordinator' || $user['role'] === 'Admin') {
    foreach ($types as $key => $t) {
        $cRecs = records_list($key, $scopeDept, 'Unlocked for Edit', null, null, null, $activeYear);
        foreach ($cRecs as $cr) {
            $cr['_type_key']   = $key;
            $cr['_type_label'] = $t['label'];
            $cr['_title']      = $cr[$t['title_col']] ?? '(untitled)';
            
            try {
                $erStmt = db()->prepare("SELECT * FROM edit_requests WHERE record_id = ? AND record_type = ? ORDER BY id DESC LIMIT 1");
                $erStmt->execute([(int)$cr['id'], $key]);
                $cr['_edit_request'] = $erStmt->fetch(PDO::FETCH_ASSOC) ?: null;
            } catch (\PDOException $e) {
                $cr['_edit_request'] = null;
            }
            
            $authorizedCorrections[] = $cr;
        }
    }
    usort($authorizedCorrections, fn($a, $b) => strtotime($b['updated_at'] ?? $b['created_at']) <=> strtotime($a['updated_at'] ?? $a['created_at']));
}

// Filter records
if ($filterType !== '') {
    $records = array_values(array_filter($records, fn($r) => $r['_type_key'] === $filterType));
}
if ($filterMode !== null) {
    $records = array_values(array_filter($records, fn($r) => is_event_type($r['_type_key'] ?? '') && event_mode_normalize($r['mode'] ?? '') === $filterMode));
}
if ($search !== '') {
    $needle = mb_strtolower($search);
    $records = array_values(array_filter($records, function ($r) use ($needle) {
        $hay = mb_strtolower(($r['_title'] ?? '') . ' ' . ($r['faculty_name'] ?? $r['candidate_name'] ?? $r['student_name'] ?? '') . ' ' . ($r['department'] ?? ''));
        return mb_strpos($hay, $needle) !== false;
    }));
}

$hasFilter = $filterDept || $filterType !== '' || $search !== '' || $filterMode !== null;

// Page Titles & Breadcrumbs
$isHod = $user['role'] === 'HoD';
$pageTitle = match ($user['role']) {
    'HoD'         => 'Review Records',
    'Coordinator' => 'Approvals & Verifications',
    'Dean'        => 'Governance & Approvals',
    default       => 'Approvals',
};
$breadcrumb = $isHod ? 'Review Records' : 'Approvals';
require __DIR__ . '/inc/header.php';
?>

<?php $activeCount = ($filterDept ? 1 : 0) + ($filterType !== '' ? 1 : 0) + ($search !== '' ? 1 : 0) + ($filterMode !== null ? 1 : 0); ?>
<div class="page-head" style="display:flex; justify-content:space-between; align-items:flex-start; flex-wrap:wrap; gap:16px; margin-bottom:20px">
  <div>
    <h1 style="font-size:24px; font-weight:700; color:#0F172A; margin:0 0 4px"><?= e($pageTitle) ?></h1>
    <div class="sub" style="font-size:13px; color:#64748B">
      <?php if ($user['role'] === 'HoD'): ?>
        <?= count($records) ?> department record<?= count($records) !== 1 ? 's' : '' ?> under review<?= $scopeDept ? ' · ' . e($scopeDept) : '' ?>
      <?php elseif ($user['role'] === 'Coordinator'): ?>
        <?= count($records) ?> pending verification · <?= count($authorizedCorrections) ?> authorized correction<?= count($authorizedCorrections) !== 1 ? 's' : '' ?><?= $scopeDept ? ' · ' . e($scopeDept) : '' ?>
      <?php elseif ($user['role'] === 'Dean'): ?>
        <?= count($pendingRequests) ?> pending edit request<?= count($pendingRequests) !== 1 ? 's' : '' ?> awaiting decision
      <?php else: ?>
        <?= count($records) ?> record<?= count($records) !== 1 ? 's' : '' ?> awaiting action
      <?php endif; ?>
    </div>
  </div>

  <!-- Role-specific tab navigation -->
  <div style="display:flex; flex-wrap:wrap; gap:6px; background:#F1F5F9; padding:4px; border-radius:10px; border:1px solid #E2E8F0; max-width:100%">
    <?php if ($user['role'] === 'HoD'): ?>
      <a href="?tab=records" class="btn btn-sm <?= $currentTab === 'records' ? 'btn-primary' : 'btn-ghost' ?>" style="font-size:12px; height:32px; border-radius:8px">
        <?= icon('file-text', 14) ?> Department Records (<?= count($records) ?>)
      </a>
      <a href="?tab=requests" class="btn btn-sm <?= $currentTab === 'requests' ? 'btn-primary' : 'btn-ghost' ?>" style="font-size:12px; height:32px; border-radius:8px">
        <?= icon('pencil', 14) ?> My Edit Requests (<?= count($editRequests) ?>)
      </a>
    <?php elseif ($user['role'] === 'Coordinator'): ?>
      <a href="?tab=pending" class="btn btn-sm <?= $currentTab === 'pending' ? 'btn-primary' : 'btn-ghost' ?>" style="font-size:12px; height:32px; border-radius:8px">
        <?= icon('check', 14) ?> Pending Verification (<?= count($records) ?>)
      </a>
      <a href="?tab=corrections" class="btn btn-sm <?= $currentTab === 'corrections' ? 'btn-primary' : 'btn-ghost' ?>" style="font-size:12px; height:32px; border-radius:8px; <?= count($authorizedCorrections) > 0 ? 'border:1px solid #A7F3D0; font-weight:700;' : '' ?>">
        <?= icon('pencil', 14) ?> Approved by Dean · Corrections (<?= count($authorizedCorrections) ?>)
      </a>
      <a href="?tab=requests" class="btn btn-sm <?= $currentTab === 'requests' ? 'btn-primary' : 'btn-ghost' ?>" style="font-size:12px; height:32px; border-radius:8px">
        <?= icon('file-text', 14) ?> Dean-Approved Requests (<?= count($editRequests) ?>)
      </a>
    <?php elseif ($user['role'] === 'Dean'): ?>
      <a href="?tab=requests" class="btn btn-sm <?= $currentTab === 'requests' ? 'btn-primary' : 'btn-ghost' ?>" style="font-size:12px; height:32px; border-radius:8px">
        <?= icon('pencil', 14) ?> Edit Requests (<?= count($pendingRequests) > 0 ? count($pendingRequests) . ' pending' : count($editRequests) ?>)
      </a>
      <a href="?tab=records" class="btn btn-sm <?= $currentTab === 'records' ? 'btn-primary' : 'btn-ghost' ?>" style="font-size:12px; height:32px; border-radius:8px">
        <?= icon('file-text', 14) ?> Department Records (<?= count($records) ?>)
      </a>
      <a href="?tab=history" class="btn btn-sm <?= $currentTab === 'history' ? 'btn-primary' : 'btn-ghost' ?>" style="font-size:12px; height:32px; border-radius:8px">
        <?= icon('clock', 14) ?> Decision History (<?= count($historyRequests) ?>)
      </a>
    <?php else: ?>
      <a href="?tab=pending" class="btn btn-sm <?= $currentTab === 'pending' ? 'btn-primary' : 'btn-ghost' ?>" style="font-size:12px; height:32px; border-radius:8px">
        <?= icon('check', 14) ?> Pending Records
      </a>
      <a href="?tab=records" class="btn btn-sm <?= $currentTab === 'records' ? 'btn-primary' : 'btn-ghost' ?>" style="font-size:12px; height:32px; border-radius:8px">
        <?= icon('file-text', 14) ?> Department Records (<?= count($records) ?>)
      </a>
      <a href="?tab=requests" class="btn btn-sm <?= $currentTab === 'requests' ? 'btn-primary' : 'btn-ghost' ?>" style="font-size:12px; height:32px; border-radius:8px">
        <?= icon('pencil', 14) ?> Edit Requests (<?= count($pendingRequests) > 0 ? count($pendingRequests) . ' pending' : count($editRequests) ?>)
      </a>
      <a href="?tab=history" class="btn btn-sm <?= $currentTab === 'history' ? 'btn-primary' : 'btn-ghost' ?>" style="font-size:12px; height:32px; border-radius:8px">
        <?= icon('clock', 14) ?> History
      </a>
    <?php endif; ?>
  </div>
</div>

<?php $isYearLocked = academic_year_is_locked($activeYear); ?>
<?php if ($isYearLocked): ?>
  <div style="background:#FEF2F2;border:1px solid #FECACA;border-left:4px solid #DC2626;border-radius:10px;padding:14px 18px;margin-bottom:20px;display:flex;align-items:center;gap:12px">
    <div style="width:36px;height:36px;border-radius:8px;background:#FEE2E2;display:flex;align-items:center;justify-content:center;flex-shrink:0;color:#DC2626">
      <?= icon('lock', 20) ?>
    </div>
    <div style="flex:1">
      <div style="font-weight:700;font-size:13px;color:#991B1B">Academic Year <?= e($activeYear) ?> Cycle is Locked</div>
      <div style="font-size:12px;color:#B91C1C;margin-top:2px">
        The Administrator has locked this academic year cycle following an Executive Meeting. Reviews and approvals are frozen across all roles.
      </div>
    </div>
  </div>
<?php endif; ?>

<style>
  /* Pending-records table: fixed layout that fits the card (no sideways scroll) */
  .pr-wrap { overflow-x:auto; -webkit-overflow-scrolling:touch; }
  table.data.pr-table { width:100%; min-width:960px; border-collapse:collapse; vertical-align:middle; }
  table.data.pr-table thead th {
    font-size:11px; font-weight:700; letter-spacing:.05em; text-transform:uppercase; color:#64748B;
    background:#F8FAFC; padding:11px 14px; border-bottom:1px solid #E2E8F0; white-space:nowrap;
  }
  table.data.pr-table tbody td {
    padding:12px 14px; vertical-align:middle; font-size:12.5px;
    border-bottom:1px solid #F1F5F9; min-width:0;
  }
  table.data.pr-table thead th:first-child, table.data.pr-table tbody td:first-child { padding-left:18px; }
  table.data.pr-table thead th:last-child, table.data.pr-table tbody td:last-child { padding-right:18px; }
  table.data.pr-table tbody tr.pr-row:hover { background:#FAFBFD; }
  table.data.pr-table tbody tr.pr-row td:first-child { box-shadow:inset 3.5px 0 0 var(--pr-accent, #CBD5E1); }
  table.data.pr-table .pr-right, table.data.pr-table td.pr-actions-cell { text-align:right; }
  tr.pr-st-submitted{--pr-accent:#3B82F6} tr.pr-st-unlocked{--pr-accent:#10B981} tr.pr-st-requested{--pr-accent:#F59E0B}
  tr.pr-st-resubmitted{--pr-accent:#6366F1} tr.pr-st-approved{--pr-accent:#10B981} tr.pr-st-rejected{--pr-accent:#EF4444}

  .pr-title { display:block; font-weight:700; font-size:13.5px; color:#0F172A; text-decoration:none;
    line-height:1.35; margin-bottom:3px; transition:color .15s; word-break:break-word; }
  .pr-title:hover { color:#FF4F01; }
  .pr-sub { font-size:11.5px; color:#64748B; margin-top:2px; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
  .pr-meta { display:flex; align-items:center; gap:5px; font-size:11px; color:#94A3B8; margin-top:3px; }
  
  .pr-note { display:inline-flex; align-items:flex-start; gap:6px; font-size:11px; line-height:1.4; color:#1E40AF;
    background:#EFF6FF; border:1px solid #DBEAFE; border-left:3px solid #3B82F6; padding:4px 9px; border-radius:6px; margin-top:5px; max-width:100%; }
  .pr-note-tag { font-weight:700; color:#1D4ED8; white-space:nowrap; }
  .pr-note-text { flex:1; word-break:break-word; }

  .pr-stack { display:flex; flex-direction:column; align-items:flex-start; gap:4px; }
  .pr-type { display:inline-block; max-width:100%; font-size:11px; font-weight:600; color:#1D4ED8; background:#EFF6FF;
    border:1px solid #DBEAFE; padding:2px 8px; border-radius:999px; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
  .pr-tag { display:inline-flex; align-items:center; gap:4px; font-size:10.5px; font-weight:700; padding:2px 8px;
    border-radius:999px; border:1px solid transparent; white-space:nowrap; }
  .pr-tag.is-blue   { background:#EFF6FF; color:#1D4ED8; border-color:#BFDBFE; }
  .pr-tag.is-green  { background:#ECFDF5; color:#047857; border-color:#A7F3D0; }
  .pr-tag.is-amber  { background:#FFFBEB; color:#B45309; border-color:#FCD34D; }
  .pr-tag.is-indigo { background:#EEF2FF; color:#4338CA; border-color:#C7D2FE; }
  .pr-tag.is-red    { background:#FEF2F2; color:#B91C1C; border-color:#FECACA; }
  .pr-tag.is-grey   { background:#F1F5F9; color:#475569; border-color:#E2E8F0; }

  .pr-proof { display:inline-flex; align-items:center; gap:3px; }
  .pr-pbtn { display:inline-flex; align-items:center; justify-content:center; gap:4px; height:27px; padding:0 8px;
    font-size:11px; font-weight:600; color:#334155; background:#fff; border:1px solid #CBD5E1; border-radius:6px;
    text-decoration:none; cursor:pointer; transition:all .15s; }
  .pr-pbtn:hover { border-color:#94A3B8; color:#0F172A; }
  .pr-pbtn.is-icon { width:27px; padding:0; }
  .pr-pbtn.is-view { color:#1D4ED8; background:#EFF6FF; border-color:#BFDBFE; }
  .pr-pbtn.is-view:hover { background:#DBEAFE; border-color:#93C5FD; }
  .pr-noproof-badge { display:inline-flex; align-items:center; gap:4px; font-size:11px; font-weight:500;
    color:#94A3B8; background:#F8FAFC; border:1px solid #E2E8F0; padding:3px 8px; border-radius:6px; }

  .dept-icon-pill { width:28px; height:28px; border-radius:7px; background:#EFF6FF; border:1px solid #DBEAFE;
    color:#1D4ED8; display:inline-flex; align-items:center; justify-content:center; flex-shrink:0; }
  .btn-approve-dept { background:#ECFDF5; color:#047857; border:1px solid #A7F3D0; font-weight:600;
    height:28px; padding:0 10px; font-size:11.5px; border-radius:6px; display:inline-flex; align-items:center; gap:4px; transition:all .15s ease; }
  .btn-approve-dept:hover { background:#047857; color:#FFFFFF; border-color:#047857; }

  /* Actions column: strictly unified single-row action cluster */
  .pr-actions {
    display: inline-flex;
    align-items: center;
    justify-content: flex-end;
    gap: 4px;
    white-space: nowrap !important;
    flex-wrap: nowrap !important;
  }
  .pr-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 4px;
    height: 27px;
    padding: 0 7.5px;
    font-size: 11px;
    font-weight: 600;
    border-radius: 6px;
    border: 1px solid transparent;
    text-decoration: none;
    cursor: pointer;
    white-space: nowrap !important;
    line-height: 1;
    flex-shrink: 0;
    transition: all .15s ease;
  }
  .pr-btn:hover { transform: translateY(-1px); }
  .pr-btn.is-ghost { background:#FFFFFF; color:#334155; border-color:#CBD5E1; }
  .pr-btn.is-ghost:hover { border-color:#2563EB; color:#2563EB; background:#EFF6FF; }
  .pr-btn.is-approve { background:#ECFDF5; color:#047857; border-color:#A7F3D0; }
  .pr-btn.is-approve:hover { background:#047857; color:#FFFFFF; border-color:#047857; }
  .pr-btn.is-reject { background:#FEF2F2; color:#B91C1C; border-color:#FECACA; }
  .pr-btn.is-reject:hover { background:#B91C1C; color:#FFFFFF; border-color:#B91C1C; }
  .pr-btn.is-edit { background:#EFF6FF; color:#1D4ED8; border-color:#BFDBFE; }
  .pr-btn.is-edit:hover { background:#1D4ED8; color:#FFFFFF; border-color:#1D4ED8; }
  .pr-btn.is-warn { background:#FFFBEB; color:#B45309; border-color:#FCD34D; }
  .pr-btn.is-warn:hover { background:#B45309; color:#FFFFFF; border-color:#B45309; }
  .pr-btn.is-primary { background:#1D4ED8; color:#FFFFFF; }
  .pr-btn.is-primary:hover { background:#1E40AF; }
  .pr-btn.is-success { background:#047857; color:#FFFFFF; }
  .pr-btn.is-success:hover { background:#065F46; }

  /* Inline approval card: let the two panes stack instead of forcing width */
  .pr-card-grid { display:grid; grid-template-columns:repeat(auto-fit, minmax(280px, 1fr)); gap:18px; align-items:start; }

  @media (max-width:760px) {
    table.data.pr-table, table.data.pr-table tbody, table.data.pr-table tr, table.data.pr-table td { display:block; width:auto; }
    table.data.pr-table colgroup, table.data.pr-table thead { display:none; }
    table.data.pr-table tbody tr.pr-row { border-bottom:1px solid #E2E8F0; box-shadow:inset 3px 0 0 var(--pr-accent, #CBD5E1); padding:4px 0; }
    table.data.pr-table tbody tr.pr-row td { border-bottom:0; padding:5px 14px !important; box-shadow:none !important; }
    table.data.pr-table .pr-stack { flex-direction:row; flex-wrap:wrap; }
    table.data.pr-table .pr-actions { justify-content:flex-start; float:none; }
    table.data.pr-table tr.app-card-row[style*="table-row"] { display:block !important; }
  }
</style>

<!-- =========================================================================
     TAB CONTENT 1: EDIT REQUESTS (For Dean / Admin / HoD Requests Tab)
     ========================================================================= -->
<?php if ($currentTab === 'requests'): ?>
  <?php
    $reqStatusFilter = trim((string) input('req_status'));
    if ($user['role'] === 'HoD') {
        $reqList = $editRequests;
        $tabTitle = 'My Edit Requests to Dean';
        $tabSub   = 'Track status of modification requests submitted for department records';
    } elseif ($user['role'] === 'Coordinator') {
        $reqList = $editRequests;
        $tabTitle = 'Dean-Approved Edit Requests';
        $tabSub   = 'Modification requests approved by Dean. You are authorized to correct and resubmit these records.';
    } else {         $tabTitle = ($user['role'] === 'Dean') ? 'Edit Requests & Decisions' : 'Edit Requests Oversight';
        $tabSub   = 'Review requests submitted by HoDs to unlock approved records for Coordinator correction.';
        if ($reqStatusFilter === 'Pending') {
            $reqList = $pendingRequests;
        } elseif ($reqStatusFilter === 'Approved') {
            $reqList = array_values(array_filter($editRequests, fn($er) => $er['status'] === 'Approved'));
        } elseif ($reqStatusFilter === 'Rejected') {
            $reqList = array_values(array_filter($editRequests, fn($er) => $er['status'] === 'Rejected'));
        } elseif ($reqStatusFilter === 'Completed') {
            $reqList = array_values(array_filter($editRequests, fn($er) => $er['status'] === 'Completed'));
        } else {
            $reqList = $editRequests;
        }
    }
  ?>
  <div class="card" style="margin-bottom:24px">
    <div class="card-head" style="padding:16px 20px; border-bottom:1px solid #E2E8F0; display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:12px">
      <div>
        <div class="card-title" style="font-size:16px; font-weight:700; color:#0F172A">
          <?= e($tabTitle) ?>
        </div>
        <div class="card-sub" style="font-size:12px; color:#64748B; margin-top:2px">
          <?= e($tabSub) ?>
        </div>
      </div>
      <?php if (in_array($user['role'], ['Dean', 'Admin'], true)): ?>
        <div style="display:flex; gap:6px; flex-wrap:wrap">
          <a href="?tab=requests&req_status=all" class="btn btn-sm <?= ($reqStatusFilter === 'all' || $reqStatusFilter === '') ? 'btn-primary' : 'btn-ghost' ?>" style="font-size:11.5px; height:28px; border-radius:6px; padding:0 10px">
            All (<?= count($editRequests) ?>)
          </a>
          <a href="?tab=requests&req_status=Pending" class="btn btn-sm <?= $reqStatusFilter === 'Pending' ? 'btn-primary' : 'btn-ghost' ?>" style="font-size:11.5px; height:28px; border-radius:6px; padding:0 10px; <?= count($pendingRequests) > 0 ? 'border:1px solid #F59E0B; color:#B45309; font-weight:700;' : '' ?>">
            Pending Decision (<?= count($pendingRequests) ?>)
          </a>
          <a href="?tab=requests&req_status=Approved" class="btn btn-sm <?= $reqStatusFilter === 'Approved' ? 'btn-primary' : 'btn-ghost' ?>" style="font-size:11.5px; height:28px; border-radius:6px; padding:0 10px">
            Approved by Dean (<?= count(array_filter($editRequests, fn($e) => $e['status'] === 'Approved')) ?>)
          </a>
          <a href="?tab=requests&req_status=Rejected" class="btn btn-sm <?= $reqStatusFilter === 'Rejected' ? 'btn-primary' : 'btn-ghost' ?>" style="font-size:11.5px; height:28px; border-radius:6px; padding:0 10px">
            Rejected (<?= count(array_filter($editRequests, fn($e) => $e['status'] === 'Rejected')) ?>)
          </a>
        </div>
      <?php endif; ?>
    </div>
    <div class="card-body" style="padding:0">
      <?php if (empty($reqList)): ?>
        <div class="empty" style="padding:60px 24px; text-align:center">
          <div class="ic" style="background:#ECFDF5; color:#047857; width:50px; height:50px; margin:0 auto 12px; display:flex; align-items:center; justify-content:center; border-radius:50%">
            <?= icon('check', 24) ?>
          </div>
          <p style="font-size:15px; font-weight:600; color:#0F172A; margin:0 0 4px">No edit requests found</p>
          <div class="card-sub"><?= $user['role'] === 'HoD' ? 'You have not submitted any edit requests for this academic year.' : 'No edit requests match the selected view.' ?></div>
        </div>
      <?php else: ?>
        <style>
          /* Edit requests — compact 4-column layout, fits the card with no sideways scroll */
          .er-wrap { overflow-x:visible; }
          table.data.er-table { width:100%; table-layout:fixed; border-collapse:collapse; }
          table.data.er-table thead th {
            background:#F8FAFC; padding:10px 14px; font-size:10.5px; font-weight:700; color:#64748B;
            text-transform:uppercase; letter-spacing:.06em; border-bottom:1px solid #E2E8F0; white-space:nowrap; text-align:left;
          }
          table.data.er-table tbody td {
            padding:12px 14px; vertical-align:top; font-size:12.5px; color:#1E293B;
            border-bottom:1px solid #F1F5F9; overflow-wrap:anywhere; min-width:0;
          }
          table.data.er-table tbody tr:hover { background:#FAFBFD; }
          table.data.er-table tbody td:first-child { box-shadow:inset 3px 0 0 var(--er-accent, transparent); }
          table.data.er-table .er-right { text-align:right; }
          tr.er-st-pending   { --er-accent:#F59E0B; }
          tr.er-st-approved  { --er-accent:#10B981; }
          tr.er-st-rejected  { --er-accent:#EF4444; }
          tr.er-st-completed { --er-accent:#6366F1; }

          .er-id { display:inline-block; font-family:ui-monospace, SFMono-Regular, Consolas, monospace; font-weight:700; font-size:11px;
                   color:#1E40AF; background:#DBEAFE; padding:2px 7px; border-radius:5px; }
          .er-who { font-weight:600; color:#0F172A; margin-top:6px; line-height:1.3; }
          .er-sub { font-size:11px; color:#64748B; line-height:1.4; }
          .er-sub b { color:#1E3A8A; font-weight:600; }

          .er-title { display:block; font-weight:600; color:#0F172A; text-decoration:none; line-height:1.35;
                      overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
          .er-title:hover { color:#FF4F01; }
          .er-meta { display:flex; flex-wrap:wrap; align-items:center; gap:4px 6px; margin-top:3px; font-size:11px; color:#64748B; }
          .er-meta strong { color:#334155; }
          .er-type { font-size:10px; font-weight:600; color:#1D4ED8; background:#EFF6FF; border:1px solid #DBEAFE; padding:1px 6px; border-radius:999px; white-space:nowrap; }
          .er-proof { display:flex; flex-wrap:wrap; gap:4px; margin-top:8px; }
          .er-pbtn { display:inline-flex; align-items:center; gap:4px; height:24px; padding:0 8px; border-radius:6px; font-size:11px; font-weight:600;
                     border:1px solid #E2E8F0; background:#fff; color:#475569; text-decoration:none; cursor:pointer; white-space:nowrap;
                     transition:background .12s ease, color .12s ease, border-color .12s ease; }
          .er-pbtn:hover { border-color:#CBD5E1; background:#F8FAFC; color:#0F172A; }
          .er-pbtn.is-view { background:#EFF6FF; color:#1D4ED8; border-color:#BFDBFE; }
          .er-pbtn.is-view:hover { background:#1D4ED8; color:#fff; border-color:#1D4ED8; }
          .er-noproof { display:inline-block; margin-top:8px; font-size:10.5px; color:#94A3B8; }

          .er-reason { background:#F8FAFC; border:1px solid #E2E8F0; border-radius:8px; padding:7px 10px; font-size:12px; line-height:1.45; }
          .er-reason-label { font-size:10px; font-weight:700; text-transform:uppercase; letter-spacing:.05em; color:#B91C1C; margin-bottom:1px; }
          .er-field { margin-top:5px; padding-top:5px; border-top:1px dashed #CBD5E1; font-size:11px; }
          .er-note { margin-top:6px; font-size:11px; line-height:1.45; color:#1E40AF; background:#EFF6FF; border:1px solid #BFDBFE; border-radius:8px; padding:6px 10px; }

          .er-status { display:inline-flex; align-items:center; gap:4px; font-size:11px; font-weight:700; padding:3px 9px; border-radius:999px; border:1px solid; white-space:nowrap; }
          .er-status.is-pending   { background:#FFFBEB; color:#B45309; border-color:#FDE68A; }
          .er-status.is-approved  { background:#ECFDF5; color:#047857; border-color:#A7F3D0; }
          .er-status.is-rejected  { background:#FEF2F2; color:#B91C1C; border-color:#FECACA; }
          .er-status.is-completed { background:#EEF2FF; color:#4338CA; border-color:#C7D2FE; }
          .er-status.is-other     { background:#F1F5F9; color:#475569; border-color:#E2E8F0; }
          .er-hint { display:block; margin-top:4px; font-size:10.5px; color:#64748B; }
          .er-hint.is-accent { color:#4338CA; font-weight:600; }
          .er-actions { display:flex; flex-wrap:wrap; justify-content:flex-end; gap:5px; margin-top:8px; }
          .er-abtn { display:inline-flex; align-items:center; gap:4px; height:26px; padding:0 10px; border-radius:6px; font-size:11px; font-weight:700;
                     border:1px solid; cursor:pointer; text-decoration:none; white-space:nowrap; transition:background .12s ease, color .12s ease, transform .12s ease; }
          .er-abtn:hover { transform:translateY(-1px); }
          .er-abtn.is-approve { background:#ECFDF5; color:#047857; border-color:#A7F3D0; }
          .er-abtn.is-approve:hover { background:#047857; color:#fff; border-color:#047857; }
          .er-abtn.is-reject { background:#FEF2F2; color:#B91C1C; border-color:#FECACA; }
          .er-abtn.is-reject:hover { background:#B91C1C; color:#fff; border-color:#B91C1C; }
          .er-abtn.is-edit { background:#1D4ED8; color:#fff; border-color:#1D4ED8; }
          .er-abtn.is-edit:hover { background:#1E40AF; border-color:#1E40AF; }

          /* Phones: each request becomes a stacked card */
          @media (max-width: 760px) {
            table.data.er-table, table.data.er-table tbody, table.data.er-table tr, table.data.er-table td { display:block; width:auto; }
            table.data.er-table colgroup, table.data.er-table thead { display:none; }
            table.data.er-table tbody tr { border-bottom:1px solid #E2E8F0; box-shadow:inset 3px 0 0 var(--er-accent, transparent); padding:4px 0; }
            table.data.er-table tbody td { border-bottom:0; padding:6px 14px; box-shadow:none !important; }
            table.data.er-table .er-right { text-align:left; }
            .er-actions { justify-content:flex-start; }
          }
        </style>
        <div class="table-wrap er-wrap">
          <table class="data er-table">
            <colgroup>
              <col style="width:20%">
              <col style="width:32%">
              <col style="width:28%">
              <col style="width:20%">
            </colgroup>
            <thead>
              <tr>
                <th>Request</th>
                <th>Record &amp; Proof</th>
                <th>Requested Correction</th>
                <th class="er-right">Status &amp; Action</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($reqList as $er): ?>
                <?php
                  $erCode   = 'ER-' . str_pad((string)$er['id'], 4, '0', STR_PAD_LEFT);
                  $erStatus = (string)$er['status'];
                  $erStKey  = in_array($erStatus, ['Pending', 'Approved', 'Rejected', 'Completed'], true) ? strtolower($erStatus) : 'other';
                  $erLabel  = $types[$er['record_type']]['label'] ?? $er['record_type'];

                  $erProof    = trim((string)($er['proof_file'] ?? ''));
                  $erProofUrl = '';
                  if ($erProof === '' && !empty($er['record_type']) && !empty($er['record_id'])) {
                      $foundOrig = record_find($er['record_type'], (int)$er['record_id']);
                      $erProof = trim((string)($foundOrig['proof_file'] ?? ''));
                  }
                  if ($erProof !== '' && stripos($erProof, 'upload.php') !== false) {
                      $erProof = '';
                  }
                  $erProofOk = $erProof !== '' && proof_file_exists($erProof);
                  if ($erProofOk) {
                      $erProofUrl = record_proof_url($er['record_type'], (int)$er['record_id'], $erProof, false, false);
                  }
                ?>
                <tr class="er-st-<?= $erStKey ?>">
                  <td>
                    <span class="er-id"><?= $erCode ?></span>
                    <div class="er-who"><?= e($er['requested_by_name'] ?? 'HoD') ?></div>
                    <div class="er-sub"><?= e($er['requested_by_role']) ?> · <b><?= e($er['department']) ?></b></div>
                    <div class="er-sub"><?= e(time_ago($er['created_at'])) ?></div>
                  </td>
                  <td>
                    <a class="er-title" href="<?= e(url('entry-details.php?type=' . urlencode($er['record_type']) . '&id=' . (int)$er['record_id'])) ?>" title="<?= e($er['record_title'] ?: '(untitled record)') ?> — open Dual View">
                      <?= e($er['record_title'] ?: '(untitled record)') ?>
                    </a>
                    <div class="er-meta">
                      <span>Faculty: <strong><?= e($er['faculty_name'] ?: 'Unknown') ?></strong></span>
                      <span class="er-type"><?= e($erLabel) ?></span>
                    </div>
                    <?php if ($erProof === ''): ?>
                      <span class="er-noproof">No proof attached</span>
                    <?php elseif (!$erProofOk): ?>
                      <span class="er-noproof">Proof unavailable</span>
                    <?php else: ?>
                      <div class="er-proof">
                        <button type="button" class="er-pbtn is-view"
                          data-url="<?= e($erProofUrl) ?>"
                          data-title="<?= e($er['record_title'] ?? '') ?>"
                          data-who="<?= e($er['faculty_name'] ?? '') ?>"
                          data-dept="<?= e($er['department'] ?? '') ?>"
                          data-label="<?= e($erLabel) ?>"
                          onclick="openProofViewer(this.dataset.url, this.dataset.title, this.dataset.who, this.dataset.dept, this.dataset.label)">
                          <?= icon('paperclip', 12) ?> View
                        </button>
                        <a class="er-pbtn" href="<?= e($erProofUrl . (strpos($erProofUrl, '?') !== false ? '&download=1' : '?download=1')) ?>" title="Download proof file">
                          <?= icon('download', 11) ?> Download
                        </a>
                        <a class="er-pbtn" href="<?= e($erProofUrl) ?>" target="_blank" rel="noopener" title="Open proof in a new tab" aria-label="Open proof in a new tab">
                          <?= icon('link', 11) ?>
                        </a>
                      </div>
                    <?php endif; ?>
                  </td>
                  <td>
                    <div class="er-reason">
                      <div class="er-reason-label">Reason</div>
                      <div><?= nl2br(e($er['reason'])) ?></div>
                      <?php if (!empty($er['specific_field'])): ?>
                        <div class="er-field">
                          <strong>Field:</strong> <?= e($er['specific_field']) ?><br>
                          <?php if (!empty($er['current_value'])): ?>Current: <span style="color:#64748B"><?= e($er['current_value']) ?></span> &rarr; <?php endif; ?>
                          Correction: <span style="color:#047857; font-weight:600"><?= e($er['requested_value'] ?? '') ?></span>
                        </div>
                      <?php endif; ?>
                    </div>
                    <?php $deanNote = $er['decision_comment'] ?? $er['admin_comments'] ?? ''; ?>
                    <?php if (!empty($deanNote)): ?>
                      <div class="er-note"><strong>Dean Note:</strong> <?= e($deanNote) ?></div>
                    <?php endif; ?>
                  </td>
                  <td class="er-right">
                    <?php if ($erStatus === 'Pending'): ?>
                      <span class="er-status is-pending"><?= icon('clock', 12) ?> Pending</span>
                      <?php if (in_array($user['role'], ['Dean', 'Admin'], true)): ?>
                        <div class="er-actions">
                          <button type="button" class="er-abtn is-approve"
                            onclick="openDecisionModal('approve', <?= (int)$er['id'] ?>, <?= e(json_encode($erCode)) ?>, <?= e(json_encode($er['faculty_name'])) ?>, <?= e(json_encode($er['record_title'])) ?>, <?= e(json_encode($erProofUrl)) ?>)">
                            <?= icon('check', 12) ?> Approve
                          </button>
                          <button type="button" class="er-abtn is-reject"
                            onclick="openDecisionModal('reject', <?= (int)$er['id'] ?>, <?= e(json_encode($erCode)) ?>, <?= e(json_encode($er['faculty_name'])) ?>, <?= e(json_encode($er['record_title'])) ?>, <?= e(json_encode($erProofUrl)) ?>)">
                            <?= icon('x', 12) ?> Reject
                          </button>
                        </div>
                      <?php else: ?>
                        <span class="er-hint">Awaiting Dean decision</span>
                      <?php endif; ?>
                    <?php elseif ($erStatus === 'Approved'): ?>
                      <span class="er-status is-approved"><?= icon('check', 12) ?> Approved by Dean</span>
                      <span class="er-hint is-accent">Unlocked for Coordinator</span>
                      <?php if ($user['role'] === 'Coordinator'): ?>
                        <div class="er-actions">
                          <a class="er-abtn is-edit" href="<?= e(url('upload.php?type=' . urlencode($er['record_type']) . '&edit_id=' . (int)$er['record_id'])) ?>">
                            <?= icon('pencil', 12) ?> Edit &amp; Resubmit
                          </a>
                        </div>
                      <?php endif; ?>
                    <?php elseif ($erStatus === 'Rejected'): ?>
                      <?php $rejTime = $er['decided_at'] ?? $er['processed_at'] ?? $er['updated_at'] ?? null; ?>
                      <span class="er-status is-rejected"><?= icon('x', 12) ?> Rejected</span>
                      <?php if ($rejTime): ?><span class="er-hint"><?= e(time_ago($rejTime)) ?></span><?php endif; ?>
                    <?php elseif ($erStatus === 'Completed'): ?>
                      <?php $compTime = $er['completed_at'] ?? $er['decided_at'] ?? $er['processed_at'] ?? $er['updated_at'] ?? null; ?>
                      <span class="er-status is-completed"><?= icon('check', 12) ?> Corrected</span>
                      <span class="er-hint">Resubmitted<?= $compTime ? ' · ' . e(time_ago($compTime)) : '' ?></span>
                    <?php else: ?>
                      <?php $dTime = $er['decided_at'] ?? $er['processed_at'] ?? null; ?>
                      <span class="er-status is-other"><?= e($erStatus) ?></span>
                      <?php if (!empty($dTime)): ?><span class="er-hint"><?= e(date('d M Y', strtotime($dTime))) ?></span><?php endif; ?>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>
  </div>
<?php endif; ?>

<!-- =========================================================================
     TAB CONTENT 2: AUTHORIZED CORRECTIONS (For Coordinator Tab)
     ========================================================================= -->
<?php if ($currentTab === 'corrections'): ?>
  <div class="card" style="margin-bottom:24px">
    <div class="card-head" style="padding:16px 20px; border-bottom:1px solid #E2E8F0; display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px">
      <div>
        <div class="card-title" style="font-size:16px; font-weight:700; color:#0F172A; display:flex; align-items:center; gap:8px">
          <span style="display:inline-flex; align-items:center; justify-content:center; width:26px; height:26px; border-radius:7px; background:#ECFDF5; color:#047857"><?= icon('check', 15) ?></span> Records Approved by Dean for Correction
        </div>
        <div class="card-sub" style="font-size:12.5px; color:#64748B; margin-top:2px">
          Dean has approved the modification requests below. These records are unlocked for you to correct and resubmit.
        </div>
      </div>
      <span class="badge" style="background:#ECFDF5; color:#047857; border:1px solid #A7F3D0; font-weight:700; font-size:12px; padding:6px 12px; border-radius:6px">
        <?= count($authorizedCorrections) ?> Record<?= count($authorizedCorrections) !== 1 ? 's' : '' ?> Unlocked
      </span>
    </div>
    <div class="card-body" style="padding:0">
      <?php if (empty($authorizedCorrections)): ?>
        <div class="empty" style="padding:60px 24px; text-align:center">
          <div class="ic" style="background:#ECFDF5; color:#047857; width:50px; height:50px; margin:0 auto 12px; display:flex; align-items:center; justify-content:center; border-radius:50%">
            <?= icon('check', 24) ?>
          </div>
          <p style="font-size:15px; font-weight:600; color:#0F172A; margin:0 0 4px">No records awaiting correction</p>
          <div class="card-sub">There are currently no unlocked records requiring modification.</div>
        </div>
      <?php else: ?>
        <div class="table-wrap pr-wrap">
          <table class="data pr-table">
            <colgroup>
              <col style="width:30%"><col style="width:18%"><col style="width:31%"><col style="width:21%">
            </colgroup>
            <thead>
              <tr>
                <th>Record</th>
                <th>Type &amp; Status</th>
                <th>Dean Correction Note</th>
                <th class="pr-right">Proof &amp; Action</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($authorizedCorrections as $ac): ?>
                <?php
                  $er = $ac['_edit_request'] ?? null;
                  [$acProof, $acProofUrl] = approvals_resolve_proof($ac);
                ?>
                <tr class="pr-row pr-st-unlocked">
                  <td>
                    <span class="pr-title" title="<?= e($ac['_title']) ?>"><?= e($ac['_title']) ?></span>
                    <?php if (is_event_type($ac['_type_key'] ?? '')): ?><div style="margin-top:2px"><?= event_mode_badge($ac['mode'] ?? null, 'Mode: ') ?></div><?php endif; ?>
                    <div class="pr-sub" title="<?= e(($ac['faculty_name'] ?? 'Faculty') . ' · ' . ($ac['department'] ?? '')) ?>">
                      <?= e($ac['faculty_name'] ?? 'Faculty') ?><?php if (!empty($ac['department'])): ?> · <?= e($ac['department']) ?><?php endif; ?>
                    </div>
                    <?php if ($er): ?>
                      <span class="pr-er">ER-<?= str_pad((string)$er['id'], 4, '0', STR_PAD_LEFT) ?></span>
                    <?php endif; ?>
                  </td>
                  <td>
                    <div class="pr-stack">
                      <span class="pr-type" title="<?= e($ac['_type_label']) ?>"><?= e($ac['_type_label']) ?></span>
                      <span class="pr-tag is-green"><?= icon('check', 11) ?> Approved by Dean</span>
                      <span class="pr-hint">Unlocked for Edit</span>
                    </div>
                  </td>
                  <td>
                    <div class="pr-dnote">
                      <?= e($ac['review_remark'] ?: ($er['decision_comment'] ?? 'Dean authorized modification.')) ?>
                      <?php if ($er && !empty($er['specific_field'])): ?>
                        <div class="pr-dnote-field">
                          <code><?= e($er['specific_field']) ?></code>
                          <?php if (!empty($er['requested_value'])): ?>
                            &rarr; <span><?= e($er['requested_value']) ?></span>
                          <?php endif; ?>
                        </div>
                      <?php endif; ?>
                    </div>
                  </td>
                  <td>
                    <div class="pr-actions">
                      <?php if (!empty($acProofUrl)): ?>
                        <button type="button" class="pr-pbtn is-view" title="View proof"
                          onclick="openProofViewer(<?= e(json_encode($acProofUrl)) ?>, <?= e(json_encode($ac['_title'])) ?>, <?= e(json_encode($ac['faculty_name'] ?? '')) ?>, <?= e(json_encode($ac['department'] ?? '')) ?>, <?= e(json_encode($ac['_type_label'])) ?>)">
                          <?= icon('paperclip', 12) ?> View
                        </button>
                        <a href="<?= e($acProofUrl . (strpos($acProofUrl, '?') !== false ? '&download=1' : '?download=1')) ?>" class="pr-pbtn is-icon" title="Download proof file">
                          <?= icon('download', 12) ?>
                        </a>
                      <?php else: ?>
                        <span class="pr-noproof">No proof</span>
                      <?php endif; ?>
                      <a class="pr-btn is-primary" title="Edit &amp; Resubmit"
                        href="<?= e(url('upload.php?type=' . urlencode($ac['_type_key']) . '&edit_id=' . (int)$ac['id'])) ?>">
                        <?= icon('pencil', 12) ?> Edit &amp; Resubmit
                      </a>
                    </div>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>
  </div>
<?php endif; ?>

<!-- =========================================================================
     TAB CONTENT 3: DECISION HISTORY (For Dean / Admin Tab)
     ========================================================================= -->
<?php if ($currentTab === 'history'): ?>
  <div class="card" style="margin-bottom:24px">
    <div class="card-head" style="padding:16px 20px; border-bottom:1px solid #E2E8F0">
      <div class="card-title" style="font-size:16px; font-weight:700; color:#0F172A">Edit Request Decision History</div>
      <div class="card-sub" style="font-size:12px; color:#64748B">Audit log of previously approved, rejected, and completed edit requests.</div>
    </div>
    <div class="card-body" style="padding:0">
      <?php if (empty($historyRequests)): ?>
        <div class="empty" style="padding:60px 24px; text-align:center">
          <p style="font-size:15px; font-weight:600; color:#0F172A; margin:0 0 4px">No historical decisions yet</p>
          <div class="card-sub">Decided edit requests will appear here.</div>
        </div>
      <?php else: ?>
        <div class="table-wrap">
          <table class="data" style="width:100%">
            <thead>
              <tr style="background:#F8FAFC; border-bottom:1px solid #E2E8F0">
                <th style="padding:12px 16px; font-size:12px; font-weight:700; color:#475569">Request</th>
                <th style="padding:12px 16px; font-size:12px; font-weight:700; color:#475569">Department</th>
                <th style="padding:12px 16px; font-size:12px; font-weight:700; color:#475569">Faculty &amp; Title</th>
                <th style="padding:12px 16px; font-size:12px; font-weight:700; color:#475569">Decision</th>
                <th style="padding:12px 16px; font-size:12px; font-weight:700; color:#475569">Dean Comment</th>
                <th style="padding:12px 16px; font-size:12px; font-weight:700; color:#475569">Decided At</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($historyRequests as $hr): ?>
                <tr style="border-bottom:1px solid #F1F5F9">
                  <td style="padding:12px 16px; font-family:monospace; font-weight:700; color:#1E40AF">
                    ER-<?= str_pad((string)$hr['id'], 4, '0', STR_PAD_LEFT) ?>
                  </td>
                  <td style="padding:12px 16px; font-weight:600; color:#0F172A"><?= e($hr['department']) ?></td>
                  <td style="padding:12px 16px">
                    <div style="font-weight:600; color:#0F172A"><?= e($hr['faculty_name']) ?></div>
                    <div style="font-size:12px; color:#64748B"><?= e($hr['record_title']) ?></div>
                  </td>
                  <td style="padding:12px 16px">
                    <span class="badge badge-<?= status_class($hr['status']) ?>"><?= e($hr['status']) ?></span>
                  </td>
                  <td style="padding:12px 16px; font-size:12.5px; color:#334155">
                    <?php $hrComment = $hr['decision_comment'] ?? $hr['admin_comments'] ?? null; ?>
                    <?= e(!empty($hrComment) ? $hrComment : '—') ?>
                  </td>
                  <td style="padding:12px 16px; font-size:12px; color:#64748B">
                    <?php $hrDecidedAt = $hr['decided_at'] ?? $hr['processed_at'] ?? $hr['updated_at'] ?? null; ?>
                    <?= e(!empty($hrDecidedAt) ? date('d M Y, h:i A', strtotime($hrDecidedAt)) : '—') ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>
  </div>
<?php endif; ?>

<!-- =========================================================================
     TAB CONTENT 4: DEPARTMENT RECORDS / PENDING APPROVALS
     ========================================================================= -->
<?php if ($currentTab === 'records' || $currentTab === 'pending'): ?>
  <?php if ($user['role'] === 'Coordinator' && count($authorizedCorrections) > 0): ?>
    <div style="background:#ECFDF5; border:1px solid #A7F3D0; border-left:4px solid #059669; border-radius:10px; padding:14px 18px; margin-bottom:20px; display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:12px">
      <div style="display:flex; align-items:center; gap:12px">
        <span style="color:#047857; display:flex; align-items:center"><?= icon('check', 22) ?></span>
        <div>
          <div style="font-weight:700; color:#065F46; font-size:14px">
            Dean has approved <?= count($authorizedCorrections) ?> edit request(s) for your department
          </div>
          <div style="font-size:12px; color:#047857; margin-top:2px">
            These records are unlocked for you to correct and resubmit for HoD review.
          </div>
        </div>
      </div>
      <a href="?tab=corrections" class="btn btn-sm" style="background:#059669; color:#fff; font-weight:600; text-decoration:none; padding:6px 14px; border-radius:6px; font-size:12px">
        View Approved Corrections (<?= count($authorizedCorrections) ?>) &rarr;
      </a>
    </div>
  <?php endif; ?>

  <!-- Filters Bar -->
  <form method="get" class="fbar" style="margin-bottom:20px">
    <input type="hidden" name="tab" value="<?= e($currentTab) ?>">
    <span class="fbar-title"><?= icon('filter', 14) ?> Filters</span>

    <?php if (in_array($user['role'], ['Admin', 'Dean'], true)): ?>
      <label class="fb-field"><span class="fb-k">Department</span>
        <select name="department" onchange="this.form.submit()">
          <option value="">All</option>
          <?php foreach ($departments as $d): ?>
            <option value="<?= e($d['name']) ?>" <?= $filterDept === $d['name'] ? 'selected' : '' ?>><?= e($d['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
    <?php endif; ?>

    <label class="fb-field"><span class="fb-k">Record type</span>
      <select name="type" onchange="this.form.submit()">
        <option value="">All</option>
        <?php foreach ($types as $k => $t): ?>
          <option value="<?= e($k) ?>" <?= $filterType === $k ? 'selected' : '' ?>><?= e($t['label']) ?></option>
        <?php endforeach; ?>
      </select>
    </label>

    <?php if ($filterModeOn): ?>
      <label class="fb-field" title="Online / Offline / Hybrid — shows events of that mode only"><span class="fb-k">Event Mode</span>
        <select name="event_mode" onchange="this.form.submit()">
          <option value="">All Modes</option>
          <?php foreach (event_modes() as $m): ?>
            <option value="<?= e($m) ?>" <?= $filterMode === $m ? 'selected' : '' ?>><?= e($m) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
    <?php endif; ?>

    <label class="fb-field fb-grow fb-search"><span class="fb-k">Search</span>
      <input type="text" name="q" value="<?= e($search) ?>" placeholder="Search title, faculty or department...">
    </label>

    <button type="submit" class="btn btn-primary btn-sm"><?= icon('search', 13) ?></button>
    <?php if ($activeCount > 0): ?>
      <a href="?tab=<?= e($currentTab) ?>" class="btn btn-ghost btn-sm">Clear</a>
    <?php endif; ?>
  </form>

  <?php if (empty($records)): ?>
    <div class="card"><div class="empty">
      <div class="ic"><?= icon('check', 28) ?></div>
      <p style="font-size:16px; font-weight:600; color:#0F172A; margin:0 0 4px">No records found</p>
      <div class="card-sub">
        <?= $search !== '' || $filterType !== '' || $filterDept || $filterMode !== null
          ? 'Try adjusting your search or filters.'
          : ($user['role'] === 'HoD'
            ? 'No records currently in review for ' . e($scopeDept ?? 'your department') . '.'
            : 'No department records currently pending verification in academic year ' . e($activeYear) . '.') ?>
      </div>
    </div></div>
  <?php else: ?>
    <?php
      $byDept = [];
      foreach ($records as $r) {
          $d = $r['department'] ?? 'Other';
          $byDept[$d][] = $r;
      }
      ksort($byDept);
    ?>

    <?php
      $openByDefault = ($activeCount > 0 && count($byDept) === 1);
    ?>

    <!-- Department Toolbar: count + expand/collapse all -->
    <div class="ug-toolbar" style="display:flex; justify-content:space-between; align-items:center; margin-bottom:14px; flex-wrap:wrap; gap:10px">
      <span class="ug-caption" style="display:inline-flex; align-items:center; gap:8px; font-size:13px; font-weight:600; color:#475569">
        <?= icon('building', 15) ?> Grouped by department &middot; <?= count($byDept) ?> <?= count($byDept) === 1 ? 'department' : 'departments' ?> (<?= count($records) ?> <?= count($records) === 1 ? 'record' : 'records' ?> total)
      </span>
      <div style="display:flex; align-items:center; gap:8px">
        <button type="button" class="btn btn-ghost btn-sm" id="deptToggle" style="font-size:12px; height:30px; display:inline-flex; align-items:center; gap:6px; border:1px solid #E2E8F0; border-radius:6px; background:#fff">
          <span id="deptToggleIcon" style="display:inline-flex; transition:transform 0.2s ease"><?= icon('chevron-down', 13) ?></span>
          <span id="deptToggleText"><?= $openByDefault ? 'Collapse all' : 'Expand all' ?></span>
        </button>
      </div>
    </div>

    <?php foreach ($byDept as $deptName => $deptRecs): ?>
      <?php $deptKey = preg_replace('/[^a-z0-9]+/i', '-', strtolower($deptName)); ?>
      <details class="dept-group" id="dept-<?= e($deptKey) ?>" data-dept-key="<?= e($deptKey) ?>" <?= $openByDefault ? 'open' : '' ?>>
        <summary>
          <div class="dept-summary-left">
            <span class="dept-arrow-badge" title="Click arrow to toggle department records">
              <?= icon('chevron-right', 14) ?>
            </span>
            <span class="dept-icon-pill" title="Department">
              <?= icon('building', 13) ?>
            </span>
            <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap; min-width:0">
              <strong class="dept-title-name"><?= e($deptName) ?></strong>
              <span class="badge badge-info dept-count-pill">
                <?= count($deptRecs) ?> under review
              </span>
            </div>
          </div>

          <div class="dept-summary-right">
            <?php if (in_array($user['role'], ['Coordinator', 'Admin'], true) && !$isYearLocked): ?>
              <div style="display:inline-flex; gap:6px" onclick="event.stopPropagation()">
                <button type="button" class="btn btn-sm btn-approve-dept"
                  onclick="approveAll(event, '<?= e($deptName) ?>', <?= count($deptRecs) ?>)">
                  <?= icon('check', 12) ?> Approve Department Submissions
                </button>
              </div>
            <?php endif; ?>

            <span class="dept-toggle-pill">
              <span class="dept-label-show">Show Records</span>
              <span class="dept-label-hide">Hide Records</span>
              <span class="dept-toggle-icon"><?= icon('chevron-down', 13) ?></span>
            </span>
          </div>
        </summary>
        <div class="table-wrap pr-wrap"><table class="data pr-table">
          <colgroup>
            <col style="width:31%"><col style="width:16%"><col style="width:11%"><col style="width:42%">
          </colgroup>
          <thead><tr>
            <th>Record</th>
            <th>Type &amp; Status</th>
            <th>Proof</th>
            <th class="pr-right">Actions</th>
          </tr></thead>
          <tbody>
          <?php foreach ($deptRecs as $r): ?>
            <?php
              $who = $r['faculty_name'] ?? $r['candidate_name'] ?? $r['student_name'] ?? '';
              $pProof = trim((string)($r['proof_file'] ?? ''));
              if ($pProof !== '' && stripos($pProof, 'upload.php') !== false) {
                  $pProof = '';
              }
              $pOk  = $pProof !== '' && proof_file_exists($pProof);
              $pUrl = $pOk ? record_proof_url($r['_type_key'], (int)$r['id'], $pProof, false, false) : '';
              $prStKey = [
                  'Submitted' => 'submitted', 'Unlocked for Edit' => 'unlocked', 'Edit Requested' => 'requested',
                  'Resubmitted' => 'resubmitted', 'Approved' => 'approved', 'Rejected' => 'rejected',
              ][$r['status']] ?? 'other';
              $prTag = [
                  'submitted' => 'is-blue', 'unlocked' => 'is-green', 'requested' => 'is-amber',
                  'resubmitted' => 'is-indigo', 'approved' => 'is-green', 'rejected' => 'is-red',
              ][$prStKey] ?? 'is-grey';
              $prDetails = url('entry-details.php?type=' . urlencode($r['_type_key']) . '&id=' . (int)$r['id']);
            ?>
            <tr class="pr-row pr-st-<?= e($prStKey) ?>">
              <td>
                <a href="<?= e($prDetails) ?>" class="pr-title" title="<?= e($r['_title']) ?> — open Dual View"><?= e($r['_title']) ?></a>
                <?php if (is_event_type($r['_type_key'] ?? '')): ?><div style="margin-top:2px"><?= event_mode_badge($r['mode'] ?? null, 'Mode: ') ?></div><?php endif; ?>
                <?php if ($who !== ''): ?><div class="pr-sub"><?= e($who) ?> &middot; <?= e($r['department'] ?? 'N/A') ?></div><?php endif; ?>
                <div class="pr-meta" title="<?= e(date('d M Y, h:i A', strtotime($r['created_at']))) ?>">
                  <?= icon('clock', 11) ?> <?= e(time_ago($r['created_at'])) ?>
                </div>
                <?php if (!empty($r['review_remark'])): ?>
                  <div class="pr-note">
                    <span class="pr-note-tag"><?= $r['status'] === 'Unlocked for Edit' ? 'Dean Note:' : 'Note:' ?></span>
                    <span class="pr-note-text"><?= e($r['review_remark']) ?></span>
                  </div>
                <?php endif; ?>
              </td>
              <td>
                <div class="pr-stack">
                  <span class="pr-type" title="<?= e($r['_type_label']) ?>"><?= e($r['_type_label']) ?></span>
                  <?php if ($r['status'] === 'Unlocked for Edit'): ?>
                    <span class="pr-tag is-green"><?= icon('check', 11) ?> Approved by Dean</span>
                    <span class="pr-tag is-indigo" style="font-size:10px; padding:1px 6px;"><?= icon('pencil', 10) ?> Unlocked for Edit</span>
                  <?php else: ?>
                    <span class="pr-tag <?= $prTag ?>"><?= e($r['status']) ?></span>
                  <?php endif; ?>
                </div>
              </td>
              <td>
                <?php if ($pProof === ''): ?>
                  <span class="pr-noproof-badge"><?= icon('paperclip', 11) ?> None</span>
                <?php elseif (!$pOk): ?>
                  <span class="pr-noproof-badge" style="color:#DC2626; border-color:#FECACA; background:#FEF2F2;"><?= icon('alert-triangle', 11) ?> Missing</span>
                <?php else: ?>
                  <div class="pr-proof">
                    <button type="button" class="pr-pbtn is-view"
                      data-url="<?= e($pUrl) ?>"
                      data-title="<?= e($r['_title']) ?>"
                      data-who="<?= e($who) ?>"
                      data-dept="<?= e($r['department'] ?? '') ?>"
                      data-label="<?= e($r['_type_label']) ?>"
                      onclick="openProofViewer(this.dataset.url, this.dataset.title, this.dataset.who, this.dataset.dept, this.dataset.label)"
                      title="View proof document">
                      <?= icon('paperclip', 12) ?> View
                    </button>
                    <a href="<?= e($pUrl . (strpos($pUrl, '?') !== false ? '&download=1' : '?download=1')) ?>" class="pr-pbtn is-icon" title="Download proof file">
                      <?= icon('download', 11) ?>
                    </a>
                    <a href="<?= e($pUrl) ?>" target="_blank" rel="noopener" class="pr-pbtn is-icon" title="Open proof in a new tab">
                      <?= icon('link', 11) ?>
                    </a>
                  </div>
                <?php endif; ?>
              </td>
              <td class="pr-actions-cell">
                <?php if (!$isYearLocked || $user['role'] === 'Admin'): ?>
                  <div class="pr-actions">
                    <button type="button" class="pr-btn is-ghost btn-card-toggle" id="btn-card-toggle-<?= (int)$r['id'] ?>" data-card-key="<?= e($r['_type_key']) ?>-<?= (int)$r['id'] ?>"
                      onclick="toggleApprovalCard(this, <?= (int)$r['id'] ?>, '<?= e($r['_type_key']) ?>')" title="Open inline approval card with embedded proof viewer">
                      <?= icon('eye', 12) ?> <span id="app-card-btn-text-<?= (int)$r['id'] ?>" class="app-card-btn-text">Approval Card</span>
                    </button>
                    <?php if ($user['role'] === 'HoD'): ?>
                      <!-- HoD: REVIEW ONLY. Check status to dynamically change button into Requested to Dean -->
                      <?php if ($r['status'] === 'Edit Requested'): ?>
                        <span class="pr-tag is-amber" title="Edit Request is pending Dean decision"><?= icon('clock', 11) ?> Requested to Dean</span>
                      <?php elseif ($r['status'] === 'Unlocked for Edit'): ?>
                        <span class="pr-tag is-indigo" title="Dean approved edit; Coordinator authorized to modify"><?= icon('pencil', 11) ?> Coord Editing</span>
                      <?php elseif ($r['status'] === 'Resubmitted'): ?>
                        <button type="button" class="pr-btn is-success" title="Coordinator resubmitted correction"
                          onclick="acknowledgeReview(<?= e(json_encode($r['_type_key'])) ?>, <?= (int)$r['id'] ?>)">
                          <?= icon('check', 12) ?> Acknowledge
                        </button>
                        <button type="button" class="pr-btn is-edit"
                          onclick="openHodEditRequest(<?= e(json_encode($r['_type_key'])) ?>, <?= (int)$r['id'] ?>, <?= e(json_encode($r['_title'])) ?>, <?= e(json_encode($who)) ?>, <?= e(json_encode($r['department'] ?? '')) ?>, <?= e(json_encode($r['academic_year'] ?? $activeYear)) ?>, <?= e(json_encode($r['_type_label'])) ?>, <?= e(json_encode($pUrl)) ?>, <?= e(json_encode($pProof)) ?>)">
                          <?= icon('pencil', 12) ?> Re-request
                        </button>
                      <?php else: ?>
                        <button type="button" class="pr-btn is-edit"
                          onclick="openHodEditRequest(<?= e(json_encode($r['_type_key'])) ?>, <?= (int)$r['id'] ?>, <?= e(json_encode($r['_title'])) ?>, <?= e(json_encode($who)) ?>, <?= e(json_encode($r['department'] ?? '')) ?>, <?= e(json_encode($r['academic_year'] ?? $activeYear)) ?>, <?= e(json_encode($r['_type_label'])) ?>, <?= e(json_encode($pUrl)) ?>, <?= e(json_encode($pProof)) ?>)">
                          <?= icon('pencil', 12) ?> Request Edit to Dean
                        </button>
                      <?php endif; ?>
                    <?php elseif ($user['role'] === 'Coordinator'): ?>
                      <?php if ($r['status'] === 'Unlocked for Edit'): ?>
                        <a class="pr-btn is-primary" href="<?= e(url('upload.php?type=' . urlencode($r['_type_key']) . '&edit_id=' . (int)$r['id'])) ?>">
                          <?= icon('pencil', 12) ?> Edit &amp; Resubmit
                        </a>
                      <?php else: ?>
                        <button type="button" class="pr-btn is-approve" title="Approve &amp; Save to DB"
                          onclick="reviewRecord('<?= e($r['_type_key']) ?>', <?= (int)$r['id'] ?>, 'approve', <?= e(json_encode($r['_title'])) ?>, <?= e(json_encode($who)) ?>, <?= e(json_encode($r['department'] ?? '')) ?>, <?= e(json_encode($pUrl)) ?>, <?= e(json_encode($pProof)) ?>, <?= e(json_encode($r['_type_label'])) ?>, <?= e(json_encode($r['academic_year'] ?? $activeYear)) ?>)">
                          <?= icon('check', 12) ?> Approve
                        </button>
                        <button type="button" class="pr-btn is-reject"
                          onclick="reviewRecord('<?= e($r['_type_key']) ?>', <?= (int)$r['id'] ?>, 'reject', <?= e(json_encode($r['_title'])) ?>, <?= e(json_encode($who)) ?>, <?= e(json_encode($r['department'] ?? '')) ?>, <?= e(json_encode($pUrl)) ?>, <?= e(json_encode($pProof)) ?>, <?= e(json_encode($r['_type_label'])) ?>, <?= e(json_encode($r['academic_year'] ?? $activeYear)) ?>)">
                          <?= icon('x', 12) ?> Reject
                        </button>
                      <?php endif; ?>
                    <?php elseif ($user['role'] === 'Dean'): ?>
                      <a href="<?= e($prDetails) ?>" class="pr-btn is-edit" title="Open Dual View (Details + Proof)">
                        <?= icon('file-text', 12) ?> Dual View
                      </a>
                      <?php if ($r['status'] === 'Edit Requested'): ?>
                        <a href="?tab=requests" class="pr-btn is-warn"><?= icon('clock', 12) ?> Review Request &rarr;</a>
                      <?php elseif ($r['status'] === 'Unlocked for Edit'): ?>
                        <span class="pr-tag is-indigo" title="Dean approved edit; record is unlocked for Coordinator"><?= icon('pencil', 11) ?> Coord Editing</span>
                      <?php elseif ($r['status'] === 'Resubmitted'): ?>
                        <span class="pr-tag is-indigo"><?= icon('check', 11) ?> Resubmitted</span>
                      <?php else: ?>
                        <button type="button" class="pr-btn is-warn"
                          onclick="openDeanEditRequest(<?= e(json_encode($r['_type_key'])) ?>, <?= (int)$r['id'] ?>, <?= e(json_encode($r['_title'])) ?>, <?= e(json_encode($who)) ?>, <?= e(json_encode($r['department'] ?? '')) ?>, <?= e(json_encode($pUrl)) ?>, <?= e(json_encode($pProof)) ?>)">
                          <?= icon('pencil', 12) ?> Request Edit
                        </button>
                      <?php endif; ?>
                    <?php else: // Admin ?>
                      <a href="<?= e($prDetails) ?>" class="pr-btn is-edit" title="Open Dual View (Details + Proof)">
                        <?= icon('file-text', 12) ?> Dual View
                      </a>
                      <?php if ($r['status'] === 'Unlocked for Edit'): ?>
                        <span class="pr-tag is-indigo" title="Approved by Dean; unlocked for Coordinator correction"><?= icon('pencil', 11) ?> Coord Editing</span>
                      <?php elseif ($r['status'] === 'Edit Requested'): ?>
                        <a href="?tab=requests" class="pr-btn is-warn"><?= icon('clock', 12) ?> Edit Requested &rarr;</a>
                      <?php elseif ($r['status'] === 'Approved'): ?>
                        <button type="button" class="pr-btn is-warn"
                          onclick="openDeanEditRequest(<?= e(json_encode($r['_type_key'])) ?>, <?= (int)$r['id'] ?>, <?= e(json_encode($r['_title'])) ?>, <?= e(json_encode($who)) ?>, <?= e(json_encode($r['department'] ?? '')) ?>, <?= e(json_encode($pUrl)) ?>, <?= e(json_encode($pProof)) ?>)">
                          <?= icon('pencil', 12) ?> Request Edit
                        </button>
                      <?php elseif ($r['status'] === 'Resubmitted'): ?>
                        <span class="pr-tag is-indigo"><?= icon('check', 11) ?> Resubmitted (HoD Reviewing)</span>
                      <?php else: ?>
                        <button type="button" class="pr-btn is-warn"
                          onclick="openDeanEditRequest(<?= e(json_encode($r['_type_key'])) ?>, <?= (int)$r['id'] ?>, <?= e(json_encode($r['_title'])) ?>, <?= e(json_encode($who)) ?>, <?= e(json_encode($r['department'] ?? '')) ?>, <?= e(json_encode($pUrl)) ?>, <?= e(json_encode($pProof)) ?>)">
                          <?= icon('pencil', 12) ?> Request Edit
                        </button>
                        <button type="button" class="pr-btn is-approve"
                          onclick="reviewRecord('<?= e($r['_type_key']) ?>', <?= (int)$r['id'] ?>, 'approve', <?= e(json_encode($r['_title'])) ?>, <?= e(json_encode($who)) ?>, <?= e(json_encode($r['department'] ?? '')) ?>, <?= e(json_encode($pUrl)) ?>, <?= e(json_encode($pProof)) ?>, <?= e(json_encode($r['_type_label'])) ?>, <?= e(json_encode($r['academic_year'] ?? $activeYear)) ?>)">
                          <?= icon('check', 12) ?> Approve
                        </button>
                        <button type="button" class="pr-btn is-reject"
                          onclick="reviewRecord('<?= e($r['_type_key']) ?>', <?= (int)$r['id'] ?>, 'reject', <?= e(json_encode($r['_title'])) ?>, <?= e(json_encode($who)) ?>, <?= e(json_encode($r['department'] ?? '')) ?>, <?= e(json_encode($pUrl)) ?>, <?= e(json_encode($pProof)) ?>, <?= e(json_encode($r['_type_label'])) ?>, <?= e(json_encode($r['academic_year'] ?? $activeYear)) ?>)">
                          <?= icon('x', 12) ?> Reject
                        </button>
                      <?php endif; ?>
                    <?php endif; ?>
                  </div>
                <?php else: ?>
                  <div class="pr-actions"><span class="pr-tag is-red"><?= icon('lock', 11) ?> Cycle Locked</span></div>
                <?php endif; ?>
              </td>
            </tr>

            <!-- =========================================================================
                 INLINE EXPANDABLE APPROVAL CARD WITH EMBEDDED PROOF VIEWER & DOWNLOAD (BUG-WF-13)
                 ========================================================================= -->
            <tr id="app-card-row-<?= (int)$r['id'] ?>" class="app-card-row" data-card-key="<?= e($r['_type_key']) ?>-<?= (int)$r['id'] ?>" style="display:none; background:#F8FAFC;">
              <td colspan="4" style="padding:0; border-bottom:2px solid #E2E8F0;">
                <div style="padding:16px 20px; background:#fff; margin:10px 18px; border:1px solid #CBD5E1; border-radius:10px; box-shadow:0 4px 6px -1px rgba(0,0,0,0.06);">
                  
                  <!-- Approval Card Header -->
                  <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px; padding-bottom:12px; margin-bottom:14px; border-bottom:1px solid #E2E8F0;">
                    <div>
                      <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
                        <span class="badge" style="background:#EFF6FF; color:#1D4ED8; font-weight:700; font-size:11px; border:1px solid #BFDBFE;">Approval Record Card</span>
                        <span class="badge badge-info" style="font-size:11px;"><?= e($r['_type_label']) ?></span>
                        <?php if (is_event_type($r['_type_key'] ?? '')): ?><?= event_mode_badge($r['mode'] ?? null, 'Mode: ') ?><?php endif; ?>
                        <span class="badge badge-<?= status_class($r['status']) ?>" style="font-size:11px;"><?= e($r['status']) ?></span>
                        <h4 style="margin:0; font-size:15px; font-weight:700; color:#0F172A;"><?= e($r['_title']) ?></h4>
                      </div>
                      <div style="font-size:12px; color:#64748B; margin-top:3px;">
                        Faculty: <strong style="color:#0F172A;"><?= e($who) ?></strong> &middot; Department: <strong style="color:#1E3A8A;"><?= e($r['department'] ?? 'General') ?></strong> &middot; Academic Year: <?= e($r['academic_year'] ?? $activeYear) ?> &middot; Submitted: <?= e(date('d M Y, h:i A', strtotime($r['created_at']))) ?>
                      </div>
                    </div>
                    <div style="display:flex; align-items:center; gap:8px;">
                      <?php if ($pUrl !== ''): ?>
                        <a href="<?= e($pUrl . (strpos($pUrl, '?') !== false ? '&download=1' : '?download=1')) ?>" class="btn btn-outline btn-sm" style="height:30px; font-size:12px; display:inline-flex; align-items:center; gap:4px; font-weight:600;" title="Download proof file directly">
                          <?= icon('download', 13) ?> Download Proof
                        </a>
                        <a href="<?= e($pUrl) ?>" target="_blank" rel="noopener" class="btn btn-outline btn-sm" style="height:30px; font-size:12px; display:inline-flex; align-items:center; gap:4px;" title="Open in new browser tab">
                          <?= icon('link', 13) ?> Open Tab
                        </a>
                      <?php endif; ?>
                      <a href="<?= e(url('entry-details.php?type=' . urlencode($r['_type_key']) . '&id=' . (int)$r['id'])) ?>" class="btn btn-outline btn-sm" style="height:30px; font-size:12px; display:inline-flex; align-items:center; gap:4px;" title="Open Dual View">
                        <?= icon('file-text', 13) ?> Dual View
                      </a>
                      <button type="button" class="btn btn-ghost btn-sm" onclick="toggleApprovalCard(this, <?= (int)$r['id'] ?>, '<?= e($r['_type_key']) ?>')" style="color:#64748B; font-size:18px; line-height:1; padding:0 6px;" title="Close Card">&times;</button>
                    </div>
                  </div>

                  <!-- Dual Split Grid: Left Details & Action Controls, Right Live Embedded Proof -->
                  <div class="pr-card-grid">
                    
                    <!-- Left: Metadata & Governance Actions -->
                    <div style="display:flex; flex-direction:column; gap:12px;">
                      <div style="background:#F8FAFC; border:1px solid #E2E8F0; border-radius:8px; padding:12px 14px; font-size:12.5px;">
                        <div style="font-weight:700; color:#334155; margin-bottom:8px; display:flex; align-items:center; gap:6px;">
                          <?= icon('file-text', 14) ?> Record Summary
                        </div>
                        <div style="display:grid; grid-template-columns:1fr; gap:6px;">
                          <div><strong style="color:#64748B;">Title:</strong> <span style="color:#0F172A; font-weight:600;"><?= e($r['_title']) ?></span></div>
                          <?php if (is_event_type($r['_type_key'] ?? '')): ?>
                            <div><strong style="color:#64748B;">Event Mode:</strong> <?= event_mode_badge($r['mode'] ?? null) ?></div>
                            <?php if (($loc = event_mode_location_text($r)) !== ''): ?>
                              <div><strong style="color:#64748B;">Venue / Platform:</strong> <?= e($loc) ?></div>
                            <?php endif; ?>
                          <?php endif; ?>
                          <div><strong style="color:#64748B;">Faculty / Author:</strong> <?= e($who) ?></div>
                          <div><strong style="color:#64748B;">Department:</strong> <?= e($r['department'] ?? 'General') ?></div>
                          <div><strong style="color:#64748B;">Status:</strong> <span class="badge badge-<?= status_class($r['status']) ?>" style="font-size:10.5px"><?= e($r['status']) ?></span></div>
                          <?php if (!empty($r['review_remark'])): ?>
                            <div style="margin-top:4px; padding:6px 10px; background:#EFF6FF; border:1px solid #BFDBFE; border-radius:6px; color:#1E40AF;">
                              <strong>Review Note:</strong> <?= e($r['review_remark']) ?>
                            </div>
                          <?php endif; ?>
                        </div>
                      </div>

                      <!-- Governance Action Box inside the Approval Card -->
                      <div style="background:#FAFAFC; border:1px solid #E2E8F0; border-radius:8px; padding:14px;">
                        <div style="font-size:13px; font-weight:700; color:#0F172A; margin-bottom:8px; display:flex; align-items:center; gap:6px;">
                          <?= icon('shield', 14) ?> Approval Decision
                        </div>

                        <?php if ($user['role'] === 'Coordinator' && $r['status'] === 'Submitted'): ?>
                          <form method="post">
                            <?= csrf_field() ?>
                            <input type="hidden" name="from_tab" value="<?= e($currentTab) ?>">
                            <input type="hidden" name="record_type" value="<?= e($r['_type_key']) ?>">
                            <input type="hidden" name="record_id" value="<?= (int)$r['id'] ?>">
                            <div class="field" style="margin-bottom:10px;">
                              <textarea name="review_remark" class="input" rows="2" placeholder="Approval remark or note (optional)..." style="font-size:12px;"></textarea>
                            </div>
                            <div style="display:flex; gap:8px;">
                              <button type="submit" name="review_action" value="approve" class="btn btn-sm" style="background:#047857; color:#fff; font-weight:600; height:32px; display:inline-flex; align-items:center; gap:4px;">
                                <?= icon('check', 14) ?> Approve &amp; Save to DB
                              </button>
                              <button type="submit" name="review_action" value="reject" class="btn btn-sm" style="background:#FEF2F2; color:#B91C1C; border:1px solid #FECACA; height:32px; display:inline-flex; align-items:center; gap:4px;" onclick="return confirm('Reject this submitted record?');">
                                <?= icon('x', 14) ?> Reject
                              </button>
                            </div>
                          </form>
                        <?php elseif ($user['role'] === 'Admin' && $r['status'] === 'Submitted'): ?>
                          <form method="post">
                            <?= csrf_field() ?>
                            <input type="hidden" name="from_tab" value="<?= e($currentTab) ?>">
                            <input type="hidden" name="record_type" value="<?= e($r['_type_key']) ?>">
                            <input type="hidden" name="record_id" value="<?= (int)$r['id'] ?>">
                            <div class="field" style="margin-bottom:10px;">
                              <textarea name="review_remark" class="input" rows="2" placeholder="Approval remark or feedback (optional)..." style="font-size:12px;"></textarea>
                            </div>
                            <div style="display:flex; gap:8px; flex-wrap:wrap;">
                              <button type="submit" name="review_action" value="approve" class="btn btn-sm" style="background:#047857; color:#fff; font-weight:600; height:32px; display:inline-flex; align-items:center; gap:4px;">
                                <?= icon('check', 14) ?> Approve
                              </button>
                              <button type="submit" name="review_action" value="reject" class="btn btn-sm" style="background:#FEF2F2; color:#B91C1C; border:1px solid #FECACA; height:32px; display:inline-flex; align-items:center; gap:4px;" onclick="return confirm('Reject this submitted record?');">
                                <?= icon('x', 14) ?> Reject
                              </button>
                              <button type="button" class="btn btn-sm" style="background:#FEF3C7; color:#B45309; border:1px solid #FCD34D; height:32px; font-weight:700; display:inline-flex; align-items:center; gap:4px;"
                                onclick="openDeanEditRequest(<?= e(json_encode($r['_type_key'])) ?>, <?= (int)$r['id'] ?>, <?= e(json_encode($r['_title'])) ?>, <?= e(json_encode($who)) ?>, <?= e(json_encode($r['department'] ?? '')) ?>, <?= e(json_encode($pUrl)) ?>, <?= e(json_encode($pProof ?? '')) ?>)">
                                <?= icon('pencil', 13) ?> Request Edit
                              </button>
                            </div>
                          </form>
                        <?php elseif ($user['role'] === 'HoD'): ?>
                          <div style="display:flex; gap:8px; align-items:center; flex-wrap:wrap;">
                            <?php if ($r['status'] === 'Edit Requested'): ?>
                              <span class="badge" style="background:#FEF3C7; color:#B45309; border:1px solid #FCD34D; font-size:12px; font-weight:700; padding:6px 12px; border-radius:6px; display:inline-flex; align-items:center; gap:5px">
                                <?= icon('clock', 13) ?> Requested to Dean
                              </span>
                            <?php else: ?>
                              <button type="button" class="btn btn-sm" style="background:#EFF6FF; color:#1D4ED8; border:1px solid #BFDBFE; height:32px; padding:0 12px; font-size:12px; font-weight:600;"
                                onclick="openHodEditRequest(<?= e(json_encode($r['_type_key'])) ?>, <?= (int)$r['id'] ?>, <?= e(json_encode($r['_title'])) ?>, <?= e(json_encode($who)) ?>, <?= e(json_encode($r['department'] ?? '')) ?>, <?= e(json_encode($r['academic_year'] ?? $activeYear)) ?>, <?= e(json_encode($r['_type_label'])) ?>, <?= e(json_encode($pUrl)) ?>, <?= e(json_encode($pProof ?? '')) ?>)">
                                <?= icon('pencil', 14) ?> Request Edit to Dean
                              </button>
                            <?php endif; ?>
                          </div>
                        <?php else: ?>
                          <div style="font-size:12px; color:#64748B;">
                            Current status: <span class="badge badge-<?= status_class($r['status']) ?>"><?= e($r['status']) ?></span>
                          </div>
                        <?php endif; ?>
                      </div>
                    </div>

                    <!-- Right: Embedded Proof Viewer Iframe inside the Card -->
                    <div style="border:1px solid #CBD5E1; border-radius:8px; overflow:hidden; background:#F8FAFC; box-shadow:0 1px 3px rgba(0,0,0,0.05);">
                      <div style="padding:10px 14px; background:#F1F5F9; border-bottom:1px solid #E2E8F0; display:flex; justify-content:space-between; align-items:center;">
                        <div style="display:flex; align-items:center; gap:6px; font-size:12.5px; font-weight:700; color:#334155;">
                          <?= icon('paperclip', 14) ?> Embedded Proof Viewer
                        </div>
                        <?php if ($pUrl !== ''): ?>
                          <a href="<?= e($pUrl . (strpos($pUrl, '?') !== false ? '&download=1' : '?download=1')) ?>" class="btn btn-outline btn-sm" style="height:26px; font-size:11px; padding:0 8px; font-weight:600;">
                            <?= icon('download', 11) ?> Download
                          </a>
                        <?php endif; ?>
                      </div>
                      <?php if ($pUrl !== ''): ?>
                        <iframe id="app-card-iframe-<?= (int)$r['id'] ?>" data-src="<?= e($pUrl) ?>" src="" style="width:100%; height:360px; border:none; display:block; background:#fff;" loading="lazy"></iframe>
                      <?php else: ?>
                        <div style="padding:40px 20px; text-align:center; color:#64748B;">
                          <div style="font-size:28px; margin-bottom:6px;">📄</div>
                          <div style="font-weight:600; color:#334155; font-size:13px;">No Proof File Uploaded</div>
                          <div style="font-size:11.5px; margin-top:2px;">No direct PDF attachment was submitted for this record.</div>
                        </div>
                      <?php endif; ?>
                    </div>

                  </div>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table></div>
      </details>
    <?php endforeach; ?>

    <!-- Bulk approve form (Coordinator/Admin only) -->
    <form method="post" id="bulkForm" style="display:none">
      <?= csrf_field() ?>
      <input type="hidden" name="review_action" value="approve_all">
      <input type="hidden" name="department" id="bulk-dept">
    </form>
  <?php endif; ?>
<?php endif; ?>

<!-- =========================================================================
     MODAL 1: HoD EDIT REQUEST MODAL
     ========================================================================= -->
<dialog class="modal" id="hodEditDlg" style="max-width:34rem; width:92vw; border-radius:12px">
  <form method="post">
    <?= csrf_field() ?>
    <input type="hidden" name="from_tab" value="<?= e($currentTab) ?>">
    <input type="hidden" name="review_action" value="create_edit_request">
    <input type="hidden" name="record_type" id="her-type">
    <input type="hidden" name="record_id" id="her-id">

    <div class="modal-head" style="padding:16px 20px; border-bottom:1px solid #E2E8F0">
      <h3 style="margin:0; font-size:16px; font-weight:700; color:#0F172A">Submit Edit Request to Dean</h3>
      <div style="font-size:12px; color:#64748B; margin-top:2px">
        Request authorization to correct an officially submitted department record.
      </div>
    </div>

    <div class="modal-body" style="padding:18px 20px">
      <!-- Auto-fetched HoD & Record Metadata Box -->
      <div style="background:#F8FAFC; border:1px solid #E2E8F0; border-radius:8px; padding:12px 14px; margin-bottom:16px; font-size:12.5px; line-height:1.6">
        <div style="display:grid; grid-template-columns:1fr 1fr; gap:6px 12px">
          <div><strong style="color:#475569">HoD:</strong> <span id="her-hod-name"><?= e($user['name']) ?></span></div>
          <div><strong style="color:#475569">Department:</strong> <span id="her-hod-dept" style="color:#1E3A8A; font-weight:700"><?= e($user['department'] ?? 'CSBS') ?></span></div>
          <div><strong style="color:#475569">Faculty:</strong> <span id="her-faculty" style="font-weight:600"></span></div>
          <div><strong style="color:#475569">Category:</strong> <span id="her-cat" class="badge badge-info" style="font-size:10px"></span></div>
          <div><strong style="color:#475569">Academic Year:</strong> <span id="her-year"></span></div>
          <div><strong style="color:#475569">Record ID:</strong> <span id="her-rec-id" style="font-family:monospace"></span></div>
        </div>
        <div style="margin-top:6px; border-top:1px dashed #E2E8F0; padding-top:6px">
          <strong style="color:#475569">Record Title:</strong> <span id="her-title" style="font-weight:600; color:#0F172A"></span>
        </div>
        <div id="her-proof-row" style="margin-top:6px; border-top:1px dashed #E2E8F0; padding-top:6px; display:none; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:6px;">
          <span style="font-size:12px; font-weight:600; color:#475569; display:inline-flex; align-items:center; gap:4px;">
            <?= icon('paperclip', 13) ?> Proof Attachment:
          </span>
          <div style="display:inline-flex; gap:6px;">
            <a id="her-proof-view" href="#" target="_blank" rel="noopener" class="btn btn-outline btn-sm" style="height:26px; font-size:11px; padding:0 8px; display:inline-flex; align-items:center; gap:3px;">
              <?= icon('link', 11) ?> View Proof
            </a>
            <a id="her-proof-download" href="#" class="btn btn-outline btn-sm" style="height:26px; font-size:11px; padding:0 8px; display:inline-flex; align-items:center; gap:3px;">
              <?= icon('download', 11) ?> Download
            </a>
          </div>
        </div>
        <div id="her-proof-preview" style="margin-top:10px; border:1px solid #CBD5E1; border-radius:8px; overflow:hidden; background:#F8FAFC; display:none;">
          <div style="padding:6px 12px; background:#F1F5F9; border-bottom:1px solid #E2E8F0; font-size:11px; font-weight:700; color:#475569; display:flex; align-items:center; gap:4px;">
            <?= icon('file-text', 12) ?> Embedded Proof Preview
          </div>
          <iframe id="her-frame" src="" style="width:100%; height:260px; border:none; display:block; background:#fff;"></iframe>
        </div>
      </div>

      <!-- Mandatory Reason -->
      <div class="field" style="margin-bottom:14px">
        <label style="display:block; font-size:13px; font-weight:700; color:#0F172A; margin-bottom:6px">
          Issue / Reason for Edit <span class="req" style="color:#DC2626">*</span>
        </label>
        <textarea class="input" name="reason" rows="3" required placeholder="Explain clearly why this record requires modification (e.g., incorrect publication date, wrong volume/issue, etc.)…"></textarea>
      </div>

      <!-- Optional Specific Field & Values -->
      <div style="background:#F1F5F9; border-radius:8px; padding:12px; border:1px solid #E2E8F0">
        <div style="font-size:12px; font-weight:700; color:#475569; margin-bottom:8px">Specific Field to Correct (Optional)</div>
        <div class="field" style="margin-bottom:10px">
          <input class="input" type="text" name="specific_field" placeholder="Field name (e.g. Publication Date, Volume, Authors)">
        </div>
        <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px">
          <div class="field">
            <label style="font-size:11px; font-weight:600; color:#64748B">Current Value</label>
            <input class="input" type="text" name="current_value" placeholder="e.g. 12/03/2026">
          </div>
          <div class="field">
            <label style="font-size:11px; font-weight:600; color:#64748B">Requested Value</label>
            <input class="input" type="text" name="requested_value" placeholder="e.g. 10/03/2026">
          </div>
        </div>
      </div>
    </div>

    <div class="modal-foot" style="padding:14px 20px; border-top:1px solid #E2E8F0; display:flex; justify-content:flex-end; gap:8px">
      <button type="button" class="btn btn-outline btn-sm" onclick="this.closest('dialog').close()">Cancel</button>
      <button type="submit" class="btn btn-sm" style="background:#1D4ED8; color:#fff; font-weight:600">
        Submit Edit Request to Dean
      </button>
    </div>
  </form>
</dialog>

<!-- =========================================================================
     MODAL 2: DEAN DECISION MODAL (Approve / Reject Edit Request)
     ========================================================================= -->
<dialog class="modal" id="decisionDlg" style="max-width:38rem; width:92vw; border-radius:12px">
  <form method="post">
    <?= csrf_field() ?>
    <input type="hidden" name="review_action" id="dec-action">
    <input type="hidden" name="request_id" id="dec-req-id">

    <div class="modal-head" style="padding:16px 20px; border-bottom:1px solid #E2E8F0">
      <h3 id="dec-title" style="margin:0; font-size:16px; font-weight:700; color:#0F172A">Decision on Edit Request</h3>
    </div>

    <div class="modal-body" style="padding:18px 20px">
      <div style="background:#F8FAFC; border:1px solid #E2E8F0; border-radius:8px; padding:10px 12px; margin-bottom:14px; font-size:12.5px">
        <div><strong>Request:</strong> <span id="dec-req-label"></span></div>
        <div><strong>Faculty:</strong> <span id="dec-faculty"></span></div>
        <div style="margin-top:2px; font-weight:600; color:#0F172A" id="dec-rec-title"></div>
        <div id="dec-proof-row" style="margin-top:6px; border-top:1px dashed #E2E8F0; padding-top:6px; display:none; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:6px;">
          <span style="font-size:12px; font-weight:600; color:#475569; display:inline-flex; align-items:center; gap:4px;">
            <?= icon('paperclip', 13) ?> Attachment Proof:
          </span>
          <div style="display:inline-flex; gap:6px;">
            <a id="dec-proof-tab" href="#" target="_blank" rel="noopener" class="btn btn-outline btn-sm" style="height:24px; font-size:11px; padding:0 6px; display:inline-flex; align-items:center; gap:3px;">
              <?= icon('link', 11) ?> View
            </a>
            <a id="dec-proof-dl" href="#" class="btn btn-outline btn-sm" style="height:24px; font-size:11px; padding:0 6px; display:inline-flex; align-items:center; gap:3px;">
              <?= icon('download', 11) ?> Download
            </a>
          </div>
        </div>
        <div id="dec-proof-preview" style="margin-top:10px; border:1px solid #CBD5E1; border-radius:8px; overflow:hidden; background:#F8FAFC; display:none;">
          <div style="padding:6px 12px; background:#F1F5F9; border-bottom:1px solid #E2E8F0; font-size:11px; font-weight:700; color:#475569; display:flex; align-items:center; gap:4px;">
            <?= icon('file-text', 12) ?> Embedded Proof Preview
          </div>
          <iframe id="dec-frame" src="" style="width:100%; height:260px; border:none; display:block; background:#fff;"></iframe>
        </div>
      </div>

      <div class="field">
        <label id="dec-comment-label" style="font-size:13px; font-weight:700; color:#0F172A; display:block; margin-bottom:6px">
          Decision Comment
        </label>
        <textarea class="input" name="decision_comment" id="dec-comment" rows="3" placeholder="Add instructions for Coordinator or reason for rejection…"></textarea>
      </div>
    </div>

    <div class="modal-foot" style="padding:14px 20px; border-top:1px solid #E2E8F0; display:flex; justify-content:flex-end; gap:8px">
      <button type="button" class="btn btn-outline btn-sm" onclick="this.closest('dialog').close()">Cancel</button>
      <button type="submit" class="btn btn-sm" id="dec-btn">Confirm Decision</button>
    </div>
  </form>
</dialog>

<!-- =========================================================================
     MODAL 3: COORDINATOR / ADMIN REVIEW RECORD MODAL (APPROVAL CARD WITH PROOF)
     ========================================================================= -->
<dialog class="modal" id="reviewDlg" style="max-width:56rem; width:95vw; padding:0; border-radius:14px; overflow:hidden; border:none; box-shadow:0 25px 50px -12px rgba(0,0,0,0.25)">
  <form method="post" id="reviewForm" style="display:flex; flex-direction:column; max-height:90vh; margin:0;">
    <?= csrf_field() ?>
    <input type="hidden" name="from_tab" value="<?= e($currentTab) ?>">
    <input type="hidden" name="record_type" id="rv-type">
    <input type="hidden" name="record_id" id="rv-id">
    <input type="hidden" name="review_action" id="rv-action">

    <!-- Modal Header -->
    <div class="modal-head" style="padding:16px 22px; background:#fff; border-bottom:1px solid #E2E8F0; display:flex; align-items:center; justify-content:space-between; gap:12px">
      <div style="min-width:0; flex:1">
        <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap">
          <span class="badge" id="rv-action-badge" style="background:#EFF6FF; color:#1D4ED8; border:1px solid #BFDBFE; font-size:11px; font-weight:700">Approval Card</span>
          <span class="badge badge-info" id="rv-type-badge" style="font-size:11px">Record</span>
          <h3 id="rv-title" style="margin:0; font-size:16px; font-weight:700; color:#0F172A; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; max-width:440px">Review Record</h3>
        </div>
        <div id="rv-meta" style="font-size:12.5px; color:#64748B; margin-top:3px">Faculty Member &middot; Department</div>
      </div>
      <div style="display:flex; align-items:center; gap:8px; flex-shrink:0">
        <a id="rv-download" href="#" class="btn btn-outline btn-sm" style="height:32px; font-size:12px; display:inline-flex; align-items:center; gap:5px; font-weight:600" title="Download uploaded attachment proof file">
          <?= icon('download', 14) ?> Download Proof
        </a>
        <a id="rv-newtab" href="#" target="_blank" rel="noopener" class="btn btn-outline btn-sm" style="height:32px; font-size:12px; display:inline-flex; align-items:center; gap:5px" title="Open proof document in new tab">
          <?= icon('link', 14) ?> Open Tab
        </a>
        <button type="button" class="btn btn-ghost btn-sm" onclick="closeReviewDlg()" style="font-size:22px; line-height:1; width:32px; height:32px; padding:0; display:inline-flex; align-items:center; justify-content:center; color:#64748B" title="Close">&times;</button>
      </div>
    </div>

    <!-- Modal Body -->
    <div class="modal-body" style="padding:0; background:#F8FAFC; overflow-y:auto; flex:1; display:flex; flex-direction:column">
      
      <!-- Live Embedded Proof Viewer -->
      <div id="rv-proof-wrap" style="background:#F1F5F9; border-bottom:1px solid #E2E8F0; position:relative; min-height:46vh; display:flex; flex-direction:column">
        <div id="rv-loader" style="position:absolute; inset:0; display:flex; flex-direction:column; align-items:center; justify-content:center; background:#F8FAFC; z-index:1; gap:8px; color:#64748B">
          <div style="font-size:13px; font-weight:600">Loading proof document…</div>
        </div>
        
        <iframe id="rv-frame" src="" style="width:100%; height:48vh; min-height:320px; border:none; display:block; background:#fff" onload="document.getElementById('rv-loader').style.display='none'"></iframe>
        
        <div id="rv-no-proof" style="display:none; padding:45px 24px; text-align:center; color:#64748B; margin:auto">
          <div style="font-size:36px; margin-bottom:8px">📄</div>
          <div style="font-size:15px; font-weight:700; color:#334155; margin-bottom:4px">No Attachment File Uploaded</div>
          <div style="font-size:12.5px; color:#64748B; max-width:360px; margin:0 auto">This record has no direct PDF attachment. Review text fields and remarks below.</div>
        </div>

        <div style="padding:8px 18px; background:#F8FAFC; border-top:1px solid #E2E8F0; font-size:11.5px; color:#64748B; display:flex; align-items:center; justify-content:space-between">
          <span style="display:inline-flex; align-items:center; gap:5px">
            <?= icon('shield', 13) ?> Embedded Proof Viewer &middot; ATTS Governance
          </span>
          <span id="rv-proof-filename" style="font-weight:600; color:#475569"></span>
        </div>
      </div>

      <!-- Decision Feedback Field -->
      <div style="padding:16px 22px; background:#fff">
        <div class="field" style="margin-bottom:0">
          <label id="rv-remark-label" style="font-size:13px; font-weight:700; color:#0F172A; display:block; margin-bottom:6px">
            Approval Remark / Governance Feedback (Optional)
          </label>
          <textarea class="input" name="review_remark" id="rv-remark" rows="2" placeholder="Add notes or feedback…" style="font-size:13px"></textarea>
        </div>
      </div>
    </div>

    <!-- Modal Footer -->
    <div class="modal-foot" style="padding:14px 22px; background:#F8FAFC; border-top:1px solid #E2E8F0; display:flex; justify-content:space-between; align-items:center">
      <div style="font-size:12px; color:#64748B">
        Inspect embedded proof before confirming approval into the database.
      </div>
      <div style="display:flex; gap:10px">
        <button type="button" class="btn btn-outline btn-sm" onclick="closeReviewDlg()">Cancel</button>
        <button type="submit" class="btn btn-sm" id="rv-btn" style="background:#047857; color:#fff; font-weight:600; padding:0 16px; height:34px">
          <?= icon('check', 14) ?> Confirm
        </button>
      </div>
    </div>
  </form>
</dialog>

<!-- =========================================================================
     MODAL 3B: DEAN / ADMIN REQUEST EDIT MODAL (No silent override)
     ========================================================================= -->
<dialog class="modal" id="deanEditDlg" style="max-width:56rem; width:95vw; padding:0; border-radius:14px; overflow:hidden; border:none; box-shadow:0 25px 50px -12px rgba(0,0,0,0.25)">
  <form method="post" id="deanEditForm" style="display:flex; flex-direction:column; max-height:90vh; margin:0;">
    <?= csrf_field() ?>
    <input type="hidden" name="from_tab" value="<?= e($currentTab) ?>">
    <input type="hidden" name="review_action" value="dean_request_edit">
    <input type="hidden" name="record_type" id="der-type">
    <input type="hidden" name="record_id" id="der-id">

    <!-- Modal Header -->
    <div class="modal-head" style="padding:16px 22px; background:#fff; border-bottom:1px solid #E2E8F0; display:flex; align-items:center; justify-content:space-between; gap:12px">
      <div style="min-width:0; flex:1">
        <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap">
          <span class="badge" style="background:#FEF3C7; color:#B45309; border:1px solid #FCD34D; font-size:11px; font-weight:700">Request Edit</span>
          <h3 id="der-rec-title" style="margin:0; font-size:16px; font-weight:700; color:#0F172A; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; max-width:440px">Record Title</h3>
        </div>
        <div style="font-size:12.5px; color:#64748B; margin-top:3px">
          Faculty: <strong id="der-faculty" style="color:#0F172A"></strong> &middot; Department: <strong id="der-dept" style="color:#1E3A8A"></strong>
        </div>
      </div>
      <div style="display:flex; align-items:center; gap:8px; flex-shrink:0">
        <a id="der-download" href="#" class="btn btn-outline btn-sm" style="height:32px; font-size:12px; display:inline-flex; align-items:center; gap:5px; font-weight:600" title="Download uploaded attachment proof file">
          <?= icon('download', 14) ?> Download Proof
        </a>
        <a id="der-newtab" href="#" target="_blank" rel="noopener" class="btn btn-outline btn-sm" style="height:32px; font-size:12px; display:inline-flex; align-items:center; gap:5px" title="Open proof document in new tab">
          <?= icon('link', 14) ?> Open Tab
        </a>
        <button type="button" class="btn btn-ghost btn-sm" onclick="closeDeanEditDlg()" style="font-size:22px; line-height:1; width:32px; height:32px; padding:0; display:inline-flex; align-items:center; justify-content:center; color:#64748B" title="Close">&times;</button>
      </div>
    </div>

    <!-- Modal Body -->
    <div class="modal-body" style="padding:0; background:#F8FAFC; overflow-y:auto; flex:1; display:flex; flex-direction:column">
      
      <!-- Live Embedded Proof Viewer -->
      <div id="der-proof-wrap" style="background:#F1F5F9; border-bottom:1px solid #E2E8F0; position:relative; min-height:42vh; display:flex; flex-direction:column">
        <div id="der-loader" style="position:absolute; inset:0; display:flex; flex-direction:column; align-items:center; justify-content:center; background:#F8FAFC; z-index:1; gap:8px; color:#64748B">
          <div style="font-size:13px; font-weight:600">Loading proof document…</div>
        </div>
        
        <iframe id="der-frame" src="" style="width:100%; height:44vh; min-height:300px; border:none; display:block; background:#fff" onload="document.getElementById('der-loader').style.display='none'"></iframe>
        
        <div id="der-no-proof" style="display:none; padding:45px 24px; text-align:center; color:#64748B; margin:auto">
          <div style="font-size:36px; margin-bottom:8px">📄</div>
          <div style="font-size:15px; font-weight:700; color:#334155; margin-bottom:4px">No Attachment File Uploaded</div>
          <div style="font-size:12.5px; color:#64748B; max-width:360px; margin:0 auto">This record has no direct PDF attachment. Review text fields and remarks below.</div>
        </div>

        <div style="padding:8px 18px; background:#F8FAFC; border-top:1px solid #E2E8F0; font-size:11.5px; color:#64748B; display:flex; align-items:center; justify-content:space-between">
          <span style="display:inline-flex; align-items:center; gap:5px">
            <?= icon('shield', 13) ?> Embedded Proof Viewer &middot; Governance Correction
          </span>
          <span id="der-proof-filename" style="font-weight:600; color:#475569"></span>
        </div>
      </div>

      <!-- Specific Field & Reason -->
      <div style="padding:18px 22px; background:#fff; display:flex; flex-direction:column; gap:12px">
        <div style="background:#F1F5F9; border-radius:8px; padding:12px; border:1px solid #E2E8F0">
          <div style="font-size:12px; font-weight:700; color:#475569; margin-bottom:6px">Target Field to Correct (Optional)</div>
          <div class="field" style="margin-bottom:8px">
            <input class="input" type="text" name="specific_field" placeholder="Field name (e.g. DOI, Journal Name, Publication Date)">
          </div>
          <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px">
            <div class="field">
              <label style="font-size:11px; font-weight:600; color:#64748B">Current Value</label>
              <input class="input" type="text" name="current_value" placeholder="e.g. 10.1234/old">
            </div>
            <div class="field">
              <label style="font-size:11px; font-weight:600; color:#64748B">Requested Value</label>
              <input class="input" type="text" name="requested_value" placeholder="e.g. 10.1234/new">
            </div>
          </div>
        </div>

        <div class="field" style="margin-bottom:0">
          <label style="display:block; font-size:13px; font-weight:700; color:#0F172A; margin-bottom:6px">
            Instructions for Coordinator <span class="req" style="color:#DC2626">*</span>
          </label>
          <textarea class="input" name="reason" rows="3" required placeholder="Explain clearly what needs correction so the Coordinator can update the record accurately…"></textarea>
        </div>
      </div>
    </div>

    <!-- Modal Footer -->
    <div class="modal-foot" style="padding:14px 22px; background:#F8FAFC; border-top:1px solid #E2E8F0; display:flex; justify-content:space-between; align-items:center">
      <div style="font-size:12px; color:#64748B">
        Record will be returned to the Department Coordinator for correction.
      </div>
      <div style="display:flex; gap:10px">
        <button type="button" class="btn btn-outline btn-sm" onclick="closeDeanEditDlg()">Cancel</button>
        <button type="submit" class="btn btn-sm" style="background:#F59E0B; color:#fff; font-weight:700; height:34px; padding:0 16px">
          <?= icon('send', 13) ?> Submit Request for Edit
        </button>
      </div>
    </div>
  </form>
</dialog>

<!-- =========================================================================
     MODAL 4: PROOF VIEWER DIALOG
     ========================================================================= -->
<dialog class="modal" id="proofDlg" style="max-width:56rem; width:94vw; padding:0; border-radius:12px; overflow:hidden; border:none; box-shadow:0 25px 50px -12px rgba(0,0,0,0.25)">
  <div class="modal-head" style="padding:16px 20px; background:#fff; border-bottom:1px solid #E2E8F0; display:flex; align-items:center; justify-content:space-between; gap:12px">
    <div style="min-width:0; flex:1">
      <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap">
        <h3 id="pv-title" style="margin:0; font-size:15px; font-weight:700; color:#0F172A; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; max-width:400px">Proof Document</h3>
        <span class="badge badge-info" id="pv-type">PDF</span>
      </div>
      <div class="card-sub" id="pv-meta" style="margin-top:3px; font-size:12px">Faculty Member &middot; Dept</div>
    </div>
    <div style="display:flex; align-items:center; gap:8px; flex-shrink:0">
      <a id="pv-newtab" href="#" target="_blank" rel="noopener" class="btn btn-outline btn-sm" style="height:32px; font-size:12px; display:inline-flex; align-items:center; gap:4px">
        <?= icon('link', 14) ?> Open Tab
      </a>
      <a id="pv-download" href="#" class="btn btn-outline btn-sm" style="height:32px; font-size:12px; display:inline-flex; align-items:center; gap:4px">
        <?= icon('download', 14) ?> Download
      </a>
      <button type="button" class="btn btn-ghost btn-sm" onclick="closeProofViewer()" style="font-size:20px; line-height:1; width:32px; height:32px; padding:0; display:inline-flex; align-items:center; justify-content:center; color:#64748B" title="Close">&times;</button>
    </div>
  </div>
  <div class="modal-body" style="padding:0; background:#F8FAFC; min-height:68vh; position:relative">
    <div id="pv-loader" style="position:absolute; inset:0; display:flex; flex-direction:column; align-items:center; justify-content:center; background:#F8FAFC; z-index:1; gap:10px; color:#64748B">
      <div style="font-size:13px; font-weight:500">Loading proof document…</div>
    </div>
    <iframe id="pv-frame" src="" style="width:100%; height:72vh; border:none; display:block; background:#fff" onload="document.getElementById('pv-loader').style.display='none'"></iframe>
    <div style="padding:10px 16px; background:#F1F5F9; border-top:1px solid #E2E8F0; font-size:12px; color:#64748B; display:flex; align-items:center; justify-content:space-between">
      <span>If preview does not render directly in your browser, use <strong>Open Tab</strong> or <strong>Download</strong> above.</span>
      <button type="button" class="btn btn-outline btn-sm" style="height:26px; font-size:11px; padding:0 8px" onclick="closeProofViewer()">Close</button>
    </div>
  </div>
</dialog>

<script>
const currentRole = <?= json_encode($user['role']) ?>;
const canProcess = <?= json_encode($canProcess) ?>;

// Open Dean / Admin Request Edit dialog
function openDeanEditRequest(type, id, title, who, dept, proofUrl, proofName) {
  document.getElementById('der-type').value = type;
  document.getElementById('der-id').value = id;
  document.getElementById('der-rec-title').textContent = title || 'Record #' + id;
  document.getElementById('der-faculty').textContent = who || 'Faculty Member';
  document.getElementById('der-dept').textContent = dept || 'General';

  const frame = document.getElementById('der-frame');
  const loader = document.getElementById('der-loader');
  const noProof = document.getElementById('der-no-proof');
  const dlBtn = document.getElementById('der-download');
  const tabBtn = document.getElementById('der-newtab');
  const proofFileName = document.getElementById('der-proof-filename');

  if (proofUrl && proofUrl.trim() !== '') {
    if (frame) {
      frame.style.display = 'block';
      frame.src = proofUrl;
    }
    if (noProof) noProof.style.display = 'none';
    if (loader) loader.style.display = 'flex';
    if (dlBtn) {
      dlBtn.style.display = 'inline-flex';
      dlBtn.href = proofUrl + (proofUrl.indexOf('?') >= 0 ? '&download=1' : '?download=1');
    }
    if (tabBtn) {
      tabBtn.style.display = 'inline-flex';
      tabBtn.href = proofUrl;
    }
    if (proofFileName) proofFileName.textContent = proofName || 'Proof Document';
  } else {
    if (frame) {
      frame.style.display = 'none';
      frame.src = '';
    }
    if (noProof) noProof.style.display = 'block';
    if (loader) loader.style.display = 'none';
    if (dlBtn) dlBtn.style.display = 'none';
    if (tabBtn) tabBtn.style.display = 'none';
    if (proofFileName) proofFileName.textContent = 'No direct proof attachment';
  }

  document.getElementById('deanEditDlg').showModal();
}

function closeDeanEditDlg() {
  const dlg = document.getElementById('deanEditDlg');
  const frame = document.getElementById('der-frame');
  if (frame) frame.src = '';
  if (dlg) dlg.close();
}

document.getElementById('deanEditDlg').addEventListener('close', function() {
  const frame = document.getElementById('der-frame');
  if (frame) frame.src = '';
});

// Open HoD Edit Request dialog with auto-populated metadata and proof attachment
function openHodEditRequest(type, id, title, who, dept, year, typeLabel, proofUrl, proofName) {  document.getElementById('her-type').value = type;
  document.getElementById('her-id').value = id;
  document.getElementById('her-title').textContent = title || '(untitled)';
  document.getElementById('her-faculty').textContent = who || 'Faculty Member';
  document.getElementById('her-cat').textContent = typeLabel || type;
  document.getElementById('her-year').textContent = year || '';
  document.getElementById('her-rec-id').textContent = '#' + id;

  const proofRow = document.getElementById('her-proof-row');
  const proofDl = document.getElementById('her-proof-download');
  const proofTab = document.getElementById('her-proof-view');
  const herFrame = document.getElementById('her-frame');
  const herPreview = document.getElementById('her-proof-preview');

  if (proofUrl && proofUrl.trim() !== '') {
    if (proofRow) proofRow.style.display = 'flex';
    if (proofDl) proofDl.href = proofUrl + (proofUrl.indexOf('?') >= 0 ? '&download=1' : '?download=1');
    if (proofTab) proofTab.href = proofUrl;
    if (herFrame) herFrame.src = proofUrl;
    if (herPreview) herPreview.style.display = 'block';
  } else {
    if (proofRow) proofRow.style.display = 'none';
    if (herFrame) herFrame.src = '';
    if (herPreview) herPreview.style.display = 'none';
  }

  document.getElementById('hodEditDlg').showModal();
}

document.getElementById('hodEditDlg').addEventListener('close', function() {
  const frame = document.getElementById('her-frame');
  if (frame) frame.src = '';
});

// Open Dean Decision dialog for Edit Requests
function openDecisionModal(decision, reqId, reqLabel, faculty, title, proofUrl) {
  document.getElementById('dec-action').value = decision === 'approve' ? 'approve_edit_request' : 'reject_edit_request';
  document.getElementById('dec-req-id').value = reqId;
  document.getElementById('dec-req-label').textContent = reqLabel;
  document.getElementById('dec-faculty').textContent = faculty;
  document.getElementById('dec-rec-title').textContent = title;

  const proofRow = document.getElementById('dec-proof-row');
  const proofTab = document.getElementById('dec-proof-tab');
  const proofDl  = document.getElementById('dec-proof-dl');
  const decFrame = document.getElementById('dec-frame');
  const decPreview = document.getElementById('dec-proof-preview');

  if (proofUrl && proofUrl.trim() !== '') {
    if (proofRow) proofRow.style.display = 'flex';
    if (proofTab) proofTab.href = proofUrl;
    if (proofDl) proofDl.href = proofUrl + (proofUrl.indexOf('?') >= 0 ? '&download=1' : '?download=1');
    if (decFrame) decFrame.src = proofUrl;
    if (decPreview) decPreview.style.display = 'block';
  } else {
    if (proofRow) proofRow.style.display = 'none';
    if (decFrame) decFrame.src = '';
    if (decPreview) decPreview.style.display = 'none';
  }
  
  const titleEl = document.getElementById('dec-title');
  const btn = document.getElementById('dec-btn');
  const label = document.getElementById('dec-comment-label');
  const input = document.getElementById('dec-comment');

  if (decision === 'approve') {
    titleEl.textContent = 'Approve Edit Request & Unlock Record';
    label.textContent = 'Instructions / Note for Coordinator (Optional)';
    input.placeholder = 'Add any specific guidance for the Coordinator…';
    btn.textContent = 'Approve & Unlock for Coordinator';
    btn.className = 'btn btn-sm';
    btn.style.cssText = 'background:#047857; color:#fff; font-weight:600';
  } else {
    titleEl.textContent = 'Reject Edit Request';
    label.textContent = 'Rejection Reason for HoD (Required)';
    input.placeholder = 'Explain why this edit request is rejected…';
    btn.textContent = 'Reject Request';
    btn.className = 'btn btn-danger btn-sm';
    btn.style.cssText = '';
  }

  var dlg = document.getElementById('decisionDlg');
  if (dlg && dlg.showModal) {
    dlg.showModal();
  }
}

document.getElementById('decisionDlg').addEventListener('close', function() {
  const frame = document.getElementById('dec-frame');
  if (frame) frame.src = '';
});

// Coordinator / Admin standard review record dialog (Approval Card with embedded proof)
function reviewRecord(type, id, action, title, who, dept, proofUrl, proofName, typeLabel, year) {
  document.getElementById('rv-type').value = type;
  document.getElementById('rv-id').value = id;
  document.getElementById('rv-action').value = action;
  
  const btn = document.getElementById('rv-btn');
  const titleEl = document.getElementById('rv-title');
  const label = document.getElementById('rv-remark-label');
  const typeBadge = document.getElementById('rv-type-badge');
  const metaEl = document.getElementById('rv-meta');
  const frame = document.getElementById('rv-frame');
  const loader = document.getElementById('rv-loader');
  const noProof = document.getElementById('rv-no-proof');
  const dlBtn = document.getElementById('rv-download');
  const tabBtn = document.getElementById('rv-newtab');
  const proofFileName = document.getElementById('rv-proof-filename');

  if (titleEl) titleEl.textContent = title || 'Record #' + id;
  if (typeBadge) typeBadge.textContent = typeLabel || type;
  if (metaEl) {
    let parts = [];
    if (who) parts.push('Faculty: ' + who);
    if (dept) parts.push('Department: ' + dept);
    if (year) parts.push('Academic Year: ' + year);
    metaEl.textContent = parts.join(' · ') || 'Academic Record';
  }

  if (proofUrl && proofUrl.trim() !== '') {
    if (frame) {
      frame.style.display = 'block';
      frame.src = proofUrl;
    }
    if (noProof) noProof.style.display = 'none';
    if (loader) loader.style.display = 'flex';
    if (dlBtn) {
      dlBtn.style.display = 'inline-flex';
      dlBtn.href = proofUrl + (proofUrl.indexOf('?') >= 0 ? '&download=1' : '?download=1');
    }
    if (tabBtn) {
      tabBtn.style.display = 'inline-flex';
      tabBtn.href = proofUrl;
    }
    if (proofFileName) proofFileName.textContent = proofName || 'Proof Document';
  } else {
    if (frame) {
      frame.style.display = 'none';
      frame.src = '';
    }
    if (noProof) noProof.style.display = 'block';
    if (loader) loader.style.display = 'none';
    if (dlBtn) dlBtn.style.display = 'none';
    if (tabBtn) tabBtn.style.display = 'none';
    if (proofFileName) proofFileName.textContent = 'No direct proof attachment';
  }

  if (action === 'reject') {
    title.textContent = 'Reject Record';
    label.textContent = 'Rejection Reason (Optional)';
    btn.textContent = 'Confirm Rejection';
    btn.className = 'btn btn-danger btn-sm';
    btn.style.cssText = 'height:34px; padding:0 16px; font-weight:600';
  } else {
    title.textContent = currentRole === 'Coordinator' ? 'Approve & Save to Database' : 'Approve Record';
    label.textContent = 'Approval Remark / Instructions (Optional)';
    btn.textContent = currentRole === 'Coordinator' ? 'Approve & Save to DB' : 'Approve Record';
    btn.className = 'btn btn-sm';
    btn.style.cssText = 'background:#047857; color:#fff; font-weight:600; height:34px; padding:0 16px';
  }

  var dlg = document.getElementById('reviewDlg');
  if (dlg && dlg.showModal) {
    dlg.showModal();
  }
}

function closeReviewDlg() {
  const dlg = document.getElementById('reviewDlg');
  const frame = document.getElementById('rv-frame');
  if (frame) frame.src = '';
  if (dlg) dlg.close();
}

document.getElementById('reviewDlg').addEventListener('close', function() {
  const frame = document.getElementById('rv-frame');
  if (frame) frame.src = '';
});

// Inline expandable Approval Card toggle
function toggleApprovalCard(trigger, id, type) {
  if (typeof trigger === 'number' || (typeof trigger === 'string' && isFinite(trigger))) {
    id = Number(trigger);
    trigger = null;
  }

  let row = null;
  let btnText = null;
  let iframe = null;

  if (trigger && typeof trigger === 'object' && trigger.nodeType) {
    if (trigger.closest('tr.app-card-row')) {
      row = trigger.closest('tr.app-card-row');
      const prevTr = row.previousElementSibling;
      if (prevTr) {
        btnText = prevTr.querySelector('.app-card-btn-text');
      }
    } else {
      const tr = trigger.closest('tr');
      if (tr && tr.nextElementSibling && tr.nextElementSibling.classList.contains('app-card-row')) {
        row = tr.nextElementSibling;
      }
      btnText = trigger.querySelector('.app-card-btn-text');
    }
  }

  if (!row && id) {
    if (type) {
      row = document.querySelector('tr.app-card-row[data-card-key="' + type + '-' + id + '"]');
    }
    if (!row) {
      row = document.getElementById('app-card-row-' + id);
    }
  }
  if (!row) return;

  if (!btnText && id) {
    btnText = document.getElementById('app-card-btn-text-' + id);
  }
  iframe = row.querySelector('iframe') || (id ? document.getElementById('app-card-iframe-' + id) : null);

  if (row.style.display === 'none' || row.style.display === '') {
    row.style.display = 'table-row';
    if (btnText) btnText.textContent = 'Close Card';
    if (iframe && (!iframe.src || iframe.src === 'about:blank' || iframe.src === window.location.href) && iframe.getAttribute('data-src')) {
      iframe.src = iframe.getAttribute('data-src');
    }
  } else {
    row.style.display = 'none';
    if (btnText) btnText.textContent = 'Approval Card';
    if (iframe) iframe.src = '';
  }
}

// HoD acknowledge review of resubmitted record
function acknowledgeReview(type, id) {
  if (!confirm('Acknowledge review for this corrected record and confirm as Approved in the database?')) return;
  var form = document.createElement('form');
  form.method = 'POST';
  form.innerHTML = '<input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">' +
                   '<input type="hidden" name="review_action" value="acknowledge_review">' +
                   '<input type="hidden" name="record_type" value="' + type + '">' +
                   '<input type="hidden" name="record_id" value="' + id + '">';
  document.body.appendChild(form);
  form.submit();
}

function approveAll(ev, dept, n) {
  ev.preventDefault();
  ev.stopPropagation();
  let msg = 'Approve all ' + n + ' pending record' + (n === 1 ? '' : 's') + ' in ' + dept + ' directly into the database?';
  if (!confirm(msg)) return;
  document.getElementById('bulk-dept').value = dept;
  document.getElementById('bulkForm').submit();
}

// Proof Viewer functions
function openProofViewer(url, title, who, dept, typeLabel) {
  if (!url || url.indexOf('upload.php') !== -1) return;
  document.getElementById('pv-title').textContent = title || 'Proof Attachment';
  document.getElementById('pv-type').textContent = typeLabel || 'Document';
  var metaParts = [];
  if (who) metaParts.push(who);
  if (dept) metaParts.push('Dept: ' + dept);
  document.getElementById('pv-meta').textContent = metaParts.join(' · ') || 'Proof Document';

  document.getElementById('pv-newtab').href = url;
  document.getElementById('pv-download').href = url + (url.indexOf('?') >= 0 ? '&download=1' : '?download=1');

  var loader = document.getElementById('pv-loader');
  if (loader) {
    loader.style.display = 'flex';
  }

  var frame = document.getElementById('pv-frame');
  frame.src = url;

  var dlg = document.getElementById('proofDlg');
  if (dlg) {
    if (typeof dlg.showModal === 'function') {
      dlg.showModal();
    } else {
      dlg.setAttribute('open', '');
    }
  }

  // Safety fallback if iframe load event doesn't fire for PDF plugins
  setTimeout(function() {
    if (loader) loader.style.display = 'none';
  }, 1500);
}

function closeProofViewer() {
  var dlg = document.getElementById('proofDlg');
  var frame = document.getElementById('pv-frame');
  if (frame) frame.src = '';
  if (dlg) {
    if (typeof dlg.close === 'function') {
      dlg.close();
    } else {
      dlg.removeAttribute('open');
    }
  }
}

['proofDlg', 'reviewDlg', 'decisionDlg', 'hodEditDlg'].forEach(function(id) {
  var d = document.getElementById(id);
  if (d) {
    d.addEventListener('click', function(e) {
      var rect = this.getBoundingClientRect();
      if (e.clientX < rect.left || e.clientX > rect.right || e.clientY < rect.top || e.clientY > rect.bottom) {
        if (id === 'proofDlg') {
          closeProofViewer();
        } else {
          this.close();
        }
      }
    });
  }
});

var proofDlgEl = document.getElementById('proofDlg');
if (proofDlgEl) {
  proofDlgEl.addEventListener('close', function() {
    var frame = document.getElementById('pv-frame');
    if (frame) frame.src = '';
  });
}

// Department accordion logic with Expand/Collapse All and session persistence
(function() {
  var groups = Array.prototype.slice.call(document.querySelectorAll('.dept-group'));
  var toggleBtn = document.getElementById('deptToggle');
  var toggleText = document.getElementById('deptToggleText');
  var toggleIcon = document.getElementById('deptToggleIcon');
  if (!groups.length) return;

  var KEY = 'atts.approvals.open_depts';

  try {
    var saved = sessionStorage.getItem(KEY);
    if (saved !== null) {
      var openList = JSON.parse(saved);
      groups.forEach(function(g) {
        var key = g.getAttribute('data-dept-key');
        g.open = openList.indexOf(key) !== -1;
      });
    }
  } catch (e) {}

  function saveState() {
    try {
      var openList = groups.filter(function(g) { return g.open; })
                           .map(function(g) { return g.getAttribute('data-dept-key'); });
      sessionStorage.setItem(KEY, JSON.stringify(openList));
    } catch (e) {}
  }

  function updateToggleState() {
    var anyOpen = groups.some(function(g) { return g.open; });
    if (toggleText) {
      toggleText.textContent = anyOpen ? 'Collapse all' : 'Expand all';
    }
    if (toggleIcon) {
      toggleIcon.style.transform = anyOpen ? 'rotate(180deg)' : 'rotate(0deg)';
    }
    saveState();
  }

  groups.forEach(function(g) {
    g.addEventListener('toggle', updateToggleState);
  });

  if (toggleBtn) {
    toggleBtn.addEventListener('click', function() {
      var anyOpen = groups.some(function(g) { return g.open; });
      groups.forEach(function(g) {
        g.open = !anyOpen;
      });
      updateToggleState();
    });
  }

  updateToggleState();
})();
</script>

<?php require __DIR__ . '/inc/footer.php'; ?>
