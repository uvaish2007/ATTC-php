<?php
require_once __DIR__ . '/../inc/db.php';
require_once __DIR__ . '/Setting.php';
require_once __DIR__ . '/Target.php';   

const EM_MAX_MEETINGS = 24;

const EM_MEETINGS = [
    'em1' => 'EM1',   'em2' => 'EM2',   'em3' => 'EM3',   'em4' => 'EM4',
    'em5' => 'EM5',   'em6' => 'EM6',   'em7' => 'EM7',   'em8' => 'EM8',
    'em9' => 'EM9',   'em10' => 'EM10', 'em11' => 'EM11', 'em12' => 'EM12',
    'em13' => 'EM13', 'em14' => 'EM14', 'em15' => 'EM15', 'em16' => 'EM16',
    'em17' => 'EM17', 'em18' => 'EM18', 'em19' => 'EM19', 'em20' => 'EM20',
    'em21' => 'EM21', 'em22' => 'EM22', 'em23' => 'EM23', 'em24' => 'EM24',
];

/* States a year's schedule can be in at a given moment. */
const EM_STATE_NOT_CONFIGURED = 'NOT_CONFIGURED';
const EM_STATE_BEFORE_EM1     = 'BEFORE_EM1';
const EM_STATE_EM1_ACTIVE     = 'EM1_ACTIVE';
const EM_STATE_BETWEEN        = 'BETWEEN_EM1_EM2';   
const EM_STATE_EM2_ACTIVE     = 'EM2_ACTIVE';
const EM_STATE_EM2_ENDED      = 'EM2_ENDED';

const EM_NOT_CONFIGURED_MESSAGE = 'Executive Meeting schedule is not configured for the active Academic Year.';

const EM1_LOCKED_MESSAGE = 'EM1 is locked. Changes are no longer permitted.';

function em_schedule_setting_key(string $year): string
{
    return 'em_schedule_' . $year;
}

function em_academic_year_span(string $year): ?array
{
    if (!preg_match('/^(\d{4})-\d{2}$/', $year, $m)) {
        return null;
    }
    $start = (int) $m[1];
    return ['from' => sprintf('%04d-06-01', $start), 'to' => sprintf('%04d-05-31', $start + 1)];
}

function &em_schedule_cache(): array
{
    static $cache = [];
    return $cache;
}

function em_parse_date(?string $value): ?string
{
    $value = trim((string) $value);
    if ($value === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
        return null;
    }
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    return ($d && $d->format('Y-m-d') === $value) ? $value : null;
}

function em_scheduled_meetings(?string $year = null): array
{
    $schedule = em_schedule_for_year($year);
    if (!$schedule) {
        return [];
    }
    $res = [];
    for ($i = 1; $i <= EM_MAX_MEETINGS; $i++) {
        $key = 'em' . $i;
        if (!empty($schedule[$key . '_start']) && !empty($schedule[$key . '_end'])) {
            $res[$key] = EM_MEETINGS[$key] ?? ('EM' . $i);
        }
    }
    return $res;
}

function em_count_scheduled_meetings(?string $year = null): int
{
    return count(em_scheduled_meetings($year));
}

function em_schedule_for_year(?string $year = null): ?array
{
    $year = $year ?: active_academic_year();

    $cache = &em_schedule_cache();
    if (array_key_exists($year, $cache)) {
        return $cache[$year];
    }

    $raw  = setting_get(em_schedule_setting_key($year));
    $data = $raw ? json_decode($raw, true) : null;
    if (!is_array($data)) {
        return $cache[$year] = null;
    }

    $dates = [];
    $hasAny = false;
    for ($i = 1; $i <= EM_MAX_MEETINGS; $i++) {
        $k = 'em' . $i;
        $s = em_parse_date($data[$k . '_start'] ?? null);
        $e = em_parse_date($data[$k . '_end'] ?? null);
        if ($s !== null && $e !== null) {
            $dates[$k . '_start'] = $s;
            $dates[$k . '_end']   = $e;
            $dates[$k . '_completed'] = !empty($data[$k . '_completed']);
            if (!empty($data[$k . '_completed_at'])) {
                $dates[$k . '_completed_at'] = $data[$k . '_completed_at'];
            }
            if (!empty($data[$k . '_completed_by'])) {
                $dates[$k . '_completed_by'] = (int) $data[$k . '_completed_by'];
            }
            $hasAny = true;
        } else {
            $dates[$k . '_start'] = null;
            $dates[$k . '_end']   = null;
            $dates[$k . '_completed'] = false;
        }
    }
    if (!$hasAny) {
        return $cache[$year] = null;
    }

    $meta = ['updated_by' => null, 'updated_by_name' => null, 'updated_at' => null];
    try {
        $stmt = db()->prepare(
            'SELECT s.updated_by, s.updated_at, u.name
               FROM app_settings s LEFT JOIN users u ON u.id = s.updated_by
              WHERE s.name = ?'
        );
        $stmt->execute([em_schedule_setting_key($year)]);
        if ($row = $stmt->fetch()) {
            $meta = [
                'updated_by'      => $row['updated_by'] !== null ? (int) $row['updated_by'] : null,
                'updated_by_name' => $row['name'],
                'updated_at'      => $row['updated_at'],
            ];
        }
    } catch (\PDOException $e) {
    }

    return $cache[$year] = array_merge(['year' => $year], $dates, $meta);
}

