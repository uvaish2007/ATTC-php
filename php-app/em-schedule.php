<?php
require_once __DIR__ . '/inc/auth.php';
require_once __DIR__ . '/models/Target.php';
require_once __DIR__ . '/models/ExecutiveMeeting.php';

// Only Admin may access this page
$user = require_role(['Admin']);

// Active operating academic year — resolved server-side from centralized engine
$activeYear = active_academic_year();
$isLocked   = academic_year_is_locked($activeYear);
$lockInfo   = academic_year_lock_info($activeYear);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    // Server determines the active Academic Year — do not trust client input
    $year   = active_academic_year();
    $action = (string) input('action');

    if ($action === 'create_em') {
        $start = (string) input('start_date');
        $end   = (string) input('end_date');
        [$ok, $msg] = em_schedule_create_next($year, $start, $end, (int) $user['id']);
        flash($ok ? 'success' : 'error', $msg);
        redirect('/em-schedule.php');
    } elseif ($action === 'update_em') {
        $meetingNum = (int) input('meeting_number');
        $start      = (string) input('start_date');
        $end        = (string) input('end_date');
        [$ok, $msg] = em_schedule_update($year, $meetingNum, $start, $end, (int) $user['id']);
        flash($ok ? 'success' : 'error', $msg);
        redirect('/em-schedule.php');
    } elseif ($action === 'complete_em') {
        $meetingNum = (int) input('meeting_number');
        [$ok, $msg] = em_schedule_complete($year, $meetingNum, (int) $user['id']);
        flash($ok ? 'success' : 'error', $msg);
        redirect('/em-schedule.php');
    } else {
        // Fallback for legacy form submissions
        $saveTarget = (string) input('save_target', 'all');
        $em1Start   = (string) input('em1_start');
        $em1End     = (string) input('em1_end');
        $em2Start   = (string) input('em2_start');
        $em2End     = (string) input('em2_end');

        [$ok, $msg] = em_schedule_save(
            $year,
            $em1Start, $em1End,
            $em2Start, $em2End,
            (int) $user['id'],
            $saveTarget
        );
        flash($ok ? 'success' : 'error', $msg);
        redirect('/em-schedule.php');
    }
}

$emStatus   = em_status($activeYear);
$emSchedule = $emStatus['schedule'];
$emSpan     = em_academic_year_span($activeYear);

$scheduledMeetings = $emStatus['meetings'] ?? [];
$scheduledCount    = count($scheduledMeetings);
$lastScheduledNum  = $scheduledCount > 0 ? max(array_keys($scheduledMeetings)) : 0;
$lastMeeting       = $lastScheduledNum > 0 ? $scheduledMeetings[$lastScheduledNum] : null;

$canCreateNext  = ($scheduledCount === 0) || ($lastMeeting && !empty($lastMeeting['completed']) && $scheduledCount < EM_MAX_MEETINGS);
$nextMeetingNum = $scheduledCount + 1;

$fmtDate = fn(?string $d): string => $d ? date('d M Y', strtotime($d)) : '—';

$pageTitle  = 'EM Schedule Manager';
$breadcrumb = 'EM Schedule Manager';

require __DIR__ . '/inc/header.php';
?>

<div class="page-head">
  <div>
    <h1>EM Schedule Manager</h1>
    <div class="sub">Executive Meetings are created sequentially (one by one, up to 24 per year). Completed meetings are frozen and locked from editing.</div>
  </div>
</div>

<!-- Active Academic Year Banner -->
<div class="card mb-4" id="academicYearBanner">
  <div class="card-body" style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:16px; padding:18px 24px;">
    <div style="display:flex; align-items:center; gap:14px;">
      <div style="width:42px; height:42px; border-radius:var(--r-md); background:var(--navy-50); color:var(--navy-700); display:grid; place-items:center;">
        <?= icon('calendar', 22) ?>
      </div>
      <div>
        <div style="font-size:11.5px; font-weight:700; text-transform:uppercase; letter-spacing:0.06em; color:var(--ink-faint);">
          Active Academic Year
        </div>
        <div style="font-size:20px; font-weight:700; color:var(--ink); letter-spacing:-0.02em;" id="activeYearLabel">
          <?= e($activeYear) ?>
        </div>
      </div>
    </div>
    <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
      <span class="ay-pill <?= $isLocked ? 'locked' : 'active' ?>" style="font-size:12.5px; padding:6px 14px; font-weight:600;" id="yearLockStatus">
        <?= icon($isLocked ? 'lock' : 'shield', 13) ?>
        <?= $isLocked ? 'Locked by Admin' : 'Controlled by Admin' ?>
      </span>
      <span class="ay-pill <?= $scheduledCount > 0 ? 'active' : 'term' ?>" style="font-size:12.5px; padding:6px 14px; font-weight:600;">
        <?= icon('calendar', 13) ?> <?= $scheduledCount ?> / <?= EM_MAX_MEETINGS ?> Scheduled
      </span>
      <?php if ($emStatus['configured']): ?>
        <span class="ay-pill <?= e($emStatus['current'] ? 'active' : 'locked') ?>" style="font-size:12.5px; padding:6px 14px; font-weight:600;">
          <?= icon('clock', 13) ?> <?= e($emStatus['label']) ?>
        </span>
      <?php endif; ?>
    </div>
  </div>