function em_validate_single_meeting(string $year, int $meetingNum, ?string $start, ?string $end, array $existingSchedule = []): array
{
    $errors = [];
    if (!is_valid_academic_year($year)) {
        $errors[] = 'Please choose a valid academic year.';
    }
    if ($meetingNum < 1 || $meetingNum > EM_MAX_MEETINGS) {
        $errors[] = 'Meeting number must be between 1 and ' . EM_MAX_MEETINGS . '.';
    }

    $s = em_parse_date($start);
    $e = em_parse_date($end);
    if (!$s) {
        $errors[] = "EM{$meetingNum} start date is required and must be a valid date (YYYY-MM-DD).";
    }
    if (!$e) {
        $errors[] = "EM{$meetingNum} end date is required and must be a valid date (YYYY-MM-DD).";
    }

    if ($s && $e) {
        if ($s > $e) {
            $errors[] = "EM{$meetingNum} end date cannot be before EM{$meetingNum} start date.";
        }

        if ($meetingNum > 1) {
            $prevKey = 'em' . ($meetingNum - 1);
            $prevEnd = $existingSchedule[$prevKey . '_end'] ?? null;
            if (!$prevEnd) {
                $errors[] = "EM" . ($meetingNum - 1) . " must be scheduled before EM{$meetingNum}.";
            } elseif ($s <= $prevEnd) {
                $errors[] = "EM{$meetingNum} cannot start before or on EM" . ($meetingNum - 1) . " end date (" . date('d-m-Y', strtotime($prevEnd)) . ") — choose a start date after that.";
            }
        }

        $span = em_academic_year_span($year);
        if ($span) {
            if ($s < $span['from'] || $s > $span['to']) {
                $errors[] = "EM{$meetingNum} start date must fall within academic year {$year} (" . date('d-m-Y', strtotime($span['from'])) . " to " . date('d-m-Y', strtotime($span['to'])) . ").";
            }
            if ($e < $span['from'] || $e > $span['to']) {
                $errors[] = "EM{$meetingNum} end date must fall within academic year {$year} (" . date('d-m-Y', strtotime($span['from'])) . " to " . date('d-m-Y', strtotime($span['to'])) . ").";
            }
        }
    }

    return [empty($errors), $errors, ['start' => $s, 'end' => $e]];
}

function em_schedule_validate(string $year, ?string $em1Start, ?string $em1End, ?string $em2Start = null, ?string $em2End = null): array
{
    $errors = [];

    if (!is_valid_academic_year($year)) {
        $errors[] = 'Please choose a valid academic year.';
    }

    $labels = [
        'em1_start' => 'EM1 start date', 'em1_end' => 'EM1 end date',
        'em2_start' => 'EM2 start date', 'em2_end' => 'EM2 end date',
    ];
    $given = ['em1_start' => $em1Start, 'em1_end' => $em1End, 'em2_start' => $em2Start, 'em2_end' => $em2End];
    $clean = [];

    foreach ($given as $key => $value) {
        $trimmed = trim((string) $value);
        if ($trimmed !== '') {
            $d = em_parse_date($trimmed);
            if ($d === null) {
                $errors[] = $labels[$key] . ' is not a valid date.';
            } else {
                $clean[$key] = $d;
            }
        }
    }

    $hasEm1Start = trim((string) $em1Start) !== '';
    $hasEm1End   = trim((string) $em1End) !== '';
    if ($hasEm1Start && !$hasEm1End) {
        $errors[] = 'EM1 end date is required.';
    } elseif (!$hasEm1Start && $hasEm1End) {
        $errors[] = 'EM1 start date is required.';
    }

    $hasEm2Start = trim((string) $em2Start) !== '';
    $hasEm2End   = trim((string) $em2End) !== '';
    if ($hasEm2Start && !$hasEm2End) {
        $errors[] = 'EM2 end date is required.';
    } elseif (!$hasEm2Start && $hasEm2End) {
        $errors[] = 'EM2 start date is required.';
    }

    // If completely empty, at least one meeting range must be provided
    if (!$hasEm1Start && !$hasEm1End && !$hasEm2Start && !$hasEm2End) {
        $errors[] = 'Please provide the Executive Meeting schedule dates.';
    }

    // Range checks: start must not be after end
    if (isset($clean['em1_start'], $clean['em1_end'])) {
        if ($clean['em1_start'] > $clean['em1_end']) {
            $errors[] = 'EM1 end date cannot be before EM1 start date.';
        }
    }
    if (isset($clean['em2_start'], $clean['em2_end'])) {
        if ($clean['em2_start'] > $clean['em2_end']) {
            $errors[] = 'EM2 end date cannot be before EM2 start date.';
        }
    }

    // Sequence check: EM2 cannot start before or on EM1 end date
    if (isset($clean['em1_end'], $clean['em2_start'])) {
        if ($clean['em2_start'] <= $clean['em1_end']) {
            $errors[] = 'EM2 cannot start before EM1 ends — choose an EM2 start date after '
                . date('d-m-Y', strtotime($clean['em1_end'])) . '.';
        }
    }

    // Span check: all provided dates must fall within academic year span
    $span = em_academic_year_span($year);
    if ($span) {
        foreach ($clean as $key => $d) {
            if ($d < $span['from'] || $d > $span['to']) {
                $errors[] = $labels[$key] . ' must fall within academic year ' . $year . ' ('
                    . date('d-m-Y', strtotime($span['from'])) . ' to '
                    . date('d-m-Y', strtotime($span['to'])) . ').';
            }
        }
    }

    return [empty($errors), $errors, $clean];
}

function em_schedule_create_next(string $year, string $start, string $end, int $adminId): array
{
    $year = trim($year);
    $existing = em_schedule_for_year($year) ?: [];

    // Find the next meeting number
    $nextNum = 1;
    for ($i = 1; $i <= EM_MAX_MEETINGS; $i++) {
        if (!empty($existing['em' . $i . '_start']) && !empty($existing['em' . $i . '_end'])) {
            $nextNum = $i + 1;
        } else {
            break;
        }
    }

    if ($nextNum > EM_MAX_MEETINGS) {
        return [false, 'Maximum of ' . EM_MAX_MEETINGS . ' Executive Meetings per academic year has already been reached.'];
    }

    if ($nextNum > 1) {
        $prevNum = $nextNum - 1;
        $prevCompleted = !empty($existing['em' . $prevNum . '_completed']);
        if (!$prevCompleted) {
            return [false, "Executive Meeting {$prevNum} (EM{$prevNum}) is not yet completed. It must be completed and frozen before EM{$nextNum} can be created."];
        }
    }

    [$ok, $errors, $clean] = em_validate_single_meeting($year, $nextNum, $start, $end, $existing);
    if (!$ok) {
        return [false, implode(' ', $errors)];
    }

    // Retain existing meetings
    $dataToStore = [];
    for ($i = 1; $i < $nextNum; $i++) {
        $k = 'em' . $i;
        if (!empty($existing[$k . '_start'])) {
            $dataToStore[$k . '_start'] = $existing[$k . '_start'];
            $dataToStore[$k . '_end']   = $existing[$k . '_end'];
            $dataToStore[$k . '_completed'] = !empty($existing[$k . '_completed']);
            if (!empty($existing[$k . '_completed_at'])) {
                $dataToStore[$k . '_completed_at'] = $existing[$k . '_completed_at'];
            }
            if (!empty($existing[$k . '_completed_by'])) {
                $dataToStore[$k . '_completed_by'] = $existing[$k . '_completed_by'];
            }
        }
    }

    // Add new meeting
    $newKey = 'em' . $nextNum;
    $dataToStore[$newKey . '_start'] = $clean['start'];
    $dataToStore[$newKey . '_end']   = $clean['end'];
    $dataToStore[$newKey . '_completed'] = false;

    setting_set(em_schedule_setting_key($year), json_encode($dataToStore), $adminId);

    $cache = &em_schedule_cache();
    unset($cache[$year]);
    if (function_exists('setting_clear_cache')) {
        setting_clear_cache(em_schedule_setting_key($year));
    }

    return [true, "Executive Meeting {$nextNum} (EM{$nextNum}) scheduled successfully for {$year}."];
}