</div>

<?php if ($emStatus['configured']): ?>
  <div class="em-sched-info mb-4" style="padding:12px 18px; border:1px solid var(--hairline); border-radius:var(--radius); background:var(--surface); font-size:12.5px; color:var(--ink-muted); display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px;">
    <div>
      <?= icon('info', 14) ?>
      <strong>Schedule Status:</strong> <?= e($emStatus['detail']) ?>
    </div>
    <?php if (!empty($emSchedule['updated_at'])): ?>
      <div style="font-size:12px; color:var(--ink-faint);">
        Last saved <?= e($fmtDate($emSchedule['updated_at'])) ?>
        <?php if (!empty($emSchedule['updated_by_name'])): ?>by <?= e($emSchedule['updated_by_name']) ?><?php endif; ?>
      </div>
    <?php endif; ?>
  </div>
<?php endif; ?>

<!-- Sequential Executive Meetings List -->
<div style="display:flex; flex-direction:column; gap:20px; margin-bottom:24px;">

  <?php if ($scheduledCount === 0): ?>
    <div class="card p-4" style="text-align:center; background:var(--surface);">
      <div style="color:var(--ink-muted); font-size:14px; margin-bottom:6px;">No Executive Meetings have been scheduled for <?= e($activeYear) ?> yet.</div>
      <div style="color:var(--ink-faint); font-size:13px;">Create Executive Meeting 1 below to begin the schedule.</div>
    </div>
  <?php endif; ?>

  <?php foreach ($scheduledMeetings as $num => $m): ?>
    <?php $isFrozen = !empty($m['completed']); ?>
    <div class="card em-card" id="cardEM<?= $num ?>" style="border:1px solid <?= $isFrozen ? 'var(--hairline)' : 'var(--blue-300)' ?>; background:<?= $isFrozen ? '#FAFAFA' : '#FFFFFF' ?>;">

      <?php if ($isFrozen): ?>
        <!-- Completed & Frozen Meeting (Read-only) -->
        <div class="card-head" style="border-bottom:1px solid var(--hairline); padding:16px 24px;">
          <div>
            <div style="display:flex; align-items:center; gap:8px;">
              <h2 class="card-title" style="margin:0; font-size:16px;">EXECUTIVE MEETING <?= $num ?> (<?= e($m['name']) ?>)</h2>
              <span class="ay-pill locked" style="font-size:11px; padding:3px 10px;">
                <?= icon('lock', 11) ?> Freezed / Completed
              </span>
            </div>
            <div class="card-sub" style="margin-top:4px;">
              Completed on <?= e($fmtDate($emSchedule['em' . $num . '_completed_at'] ?? $m['end'])) ?> &bull; Non-editable
            </div>
          </div>
        </div>

        <div class="card-body" style="padding:18px 24px;">
          <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(240px, 1fr)); gap:18px;">
            <div class="field">
              <label style="font-size:13px; font-weight:600; color:var(--ink-muted); margin-bottom:6px; display:block;">
                Start Date
              </label>
              <input type="text" class="input" value="<?= e($m['start']) ?>" disabled
                     style="width:100%; height:40px; background:var(--surface); color:var(--ink-muted); cursor:not-allowed;">
            </div>
            <div class="field">
              <label style="font-size:13px; font-weight:600; color:var(--ink-muted); margin-bottom:6px; display:block;">
                End Date (Closed)
              </label>
              <input type="text" class="input" value="<?= e($m['end']) ?>" disabled
                     style="width:100%; height:40px; background:var(--surface); color:var(--ink-muted); cursor:not-allowed;">
            </div>
          </div>
          <div style="margin-top:12px; font-size:12px; color:var(--ink-faint); display:flex; align-items:center; gap:6px;">
            <?= icon('check-circle', 14) ?> This meeting is finalized and frozen. Associated records are locked from faculty editing.
          </div>
        </div>

      <?php else: ?>
        <!-- Active / In-Progress Meeting (Editable & Completable) -->
        <form method="post" action="<?= e(url('em-schedule.php')) ?>" novalidate>
          <?= csrf_field() ?>
          <input type="hidden" name="meeting_number" value="<?= $num ?>">

          <div class="card-head" style="border-bottom:1px solid var(--hairline); padding:16px 24px; background:#F8FAFC;">
            <div>
              <div style="display:flex; align-items:center; gap:8px;">
                <h2 class="card-title" style="margin:0; font-size:16px; color:var(--blue-800);">EXECUTIVE MEETING <?= $num ?> (<?= e($m['name']) ?>)</h2>
                <span class="ay-pill active" style="font-size:11px; padding:3px 10px;">
                  <?= icon('clock', 11) ?> In Progress / Editable
                </span>
              </div>
              <div class="card-sub" style="margin-top:4px;">
                Currently active schedule &bull; Complete this meeting when finished to lock it and unlock EM<?= $num + 1 ?>
              </div>
            </div>
          </div>

          <div class="card-body" style="padding:18px 24px;">
            <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(240px, 1fr)); gap:18px;">
              <div class="field">
                <label for="em_start_<?= $num ?>" style="font-size:13px; font-weight:600; color:var(--ink); margin-bottom:6px; display:block;">
                  Start Date <span class="req" style="color:var(--orange-600)">*</span>
                </label>
                <input type="date" class="input" id="em_start_<?= $num ?>" name="start_date"
                       value="<?= e($m['start']) ?>" required
                       style="width:100%; height:40px;">
              </div>
              <div class="field">
                <label for="em_end_<?= $num ?>" style="font-size:13px; font-weight:600; color:var(--ink); margin-bottom:6px; display:block;">
                  End Date <span class="req" style="color:var(--orange-600)">*</span>
                </label>
                <input type="date" class="input" id="em_end_<?= $num ?>" name="end_date"
                       value="<?= e($m['end']) ?>" required
                       style="width:100%; height:40px;">
              </div>
            </div>
          </div>

          <div class="card-foot" style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px; padding:14px 24px; border-top:1px solid var(--hairline); background:var(--navy-50);">
            <div>
              <button type="submit" name="action" value="update_em" class="btn btn-primary btn-sm" style="height:38px; padding:0 16px; font-weight:600;">
                <?= icon('save', 14) ?> Update EM<?= $num ?> Dates
              </button>
            </div>
            <div>
              <button type="submit" name="action" value="complete_em" class="btn btn-sm"
                      onclick="return confirm('Are you sure you want to mark EM<?= $num ?> as completed and freeze it?\n\nOnce frozen:\n1. EM<?= $num ?> dates become non-editable.\n2. EM<?= $num + 1 ?> can be created.\n3. Records within this EM window will be locked.');"
                      style="height:38px; padding:0 16px; font-weight:600; color:#991B1B; background:#FEE2E2; border:1px solid #FCA5A5;">
                <?= icon('lock', 14) ?> Mark EM<?= $num ?> as Completed &amp; Freeze
              </button>
            </div>
          </div>
        </form>
      <?php endif; ?>

    </div>
  <?php endforeach; ?>

  <!-- Next Meeting Creation Card or Locked Notice -->
  <?php if ($canCreateNext && $nextMeetingNum <= EM_MAX_MEETINGS): ?>
    <?php
      $minStartDate = null;
      if ($scheduledCount > 0 && !empty($scheduledMeetings[$scheduledCount]['end'])) {
          $minStartDate = date('Y-m-d', strtotime($scheduledMeetings[$scheduledCount]['end'] . ' +1 day'));
      } elseif ($emSpan) {
          $minStartDate = $emSpan['from'];
      }
    ?>
    <div class="card" style="border:2px dashed var(--blue-400); background:#F8FAFC;">
      <form method="post" action="<?= e(url('em-schedule.php')) ?>" novalidate>
        <?= csrf_field() ?>

        <div class="card-head" style="border-bottom:1px solid var(--hairline); padding:16px 24px;">
          <div>
            <div style="display:flex; align-items:center; gap:8px;">
              <h2 class="card-title" style="margin:0; font-size:16px; color:var(--blue-900);">
                SCHEDULE EXECUTIVE MEETING <?= $nextMeetingNum ?> (EM<?= $nextMeetingNum ?>)
              </h2>
              <span class="ay-pill newer" style="font-size:11px; padding:3px 10px;">
                Next Step
              </span>
            </div>
            <div class="card-sub" style="margin-top:4px;">
              <?= $scheduledCount === 0
                ? "Configure dates for the first Executive Meeting in " . e($activeYear) . "."
                : "EM{$scheduledCount} is completed and frozen. Now configure the date range for EM{$nextMeetingNum}." ?>
            </div>
          </div>
        </div>

        <div class="card-body" style="padding:18px 24px;">
          <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(240px, 1fr)); gap:18px;">
            <div class="field">
              <label for="new_em_start" style="font-size:13px; font-weight:600; color:var(--ink); margin-bottom:6px; display:block;">
                Start Date <span class="req" style="color:var(--orange-600)">*</span>
              </label>
              <input type="date" class="input" id="new_em_start" name="start_date"
                     <?= $minStartDate ? 'min="' . e($minStartDate) . '"' : '' ?>
                     required style="width:100%; height:40px;">
              <?php if ($minStartDate): ?>
                <div style="font-size:11px; color:var(--ink-faint); margin-top:4px;">
                  Must be on or after <?= e(date('d M Y', strtotime($minStartDate))) ?>
                </div>
              <?php endif; ?>
            </div>
            <div class="field">
              <label for="new_em_end" style="font-size:13px; font-weight:600; color:var(--ink); margin-bottom:6px; display:block;">
                End Date <span class="req" style="color:var(--orange-600)">*</span>
              </label>
              <input type="date" class="input" id="new_em_end" name="end_date"
                     <?= $minStartDate ? 'min="' . e($minStartDate) . '"' : '' ?>
                     required style="width:100%; height:40px;">
              <?php if ($emSpan): ?>
                <div style="font-size:11px; color:var(--ink-faint); margin-top:4px;">
                  Within <?= e($activeYear) ?> (by <?= e(date('d M Y', strtotime($emSpan['to']))) ?>)
                </div>
              <?php endif; ?>
            </div>
          </div>
        </div>

        <div class="card-foot" style="display:flex; justify-content:space-between; align-items:center; padding:14px 24px; border-top:1px solid var(--hairline); background:var(--navy-50);">
          <span style="font-size:12px; color:var(--ink-faint);">
            EMs are created one by one up to <?= EM_MAX_MEETINGS ?> per year.
          </span>
          <button type="submit" name="action" value="create_em" class="btn btn-primary" style="height:38px; padding:0 18px; font-weight:600;">
            <?= icon('plus', 14) ?> Create EM<?= $nextMeetingNum ?> Schedule
          </button>
        </div>
      </form>
    </div>

  <?php elseif ($scheduledCount > 0 && !$canCreateNext && $nextMeetingNum <= EM_MAX_MEETINGS): ?>
    <div class="card p-4" style="background:#F8FAFC; border:1px solid var(--hairline); border-left:4px solid var(--blue-500); display:flex; align-items:center; gap:14px;">
      <div style="color:var(--blue-600);"><?= icon('info', 24) ?></div>
      <div>
        <div style="font-weight:700; color:var(--ink); font-size:14px;">
          Executive Meeting <?= $nextMeetingNum ?> (EM<?= $nextMeetingNum ?>) is locked
        </div>
        <div style="font-size:13px; color:var(--ink-muted); margin-top:2px;">
          Executive Meeting <?= $scheduledCount ?> is currently active. Once EM<?= $scheduledCount ?> is completed and marked as frozen, the form to schedule EM<?= $nextMeetingNum ?> will unlock automatically.
        </div>
      </div>
    </div>

  <?php elseif ($scheduledCount >= EM_MAX_MEETINGS): ?>
    <div class="card p-4" style="background:#ECFDF5; border:1px solid #A7F3D0; text-align:center;">
      <div style="font-weight:700; color:#065F46; font-size:14px;">
        All <?= EM_MAX_MEETINGS ?> Executive Meetings for Academic Year <?= e($activeYear) ?> have been scheduled.
      </div>
    </div>
  <?php endif; ?>

</div>

<?php require __DIR__ . '/inc/footer.php'; ?>