function em_schedule_update(string $year, int $meetingNum, string $start, string $end, int $adminId): array
{
    $year = trim($year);
    $existing = em_schedule_for_year($year);
    if (!$existing || empty($existing['em' . $meetingNum . '_start'])) {
        return [false, "Executive Meeting {$meetingNum} (EM{$meetingNum}) is not scheduled yet."];
    }

    $isCompleted = !empty($existing['em' . $meetingNum . '_completed']);
    if ($isCompleted) {
        return [false, "Executive Meeting {$meetingNum} (EM{$meetingNum}) is completed and frozen. It cannot be edited."];
    }

    [$ok, $errors, $clean] = em_validate_single_meeting($year, $meetingNum, $start, $end, $existing);
    if (!$ok) {
        return [false, implode(' ', $errors)];
    }

    $nextNum = $meetingNum + 1;
    if (!empty($existing['em' . $nextNum . '_start']) && $clean['end'] >= $existing['em' . $nextNum . '_start']) {
        return [false, "EM{$meetingNum} end date cannot be on or after EM{$nextNum} start date (" . date('d-m-Y', strtotime($existing['em' . $nextNum . '_start'])) . ")."];
    }

    $dataToStore = [];
    for ($i = 1; $i <= EM_MAX_MEETINGS; $i++) {
        $k = 'em' . $i;
        if (!empty($existing[$k . '_start'])) {
            if ($i === $meetingNum) {
                $dataToStore[$k . '_start'] = $clean['start'];
                $dataToStore[$k . '_end']   = $clean['end'];
                $dataToStore[$k . '_completed'] = false;
            } else {
                $dataToStore[$k . '_start'] = $existing[$k . '_start'];
                $dataToStore[$k . '_end']   = $existing[$k . '_end'];
                $dataToStore[$k . '_completed'] = !empty($existing[$k . '_completed']);
                if (!empty($existing[$k . '_completed_at'])) {
                    $dataToStore[$k . '_completed_at'] = $existing[$k . '_completed_at'];
                }
                if (!empty($existing[$k . '_completed_by'])) {
                    $dataToStore[$k . '_completed_by'] = $existing[$k . '_completed_by'];
                }
            }
        }
    }

    setting_set(em_schedule_setting_key($year), json_encode($dataToStore), $adminId);

    $cache = &em_schedule_cache();
    unset($cache[$year]);
    if (function_exists('setting_clear_cache')) {
        setting_clear_cache(em_schedule_setting_key($year));
    }

    return [true, "Executive Meeting {$meetingNum} (EM{$meetingNum}) schedule updated."];
}

function em_schedule_complete(string $year, int $meetingNum, int $adminId): array
{
    $year = trim($year);
    $existing = em_schedule_for_year($year);
    if (!$existing || empty($existing['em' . $meetingNum . '_start'])) {
        return [false, "Executive Meeting {$meetingNum} (EM{$meetingNum}) is not scheduled yet."];
    }

    if (!empty($existing['em' . $meetingNum . '_completed'])) {
        return [false, "Executive Meeting {$meetingNum} (EM{$meetingNum}) is already marked as completed and frozen."];
    }

    $tNow = em_now();
    $today = $tNow->format('Y-m-d');
    $start = $existing['em' . $meetingNum . '_start'];
    $end   = $existing['em' . $meetingNum . '_end'];

    if ($today < $start) {
        return [false, "Executive Meeting {$meetingNum} cannot be completed before its start date (" . date('d-m-Y', strtotime($start)) . ")."];
    }

    // If completed before the scheduled end date, set effective end to today so the next EM can start immediately
    $effectiveEnd = ($today < $end) ? $today : $end;

    $dataToStore = [];
    for ($i = 1; $i <= EM_MAX_MEETINGS; $i++) {
        $k = 'em' . $i;
        if (!empty($existing[$k . '_start'])) {
            if ($i === $meetingNum) {
                $dataToStore[$k . '_start'] = $start;
                $dataToStore[$k . '_end']   = $effectiveEnd;
                $dataToStore[$k . '_completed'] = true;
                $dataToStore[$k . '_completed_at'] = $tNow->format('Y-m-d H:i:s');
                $dataToStore[$k . '_completed_by'] = $adminId;
            } else {
                $dataToStore[$k . '_start'] = $existing[$k . '_start'];
                $dataToStore[$k . '_end']   = $existing[$k . '_end'];
                $dataToStore[$k . '_completed'] = !empty($existing[$k . '_completed']);
                if (!empty($existing[$k . '_completed_at'])) {
                    $dataToStore[$k . '_completed_at'] = $existing[$k . '_completed_at'];
                }
                if (!empty($existing[$k . '_completed_by'])) {
                    $dataToStore[$k . '_completed_by'] = $existing[$k . '_completed_by'];
                }
            }
        }
    }

    setting_set(em_schedule_setting_key($year), json_encode($dataToStore), $adminId);

    $cache = &em_schedule_cache();
    unset($cache[$year]);
    if (function_exists('setting_clear_cache')) {
        setting_clear_cache(em_schedule_setting_key($year));
    }

    $nextMsg = ($meetingNum < EM_MAX_MEETINGS)
        ? " EM" . ($meetingNum + 1) . " can now be created."
        : " All " . EM_MAX_MEETINGS . " Executive Meetings for {$year} are completed.";

    return [true, "Executive Meeting {$meetingNum} (EM{$meetingNum}) marked as completed and frozen.{$nextMsg}"];
}

function em_schedule_save(string $year, ?string $em1Start, ?string $em1End, ?string $em2Start, ?string $em2End, int $adminId, ?string $targetMeeting = null): array
{
    $year = trim($year);
    $existing = em_schedule_for_year($year);

    if ($targetMeeting === 'em1') {
        if (!empty($existing['em1_start'])) {
            return em_schedule_update($year, 1, (string) $em1Start, (string) $em1End, $adminId);
        }
        return em_schedule_create_next($year, (string) $em1Start, (string) $em1End, $adminId);
    }

    if ($targetMeeting === 'em2') {
        if (!empty($existing['em2_start'])) {
            return em_schedule_update($year, 2, (string) $em2Start, (string) $em2End, $adminId);
        }
        return em_schedule_create_next($year, (string) $em2Start, (string) $em2End, $adminId);
    }

    [$inputOk, $inputErrors, $inputClean] = em_schedule_validate($year, $em1Start, $em1End, $em2Start, $em2End);
    if (!$inputOk) {
        return [false, implode(' ', $inputErrors)];
    }

    $dataToStore = $existing ?: [];
    if (!empty($inputClean['em1_start'])) {
        $dataToStore['em1_start'] = $inputClean['em1_start'];
        $dataToStore['em1_end']   = $inputClean['em1_end'];
    }
    if (!empty($inputClean['em2_start'])) {
        $dataToStore['em2_start'] = $inputClean['em2_start'];
        $dataToStore['em2_end']   = $inputClean['em2_end'];
    }

    setting_set(em_schedule_setting_key($year), json_encode($dataToStore), $adminId);

    $cache = &em_schedule_cache();
    unset($cache[$year]);
    if (function_exists('setting_clear_cache')) {
        setting_clear_cache(em_schedule_setting_key($year));
    }

    return [true, "Executive Meeting schedule saved for {$year}."];
}

function em_now(?DateTimeInterface $now = null): DateTimeImmutable
{
    return $now ? DateTimeImmutable::createFromInterface($now) : new DateTimeImmutable('now');
}

function em_window_bounds(array $schedule, string $meeting): array
{
    $start = $schedule[$meeting . '_start'] ?? null;
    $end   = $schedule[$meeting . '_end'] ?? null;
    if (!$start || !$end) {
        return [
            'from' => '9999-12-31 23:59:59',
            'to'   => '0001-01-01 00:00:00',
        ];
    }
    return [
        'from' => $start . ' 00:00:00',
        'to'   => $end . ' 23:59:59',
    ];
}

function em_status(?string $year = null, ?DateTimeInterface $now = null): array
{
    $year     = $year ?: active_academic_year();
    $schedule = em_schedule_for_year($year);

    $base = [
        'configured'   => false,
        'year'         => $year,
        'schedule'     => $schedule,
        'state'        => EM_STATE_NOT_CONFIGURED,
        'current'      => null,
        'em1_locked'   => false,
        'em2_active'   => false,
        'em2_upcoming' => false,
        'label'        => 'EM · NOT SET',
        'detail'       => 'Executive Meeting schedule is not configured for Academic Year ' . $year . '.',
        'meetings'     => [],
        'em1'          => ['configured' => false, 'label' => 'EM1 · NOT SET', 'state' => 'NOT_SET', 'pill' => 'term', 'detail' => 'EM1 is unscheduled.'],
        'em2'          => ['configured' => false, 'label' => 'EM2 · NOT SET', 'state' => 'NOT_SET', 'pill' => 'term', 'detail' => 'EM2 is unscheduled.'],
    ];
    if (!$schedule) {
        return $base;
    }

    $t   = em_now($now)->format('Y-m-d H:i:s');
    $fmt = fn(string $d): string => date('d M Y', strtotime($d));

    $meetings = [];
    $hasAny = false;
    for ($i = 1; $i <= EM_MAX_MEETINGS; $i++) {
        $key = 'em' . $i;
        if (!empty($schedule[$key . '_start']) && !empty($schedule[$key . '_end'])) {
            $hasAny = true;
            $bounds = em_window_bounds($schedule, $key);
            $isCompleted = !empty($schedule[$key . '_completed']) || ($t > $bounds['to']);

            if ($isCompleted) {
                $mState    = 'CLOSED';
                $pill      = 'locked';
                $pillText  = 'Completed / Frozen';
                $label     = strtoupper($key) . ' · CLOSED';
                $detail    = strtoupper($key) . ' closed on ' . $fmt($schedule[$key . '_end']) . ' (frozen).';
            } elseif ($t < $bounds['from']) {
                $mState    = 'UPCOMING';
                $pill      = 'newer';
                $pillText  = 'Upcoming';
                $label     = strtoupper($key) . ' · UPCOMING';
                $detail    = strtoupper($key) . ' opens on ' . $fmt($schedule[$key . '_start']) . '.';
            } else {
                $mState    = 'ACTIVE';
                $pill      = 'active';
                $pillText  = 'Active';
                $label     = strtoupper($key) . ' · ACTIVE';
                $detail    = strtoupper($key) . ' is in session until ' . $fmt($schedule[$key . '_end']) . '.';
            }

            $meetings[$i] = [
                'number'     => $i,
                'key'        => $key,
                'name'       => EM_MEETINGS[$key] ?? ('EM' . $i),
                'configured' => true,
                'start'      => $schedule[$key . '_start'],
                'end'        => $schedule[$key . '_end'],
                'completed'  => $isCompleted,
                'state'      => $mState,
                'pill'       => $pill,
                'pill_text'  => $pillText,
                'label'      => $label,
                'detail'     => $detail,
            ];
        }
    }

    if (!$hasAny) {
        return $base;
    }

    $s = array_merge($base, [
        'configured' => true,
        'meetings'   => $meetings,
    ]);

    // Backward-compatibility em1 and em2
    if (isset($meetings[1])) {
        $s['em1'] = $meetings[1];
        $s['em1_locked'] = ($meetings[1]['state'] === 'CLOSED');
    }
    if (isset($meetings[2])) {
        $s['em2'] = $meetings[2];
        $s['em2_active'] = ($meetings[2]['state'] === 'ACTIVE');
        $s['em2_upcoming'] = ($meetings[2]['state'] === 'UPCOMING');
    }

    // Determine current active meeting and overall status
    $activeNum = null;
    $firstUpcomingNum = null;
    $lastClosedNum = null;

    foreach ($meetings as $num => $m) {
        if ($m['state'] === 'ACTIVE' && $activeNum === null) {
            $activeNum = $num;
        } elseif ($m['state'] === 'UPCOMING' && $firstUpcomingNum === null) {
            $firstUpcomingNum = $num;
        } elseif ($m['state'] === 'CLOSED') {
            $lastClosedNum = $num;
        }
    }

    if ($activeNum !== null) {
        $activeKey = 'em' . $activeNum;
        $s['current'] = $activeKey;
        $s['state']   = strtoupper($activeKey) . '_ACTIVE';
        $s['label']   = strtoupper($activeKey) . ' · ACTIVE';
        $s['detail']  = $meetings[$activeNum]['detail'];
    } elseif ($firstUpcomingNum !== null && $lastClosedNum === null) {
        $s['current'] = null;
        $s['state']   = EM_STATE_BEFORE_EM1;
        $s['label']   = 'EM' . $firstUpcomingNum . ' · UPCOMING';
        $s['detail']  = $meetings[$firstUpcomingNum]['detail'];
    } elseif ($firstUpcomingNum !== null && $lastClosedNum !== null) {
        $s['current'] = null;
        $s['state']   = EM_STATE_BETWEEN;
        $s['label']   = 'EM' . $lastClosedNum . ' · CLOSED';
        $s['detail']  = 'EM' . $lastClosedNum . ' has ended and is read-only. EM' . $firstUpcomingNum . ' opens on ' . $fmt($meetings[$firstUpcomingNum]['start']) . '.';
        $s['switchover_message'] = $s['detail'];
    } else {
        $s['current'] = null;
        $s['state']   = 'ALL_ENDED';
        $s['label']   = 'EM' . $lastClosedNum . ' · CLOSED';
        $s['detail']  = 'All scheduled Executive Meetings have ended and are locked.';
        $s['switchover_message'] = $s['detail'];
    }

    $s['em1_active'] = ($s['current'] === 'em1');
    $s['em1_closed'] = $s['em1_locked'];
    $s['em2_active'] = ($s['current'] === 'em2');
    $s['em2_closed'] = (isset($meetings[2]) && $meetings[2]['state'] === 'CLOSED');
    $s['can_submit'] = ($s['current'] !== null);

    return $s;
}

function em_current_meeting(?string $year = null, ?DateTimeInterface $now = null): ?string
{
    return em_status($year, $now)['current'];
}

function em1_is_locked(?string $year = null, ?DateTimeInterface $now = null): bool
{
    return em_status($year, $now)['em1_locked'];
}

function em2_is_active(?string $year = null, ?DateTimeInterface $now = null): bool
{
    return em_status($year, $now)['em2_active'];
}

function em_filter_value($raw): string
{
    $raw = strtolower(trim((string) $raw));
    return isset(EM_MEETINGS[$raw]) ? $raw : 'all';
}

function em_filter_options(?string $year = null, ?string $selected = null): array
{
    $scheduled = em_scheduled_meetings($year);
    if ($selected && $selected !== 'all' && !isset($scheduled[$selected]) && isset(EM_MEETINGS[$selected])) {
        $scheduled[$selected] = EM_MEETINGS[$selected];
    }
    return $scheduled;
}

function em_filter_label(string $em, ?string $year = null): string
{
    if (!isset(EM_MEETINGS[$em])) {
        return 'All';
    }
    $year = $year ?: active_academic_year();
    $schedule = em_schedule_for_year($year);
    $meetingName = EM_MEETINGS[$em] . ' Duration';
    if (!$schedule || empty($schedule[$em . '_start']) || empty($schedule[$em . '_end'])) {
        return $meetingName . ' (Not scheduled)';
    }
    return $meetingName . ' (' . date('d M Y', strtotime($schedule[$em . '_start']))
        . ' – ' . date('d M Y', strtotime($schedule[$em . '_end'])) . ')';
}

function em_filter_window(string $em, ?string $year = null): ?array
{
    if (!isset(EM_MEETINGS[$em])) {
        return null;
    }
    $year = $year ?: active_academic_year();
    $schedule = em_schedule_for_year($year);
    if (!$schedule || empty($schedule[$em . '_start']) || empty($schedule[$em . '_end'])) {
        return ['from' => '9999-12-31', 'to' => '0001-01-01', 'empty' => true];
    }
    return ['from' => $schedule[$em . '_start'], 'to' => $schedule[$em . '_end'], 'empty' => false];
}

function em_resolve_filter_context(?string $rawYear = null, ?string $rawEm = null): array
{
    $activeYear = active_academic_year();
    $validYears = academic_years();
    $year = trim((string) $rawYear);
    if ($year === '' || !is_valid_academic_year($year) || !in_array($year, $validYears, true)) {
        $year = $activeYear;
    }

    $em = em_filter_value($rawEm);
    $window = em_filter_window($em, $year);
    $label = em_filter_label($em, $year);

    $schedule = em_schedule_for_year($year);
    $em1Scheduled = !empty($schedule['em1_start']) && !empty($schedule['em1_end']);
    $em2Scheduled = !empty($schedule['em2_start']) && !empty($schedule['em2_end']);

    return [
        'year'          => $year,
        'active_year'   => $activeYear,
        'is_active_year'=> ($year === $activeYear),
        'em'            => $em,
        'label'         => $label,
        'window'        => $window,
        'schedule'      => $schedule,
        'em1_scheduled' => $em1Scheduled,
        'em2_scheduled' => $em2Scheduled,
        'years'         => $validYears,
    ];
}

function em_intersect_period(string $em, ?string $from, ?string $to, ?string $year = null): array
{
    $w = em_filter_window($em, $year);
    if ($w === null) {
        return [$from, $to];
    }
    $from = ($from === null || $from < $w['from']) ? $w['from'] : $from;
    $to   = ($to === null || $to > $w['to']) ? $w['to'] : $to;
    return [$from, $to];
}

function em_filter_year(string $em, ?string $year = null): ?string
{
    return isset(EM_MEETINGS[$em]) ? ($year ?: active_academic_year()) : null;
}

function em_window_sql(?array $window, array &$params, string $column = 'created_at'): string
{
    if ($window === null) {
        return '';
    }
    $params[] = $window['from'] . ' 00:00:00';
    $params[] = $window['to'] . ' 23:59:59';
    return " AND `{$column}` >= ? AND `{$column}` <= ?";
}

function em_meeting_for_datetime(?string $datetime, ?string $year = null): ?string
{
    $schedule = em_schedule_for_year($year);
    if (!$schedule || !$datetime || ($ts = strtotime($datetime)) === false) {
        return null;
    }
    $t = date('Y-m-d H:i:s', $ts);
    foreach (array_keys(EM_MEETINGS) as $m) {
        $b = em_window_bounds($schedule, $m);
        if ($t >= $b['from'] && $t <= $b['to']) {
            return $m;
        }
    }
    return null;
}

function em_locked_windows(?string $year = null, ?DateTimeInterface $now = null): array
{
    $status = em_status($year, $now);
    if (!$status['configured'] || empty($status['meetings'])) {
        return [];
    }
    $windows = [];
    foreach ($status['meetings'] as $num => $m) {
        if ($m['state'] === 'CLOSED' || !empty($m['completed'])) {
            $windows[] = em_window_bounds($status['schedule'], $m['key']);
        }
    }
    return $windows;
}

function em_locked_exclusion_sql(string $role, ?string $year, array &$params, string $column = 'created_at'): string
{
    if ($role === 'Admin') {
        return '';
    }
    $sql = '';
    foreach (em_locked_windows($year) as $w) {
        $sql     .= " AND NOT (`{$column}` >= ? AND `{$column}` <= ?)";
        $params[] = $w['from'];
        $params[] = $w['to'];
    }
    return $sql;
}

function em_record_is_locked(string $role, ?string $createdAt, ?string $year = null): bool
{
    if ($role === 'Admin' || !$createdAt || ($ts = strtotime($createdAt)) === false) {
        return false;
    }
    $t = date('Y-m-d H:i:s', $ts);
    foreach (em_locked_windows($year) as $w) {
        if ($t >= $w['from'] && $t <= $w['to']) {
            return true;
        }
    }
    return false;
}

function em_transition_message(?string $year = null, ?DateTimeInterface $now = null): ?string
{
    $status = em_status($year, $now);
    return $status['switchover_message'] ?? null;
}

function em_submission_block_reason(string $role, ?string $year = null, ?DateTimeInterface $now = null, ?string $targetMeeting = null): ?string
{
    if ($role === 'Admin') {
        return null;
    }
    $status = em_status($year, $now);
    if (!$status['configured']) {
        return null;
    }

    $target = $targetMeeting ? strtolower(trim($targetMeeting)) : null;

    if ($target !== null && isset(EM_MEETINGS[$target])) {
        $num = (int) substr($target, 2);
        $m = $status['meetings'][$num] ?? null;
        if (!$m) {
            return (EM_MEETINGS[$target] ?? $target) . ' is not scheduled for this academic year.';
        }
        if ($m['state'] === 'CLOSED' || !empty($m['completed'])) {
            return (EM_MEETINGS[$target] ?? $target) . ' has ended and is no longer editable.';
        }
        if ($m['state'] === 'UPCOMING') {
            return (EM_MEETINGS[$target] ?? $target) . ' has not started yet.';
        }
        return null;
    }

    if ($status['current'] === null) {
        if ($status['state'] === EM_STATE_BEFORE_EM1 && !empty($status['meetings'][1]['start'])) {
            return 'Executive Meeting schedule has not opened yet. Submissions open with EM1 on '
                . date('d M Y', strtotime($status['meetings'][1]['start'])) . '.';
        }
        if ($status['state'] === EM_STATE_BETWEEN) {
            return $status['detail'] ?? 'The previous Executive Meeting has ended. New submissions will open with the next Executive Meeting.';
        }
        if ($status['state'] === 'ALL_ENDED') {
            return 'All Executive Meetings have ended. Submissions are closed for this academic year.';
        }
    }

    return null;
}
