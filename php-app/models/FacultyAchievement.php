<?php
require_once __DIR__ . '/../inc/db.php';
require_once __DIR__ . '/Record.php';
require_once __DIR__ . '/User.php';

function faculty_achievement_categories(): array
{
    return [
        // Journals and books are credited to every recorded author (Main
        // Author and Co-Authors); 'grid' is their column on the faculty grid.
        'journal'    => ['label' => 'Journal Publication',    'group' => 'Publications', 'table' => 'journal_publications',    'title_col' => 'paper_title',
                         'source' => publication_owner_source_sql('journal'), 'owner' => '`_owner_id`', 'grid' => 'journals'],
        'conference' => ['label' => 'Conference Publication', 'group' => 'Conferences',  'table' => 'conference_publications', 'title_col' => 'paper_title'],
        'book'       => ['label' => 'Book / Book Chapter',    'group' => 'Books',        'table' => 'book_publications',       'title_col' => 'title',
                         'source' => publication_owner_source_sql('book'), 'owner' => '`_owner_id`', 'grid' => 'books'],
        'event'      => ['label' => 'Events Organized',       'group' => 'Events',       'table' => 'events',                  'title_col' => 'event_title'],
        'fdp'        => ['label' => 'FDP / Workshop / Seminar','group' => 'Training',     'table' => 'fdp',                     'title_col' => 'title'],
        'training'   => ['label' => 'Training Programmes',    'group' => 'Training',     'table' => 'training',                'title_col' => 'event_title'],
        'patent'     => ['label' => 'Patents & Copyrights',   'group' => 'Patents',      'table' => 'patents',                 'title_col' => 'title'],
        // Faculty NPTEL only, credited to the participant — a student NPTEL a
        // faculty member uploads is a student achievement, not theirs.
        'nptel'      => ['label' => 'SWAYAM-NPTEL Courses',   'group' => 'Other',        'table' => 'nptel',                   'title_col' => 'course_title',
                         'where' => nptel_participant_sql('Faculty'), 'owner' => nptel_faculty_owner_sql()],
        'online_course' => ['label' => 'Online Courses',      'group' => 'Other',        'table' => 'online_courses',          'title_col' => 'course_title'],
        'mou'        => ['label' => 'MoUs Signed',            'group' => 'Other',        'table' => 'mou',                     'title_col' => 'organization'],
    ];
}

// Extra WHERE condition a category carries (only NPTEL has one).
function faculty_category_where(array $meta): string
{
    return !empty($meta['where']) ? " AND ({$meta['where']})" : '';
}

// The column naming which faculty member a record counts for.
function faculty_category_owner(array $meta): string
{
    return $meta['owner'] ?? '`created_by`';
}

// What a category's queries read. Per-faculty queries on a category with a
// `source` (journals: one row per author) read that; department and overall
// totals read the table itself, so a paper with several authors counts once.
function faculty_category_from(array $meta, bool $perFaculty): string
{
    return ($perFaculty && !empty($meta['source'])) ? $meta['source'] . ' AS src' : "`{$meta['table']}`";
}

// Publications of one type ('journal' / 'book') behind a set of grid rows,
// each counted once however many of its authors are in the set.
function faculty_grid_distinct(array $gridRows, string $type): int
{
    $ids = [];
    foreach ($gridRows as $r) {
        foreach ($r['pub_ids'][$type] ?? [] as $id) {
            $ids[$id] = true;
        }
    }
    return count($ids);
}

// How many more journals and books the per-faculty sum shows than there are
// publications — the amount to take off a total so each counts once.
function faculty_grid_shared_overlap(array $gridRows): int
{
    $overlap = 0;
    foreach (['journal', 'book'] as $type) {
        $credited = 0;
        foreach ($gridRows as $r) {
            $credited += count($r['pub_ids'][$type] ?? []);
        }
        $overlap += $credited - faculty_grid_distinct($gridRows, $type);
    }
    return $overlap;
}

function resolve_faculty_achievement_scope(array $currentUser, ?string $requestedDept): ?string
{
    return user_department_scope($currentUser, $requestedDept);
}

function faculty_achievements_summary(array $currentUser, ?string $deptFilter = null, ?string $yearFilter = null, ?string $catFilter = null, ?int $facultyIdFilter = null, ?array $window = null): array
{
    $effDept = resolve_faculty_achievement_scope($currentUser, $deptFilter);
    $categories = faculty_achievement_categories();

    $facSql = "SELECT COUNT(*) FROM users WHERE role = 'Faculty'";
    $facParams = [];
    if ($effDept) {
        $deptVars = department_variants($effDept);
        if (!empty($deptVars)) {
            $inPh = implode(',', array_fill(0, count($deptVars), '?'));
            $facSql .= " AND department IN ($inPh)";
            $facParams = array_merge($facParams, $deptVars);
        } else {
            $facSql .= " AND department = ?";
            $facParams[] = $effDept;
        }
    }
    if ($facultyIdFilter) {
        $facSql .= " AND id = ?";
        $facParams[] = $facultyIdFilter;
    }
    $facStmt = db()->prepare($facSql);
    $facStmt->execute($facParams);
    $totalFaculty = (int) $facStmt->fetchColumn();

    $totalAchievements = 0;
    $categoryCounts = [];
    $activeDepts = [];

    foreach ($categories as $catKey => $meta) {
        if ($catFilter && $catFilter !== $catKey && $catFilter !== $meta['group']) {
            continue;
        }

        try {
            $cols = target_record_table_columns($meta['table']);
        } catch (\Exception $e) {
            continue;
        }

        $sql = "SELECT COUNT(*) AS cnt, department FROM " . faculty_category_from($meta, (bool) $facultyIdFilter) . " WHERE 1=1" . faculty_category_where($meta);
        $params = [];

        if ($effDept) {
            $deptVars = department_variants($effDept);
            if (!empty($deptVars)) {
                $inPh = implode(',', array_fill(0, count($deptVars), '?'));
                $sql .= " AND department IN ($inPh)";
                $params = array_merge($params, $deptVars);
            } else {
                $sql .= " AND department = ?";
                $params[] = $effDept;
            }
        }
        if ($facultyIdFilter) {
            $sql .= ' AND ' . faculty_category_owner($meta) . ' = ?';
            $params[] = $facultyIdFilter;
        }
        if ($yearFilter && in_array('academic_year', $cols, true)) {
            $sql .= " AND academic_year = ?";
            $params[] = $yearFilter;
        }
        $sql .= em_window_sql($window, $params);
        $sql .= " GROUP BY department";

        try {
            $stmt = db()->prepare($sql);
            $stmt->execute($params);
            $rows = $stmt->fetchAll();
            $catTotal = 0;
            foreach ($rows as $r) {
                $cnt = (int) $r['cnt'];
                $catTotal += $cnt;
                if (!empty($r['department'])) {
                    $activeDepts[$r['department']] = true;
                }
            }
            $categoryCounts[$meta['label']] = $catTotal;
            $totalAchievements += $catTotal;
        } catch (\PDOException $e) {
        }
    }

    // Calculate approved vs pending record counts across all record tables
    $approvedRecords = 0;
    $pendingRecords  = 0;

    foreach ($categories as $catKey => $meta) {
        if ($catFilter && $catFilter !== $catKey && $catFilter !== $meta['group']) {
            continue;
        }
        try {
            $cols = target_record_table_columns($meta['table']);
        } catch (\Exception $e) {
            continue;
        }

        $sql = "SELECT 
                    SUM(CASE WHEN status = 'Approved' THEN 1 ELSE 0 END) AS app_cnt,
                    SUM(CASE WHEN status LIKE '%Pending%' OR status = 'Submitted' THEN 1 ELSE 0 END) AS pend_cnt
                FROM " . faculty_category_from($meta, (bool) $facultyIdFilter) . " WHERE 1=1" . faculty_category_where($meta);
        $params = [];
        if ($effDept) {
            $deptVars = department_variants($effDept);
            if (!empty($deptVars)) {
                $inPh = implode(',', array_fill(0, count($deptVars), '?'));
                $sql .= " AND department IN ($inPh)";
                $params = array_merge($params, $deptVars);
            } else {
                $sql .= " AND department = ?";
                $params[] = $effDept;
            }
        }
        if ($facultyIdFilter) {
            $sql .= ' AND ' . faculty_category_owner($meta) . ' = ?';
            $params[] = $facultyIdFilter;
        }
        if ($yearFilter && in_array('academic_year', $cols, true)) {
            $sql .= " AND academic_year = ?";
            $params[] = $yearFilter;
        }

        try {
            $stmt = db()->prepare($sql);
            $stmt->execute($params);
            $r = $stmt->fetch(PDO::FETCH_ASSOC);
            $approvedRecords += (int) ($r['app_cnt'] ?? 0);
            $pendingRecords  += (int) ($r['pend_cnt'] ?? 0);
        } catch (\PDOException $e) {
        }
    }

    $approvalRate = $totalAchievements > 0 ? round(($approvedRecords / $totalAchievements) * 100) : 0;

    $tSql = "SELECT COUNT(*) as total_targets, SUM(CASE WHEN achieved_value >= target_value AND target_value > 0 THEN 1 ELSE 0 END) as met_targets FROM targets WHERE 1=1";
    $tParams = [];
    if ($effDept) {
        $deptVars = department_variants($effDept);
        if (!empty($deptVars)) {
            $inPh = implode(',', array_fill(0, count($deptVars), '?'));
            $tSql .= " AND department IN ($inPh)";
            $tParams = array_merge($tParams, $deptVars);
        } else {
            $tSql .= " AND department = ?";
            $tParams[] = $effDept;
        }
    }
    if ($yearFilter) {
        $tSql .= " AND academic_year = ?";
        $tParams[] = $yearFilter;
    }

    try {
        $tStmt = db()->prepare($tSql);
        $tStmt->execute($tParams);
        $tRow = $tStmt->fetch(PDO::FETCH_ASSOC);
        $totalTargets = (int) ($tRow['total_targets'] ?? 0);
        $targetsMet   = (int) ($tRow['met_targets'] ?? 0);
    } catch (\PDOException $e) {
        $totalTargets = 0;
        $targetsMet   = 0;
    }

    $targetAttainment = $totalTargets > 0 ? round(($targetsMet / $totalTargets) * 100) : 0;

    $teamSql = "SELECT COUNT(*) FROM users WHERE 1=1";
    $teamParams = [];
    if ($effDept) {
        $deptVars = department_variants($effDept);
        if (!empty($deptVars)) {
            $inPh = implode(',', array_fill(0, count($deptVars), '?'));
            $teamSql .= " AND department IN ($inPh)";
            $teamParams = array_merge($teamParams, $deptVars);
        } else {
            $teamSql .= " AND department = ?";
            $teamParams[] = $effDept;
        }
    }
    $teamStmt = db()->prepare($teamSql);
    $teamStmt->execute($teamParams);
    $registeredAccounts = (int) $teamStmt->fetchColumn();

    $topCategory = '—';
    if (!empty($categoryCounts)) {
        $tempCounts = $categoryCounts;
        arsort($tempCounts);
        $topCategory = array_key_first($tempCounts) ?: '—';
    }

    if ($effDept) {
        $deptCount = 1;
    } else {
        try {
            $deptStmt = db()->query("SELECT COUNT(DISTINCT department) FROM users WHERE department IS NOT NULL AND department != ''");
            $deptCount = max(count($activeDepts), (int) $deptStmt->fetchColumn());
        } catch (\Exception $e) {
            $deptCount = count($activeDepts);
        }
    }
    return [
        'totalFaculty'       => $totalFaculty,
        'totalAchievements'  => $totalAchievements,
        'approvedRecords'    => $approvedRecords,
        'pendingRecords'     => $pendingRecords,
        'approvalRate'       => $approvalRate,
        'targetAttainment'   => $targetAttainment,
        'targetsMet'         => $targetsMet,
        'totalTargets'       => $totalTargets,
        'registeredAccounts' => $registeredAccounts,
        'departments'        => $deptCount,
        'topCategory'        => $topCategory,
        'categoryCounts'     => $categoryCounts,
    ];
}

function faculty_achievements_grid(array $currentUser, ?string $deptFilter = null, ?string $yearFilter = null, ?string $catFilter = null, ?int $facultyIdFilter = null, ?string $search = null, ?array $window = null): array
{
    $effDept = resolve_faculty_achievement_scope($currentUser, $deptFilter);
    $categories = faculty_achievement_categories();

    $sql = "SELECT id, name, email, department, role, phone FROM users WHERE role = 'Faculty'";
    $params = [];

    if ($effDept) {
        $deptVars = department_variants($effDept);
        if (!empty($deptVars)) {
            $inPh = implode(',', array_fill(0, count($deptVars), '?'));
            $sql .= " AND department IN ($inPh)";
            $params = array_merge($params, $deptVars);
        } else {
            $sql .= " AND department = ?";
            $params[] = $effDept;
        }
    }
    if ($facultyIdFilter) {
        $sql .= " AND id = ?";
        $params[] = $facultyIdFilter;
    }
    if ($search) {
        $sql .= " AND (name LIKE ? OR email LIKE ?)";
        $params[] = '%' . $search . '%';
        $params[] = '%' . $search . '%';
    }

    $sql .= " ORDER BY department ASC, name ASC";

    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    $facultyMembers = $stmt->fetchAll();

    if (empty($facultyMembers)) {
        return [];
    }

    $facIds = array_column($facultyMembers, 'id');
    $facMap = [];
    foreach ($facultyMembers as $f) {
        $facMap[$f['id']] = [
            'id'           => (int) $f['id'],
            'name'         => $f['name'],
            'email'        => $f['email'],
            'department'   => $f['department'] ?: '—',
            'role'         => $f['role'],
            'employee_id'  => $f['employee_id'] ?? ('EMP' . str_pad($f['id'], 3, '0', STR_PAD_LEFT)),
            'designation'  => $f['designation'] ?? ($f['role'] === 'HoD' ? 'Head of Department' : ($f['role'] === 'Coordinator' ? 'Department Coordinator' : 'Assistant Professor')),
            'journals'     => 0,
            'conferences'  => 0,
            'books'        => 0,
            'events'       => 0,
            'training'     => 0,
            'patents'      => 0,
            'other'        => 0,
            'total'        => 0,
            'pub_ids'      => ['journal' => [], 'book' => []],
        ];
    }

    $inClause = implode(',', array_fill(0, count($facIds), '?'));

    foreach ($categories as $catKey => $meta) {
        if ($catFilter && $catFilter !== $catKey && $catFilter !== $meta['group']) {
            continue;
        }

        try {
            $cols = target_record_table_columns($meta['table']);
        } catch (\Exception $e) {
            continue;
        }

        $owner = faculty_category_owner($meta);
        // Journals and books also bring their ids, so totals can count each
        // publication once.
        $idsCol = '';
        if (!empty($meta['source'])) {
            $idsCol = ', GROUP_CONCAT(id) AS ids';
            try {
                db()->exec('SET SESSION group_concat_max_len = 1048576');   // default 1024 would cut long id lists
            } catch (\PDOException $e) {
            }
        }
        $q = "SELECT {$owner} AS owner_id, COUNT(*) as cnt{$idsCol} FROM " . faculty_category_from($meta, true) . " WHERE {$owner} IN ({$inClause})" . faculty_category_where($meta);
        $p = $facIds;

        if ($yearFilter && in_array('academic_year', $cols, true)) {
            $q .= " AND academic_year = ?";
            $p[] = $yearFilter;
        }
        $q .= em_window_sql($window, $p);

        $q .= " GROUP BY owner_id";

        try {
            $st = db()->prepare($q);
            $st->execute($p);
            $rows = $st->fetchAll();

            foreach ($rows as $r) {
                $fid = (int) $r['owner_id'];
                $cnt = (int) $r['cnt'];
                if (isset($facMap[$fid])) {
                    $grpKey = $meta['grid'] ?? strtolower($meta['group']);
                    if (!isset($facMap[$fid][$grpKey])) {
                        $grpKey = 'other';
                    }
                    $facMap[$fid][$grpKey] += $cnt;
                    $facMap[$fid]['total'] += $cnt;
                    if (!empty($r['ids'])) {
                        $facMap[$fid]['pub_ids'][$catKey] = array_map('intval', explode(',', $r['ids']));
                    }
                }
            }
        } catch (\PDOException $e) {
        }
    }

    return array_values($facMap);
}

function can_user_view_faculty_report(array $currentUser, int $targetFacultyId): bool
{
    if ((int) ($currentUser['id'] ?? 0) === $targetFacultyId) {
        return true;
    }

    $role = $currentUser['role'] ?? '';
    if (in_array($role, ['Admin', 'Principal', 'Director', 'Dean'], true)) {
        return true;
    }

    if (in_array($role, ['HoD', 'Coordinator'], true)) {
        $uStmt = db()->prepare("SELECT department FROM users WHERE id = ?");
        $uStmt->execute([$targetFacultyId]);
        $targetDept = $uStmt->fetchColumn();
        $userDept = $currentUser['department'] ?? '';
        return $targetDept && department_names_match((string) $targetDept, (string) $userDept);
    }

    return false;
}

function faculty_profile_details(int $facultyId): ?array
{
    $stmt = db()->prepare("SELECT id, name, email, department, role, phone, status, created_at FROM users WHERE id = ?");
    $stmt->execute([$facultyId]);
    $u = uStmtFetch($stmt);

    if (!$u) {
        return null;
    }

    return [
        'id'          => (int) $u['id'],
        'name'        => $u['name'],
        'email'       => $u['email'],
        'phone'       => trim((string) ($u['phone'] ?? '')),
        'department'  => (string) ($u['department'] ?? ''),
        'role'        => $u['role'],
        'status'      => ((int) ($u['status'] ?? 0) === 1) ? 'Active' : 'Inactive',
        'created_at'  => $u['created_at'],
        'employee_id' => 'EMP' . str_pad((string) $u['id'], 3, '0', STR_PAD_LEFT),
        'designation' => $u['role'] === 'HoD' ? 'Head of Department'
                         : ($u['role'] === 'Coordinator' ? 'Department Coordinator' : 'Assistant Professor'),
    ];
}

function faculty_achievement_details(int $facultyId, ?string $yearFilter = null, ?string $catFilter = null, ?array $window = null): array
{
    $uStmt = db()->prepare("SELECT id, name, email, department, role, phone FROM users WHERE id = ?");
    $uStmt->execute([$facultyId]);
    $faculty = uStmtFetch($uStmt);

    if (!$faculty) {
        return ['faculty' => null, 'records' => [], 'by_category' => [], 'summary' => []];
    }

    $categories = faculty_achievement_categories();
    $detailedRecords = [];
    $byCategory = [];
    $summary = [];

    foreach ($categories as $catKey => $meta) {
        if ($catFilter && $catFilter !== $catKey && $catFilter !== $meta['group']) {
            continue;
        }

        try {
            $cols = target_record_table_columns($meta['table']);
        } catch (\Exception $e) {
            continue;
        }

        $sql = "SELECT * FROM " . faculty_category_from($meta, true) . " WHERE " . faculty_category_owner($meta) . ' = ?' . faculty_category_where($meta);
        $params = [$facultyId];

        if ($yearFilter && in_array('academic_year', $cols, true)) {
            $sql .= " AND academic_year = ?";
            $params[] = $yearFilter;
        }
        $sql .= em_window_sql($window, $params);   

        $sql .= " ORDER BY created_at DESC";

        try {
            $stmt = db()->prepare($sql);
            $stmt->execute($params);
            $rows = $stmt->fetchAll();

            if (!empty($rows)) {
                $summary[$meta['label']] = count($rows);
                $pubAuthors = !empty($meta['source']) ? publication_authors_for($catKey, array_column($rows, 'id')) : [];
                foreach ($rows as $r) {
                    $title = $r[$meta['title_col']] ?? $r['title'] ?? 'Achievement Record';
                    $item = [
                        'id'          => (int) ($r['id'] ?? 0),
                        'category'    => $meta['label'],
                        'group'       => $meta['group'],
                        'type_key'    => $catKey,
                        'title'       => $title,
                        'department'  => $r['department'] ?? $faculty['department'],
                        'status'      => $r['status'] ?? 'Approved',
                        'created_at'  => $r['created_at'] ?? date('Y-m-d H:i:s'),
                        'year'        => $r['academic_year'] ?? '—',
                        'raw'         => $r,
                    ];
                    if (is_event_type($catKey)) {
                        $item['event_mode'] = event_mode_normalize($r['mode'] ?? '') ?? 'Not specified';
                    }
                    // Every author of the publication, with positions.
                    if (!empty($pubAuthors[$item['id']])) {
                        $item['authors'] = publication_authors_text($pubAuthors[$item['id']]);
                    }
                    $detailedRecords[] = $item;
                    $byCategory[$meta['label']][] = $item;
                }
            }
        } catch (\PDOException $e) {
        }
    }

    return [
        'faculty' => [
            'id'          => (int) $faculty['id'],
            'name'        => $faculty['name'],
            'email'       => $faculty['email'],
            'department'  => $faculty['department'] ?: '—',
            'role'        => $faculty['role'],
            'employee_id' => $faculty['employee_id'] ?? ('EMP' . str_pad($faculty['id'], 3, '0', STR_PAD_LEFT)),
            'designation' => $faculty['designation'] ?? ($faculty['role'] === 'HoD' ? 'Head of Department' : ($faculty['role'] === 'Coordinator' ? 'Department Coordinator' : 'Assistant Professor')),
            'phone'       => $faculty['phone'] ?? '—',
        ],
        'records'     => $detailedRecords,
        'by_category' => $byCategory,
        'summary'     => $summary,
    ];
}

function uStmtFetch($stmt): ?array
{
    $row = $stmt->fetch();
    return is_array($row) ? $row : null;
}

function department_achievements_comparison(array $currentUser, ?string $yearFilter = null, ?string $catFilter = null, ?array $window = null): array
{
    $effDept = resolve_faculty_achievement_scope($currentUser, null);
    $categories = faculty_achievement_categories();

    $deptStmt = db()->query("SELECT name FROM departments ORDER BY name ASC");
    $departments = $deptStmt->fetchAll(PDO::FETCH_COLUMN);

    if ($effDept) {
        $departments = array_values(array_filter($departments, fn($d) => department_names_match($d, $effDept)));
        if (empty($departments)) {
            $departments = [$effDept];
        }
    }

    $result = [];
    foreach ($departments as $d) {
        $result[$d] = [
            'department'   => $d,
            'total'        => 0,
            'publications' => 0,
            'conferences'  => 0,
            'books'        => 0,
            'events'       => 0,
            'training'     => 0,
            'patents'      => 0,
            'other'        => 0,
        ];
    }

    foreach ($categories as $catKey => $meta) {
        if ($catFilter && $catFilter !== $catKey && $catFilter !== $meta['group']) {
            continue;
        }

        try {
            $cols = target_record_table_columns($meta['table']);
        } catch (\Exception $e) {
            continue;
        }

        $sql = "SELECT department, COUNT(*) as cnt FROM `{$meta['table']}` WHERE 1=1" . faculty_category_where($meta);
        $params = [];

        if ($effDept) {
            $deptVars = department_variants($effDept);
            if (!empty($deptVars)) {
                $inPh = implode(',', array_fill(0, count($deptVars), '?'));
                $sql .= " AND department IN ($inPh)";
                $params = array_merge($params, $deptVars);
            } else {
                $sql .= " AND department = ?";
                $params[] = $effDept;
            }
        }
        if ($yearFilter && in_array('academic_year', $cols, true)) {
            $sql .= " AND academic_year = ?";
            $params[] = $yearFilter;
        }
        $sql .= em_window_sql($window, $params);   
        $sql .= " GROUP BY department";

        try {
            $stmt = db()->prepare($sql);
            $stmt->execute($params);
            $rows = $stmt->fetchAll();

            $grpKey = strtolower($meta['group']);
            foreach ($rows as $r) {
                $deptName = $r['department'];
                $cnt = (int) $r['cnt'];
                
                $targetKey = null;
                if (isset($result[$deptName])) {
                    $targetKey = $deptName;
                } else {
                    foreach (array_keys($result) as $k) {
                        if (department_names_match($k, $deptName)) {
                            $targetKey = $k;
                            break;
                        }
                    }
                }

                if ($targetKey !== null) {
                    if (isset($result[$targetKey][$grpKey])) {
                        $result[$targetKey][$grpKey] += $cnt;
                    } else {
                        $result[$targetKey]['other'] += $cnt;
                    }
                    $result[$targetKey]['total'] += $cnt;
                }
            }
        } catch (\PDOException $e) {
        }
    }

    return array_values($result);
}

function top_faculty_contributors(array $currentUser, ?string $deptFilter = null, ?string $yearFilter = null, ?string $catFilter = null, int $limit = 5, ?array $window = null): array
{
    $grid = faculty_achievements_grid($currentUser, $deptFilter, $yearFilter, $catFilter, null, null, $window);
    usort($grid, fn($a, $b) => $b['total'] <=> $a['total']);
    return array_slice($grid, 0, $limit);
}

function faculty_achievement_presentation_data(int $facultyId, ?string $academicYear = null): array
{
    require_once __DIR__ . '/Target.php';

    $academicYear = trim((string) ($academicYear ?: active_academic_year()));
    $details = faculty_achievement_details($facultyId, $academicYear);
    $faculty = $details['faculty'];

    if (!$faculty) {
        return ['faculty' => null, 'slides' => []];
    }

    $dept = $faculty['department'];
    $allTargets = targets_all($dept, $academicYear);

    $targetByCategory = [];
    foreach ($allTargets as $t) {
        $typeKey = target_suggested_type((string) ($t['metric'] ?? ''));
        if ($typeKey) {
            if (!isset($targetByCategory[$typeKey])) {
                $targetByCategory[$typeKey] = 0;
            }
            $targetByCategory[$typeKey] += (int) ($t['target_value'] ?? 0);
        }
    }

    $categoriesMeta = faculty_achievement_categories();
    $byCategory = $details['by_category'];
    $recordsByCategory = [];

    foreach ($details['records'] as $rec) {
        $typeKey = $rec['type_key'] ?? 'other';
        $recordsByCategory[$typeKey][] = $rec;
    }

    $slides = [];
    $categorySummaries = [];

    $overallTarget = 0;
    $overallAchieved = 0;
    $hasConfiguredTargets = false;

    foreach ($categoriesMeta as $catKey => $meta) {
        $catLabel = $meta['label'];
        $recs = $recordsByCategory[$catKey] ?? [];
        $achievedCount = count($recs);

        $hasTargetConfig = isset($targetByCategory[$catKey]);
        $targetVal = $hasTargetConfig ? $targetByCategory[$catKey] : null;

        if ($hasTargetConfig) {
            $hasConfiguredTargets = true;
            $overallTarget += $targetVal;
            $remainingVal = max($targetVal - $achievedCount, 0);
            $pctVal = $targetVal > 0 ? min(100.0, round(($achievedCount / $targetVal) * 100, 1)) : 0;
        } else {
            $remainingVal = null;
            $pctVal = null;
        }

        $overallAchieved += $achievedCount;

        $catSummary = [
            'key'        => $catKey,
            'label'      => $catLabel,
            'group'      => $meta['group'],
            'target'     => $targetVal,
            'achieved'   => $achievedCount,
            'remaining'  => $remainingVal,
            'percentage' => $pctVal,
            'configured' => $hasTargetConfig,
        ];
        $categorySummaries[] = $catSummary;

        $pageSize = 4;
        $totalRecs = count($recs);
        if ($totalRecs === 0) {
            continue;
        }
        $totalPages = max(1, (int) ceil($totalRecs / $pageSize));

        for ($p = 1; $p <= $totalPages; $p++) {
            $offset = ($p - 1) * $pageSize;
            $pageRecs = array_slice($recs, $offset, $pageSize);

            $slides[] = [
                'type'           => 'category',
                'category_key'   => $catKey,
                'category_label' => $catLabel,
                'target'         => $targetVal,
                'achieved'       => $achievedCount,
                'remaining'      => $remainingVal,
                'percentage'     => $pctVal,
                'configured'     => $hasTargetConfig,
                'records'        => $pageRecs,
                'page'           => $p,
                'total_pages'    => $totalPages,
            ];
        }
    }

    $overallRemaining = $hasConfiguredTargets ? max($overallTarget - $overallAchieved, 0) : null;
    $overallPct = ($hasConfiguredTargets && $overallTarget > 0) ? min(100.0, round(($overallAchieved / $overallTarget) * 100, 1)) : null;

    $overallSummary = [
        'target'     => $overallTarget,
        'achieved'   => $overallAchieved,
        'remaining'  => $overallRemaining,
        'percentage' => $overallPct,
        'configured' => $hasConfiguredTargets,
    ];

    $deptTargetsAchieved = 0;
    $deptTargetsInProgress = 0;
    foreach ($allTargets as $t) {
        $tv = (int) ($t['target_value'] ?? 0);
        $av = (int) ($t['achieved_value'] ?? 0);
        if ($tv > 0 && $av >= $tv) {
            $deptTargetsAchieved++;
        } elseif ($tv > 0 && $av > 0 && $av < $tv) {
            $deptTargetsInProgress++;
        }
    }
    if ($deptTargetsInProgress === 0 && $deptTargetsAchieved === 0) {
        foreach ($allTargets as $t) {
            $tv = (int) ($t['target_value'] ?? 0);
            $av = (int) ($t['achieved_value'] ?? 0);
            if ($tv > 0 && $av < $tv && in_array($t['status'] ?? '', ['Approved', 'Pending Review'], true)) {
                $deptTargetsInProgress++;
            }
        }
    }
    $deptTargetSummary = [
        'academic_targets'    => count($allTargets),
        'targets_achieved'    => $deptTargetsAchieved,
        'targets_in_progress' => $deptTargetsInProgress,
    ];

    $contribItems = [];
    $totalTarget = 0;
    $totalAchieved = 0;
    $totalInProg = 0;
    $totalCount = 0;

    foreach ($categorySummaries as $cs) {
        $tgt = (int)($cs['target'] ?? 0);
        $ach = (int)($cs['achieved'] ?? 0);
        $inProg = ($tgt > $ach) ? min($tgt - $ach, $deptTargetSummary['targets_in_progress']) : 0;
        $tot = $ach + $inProg;

        $totalTarget += $tgt;
        $totalAchieved += $ach;
        $totalInProg += $inProg;
        $totalCount += $tot;

        $label = $cs['label'];
        $code = strlen($label) > 12 ? substr($label, 0, 10) . '..' : $label;
        if (stripos($label, 'Journal') !== false) $code = 'Journal';
        elseif (stripos($label, 'Conference') !== false) $code = 'Conf';
        elseif (stripos($label, 'Patent') !== false) $code = 'Patent';
        elseif (stripos($label, 'Book') !== false) $code = 'Book';
        elseif (stripos($label, 'FDP') !== false || stripos($label, 'Workshop') !== false) $code = 'FDP/Wksp';
        elseif (stripos($label, 'Internship') !== false) $code = 'Intern';

        $contribItems[] = [
            'code'        => $code,
            'name'        => $label,
            'target'      => $tgt,
            'achieved'    => $ach,
            'in_progress' => $inProg,
            'total'       => $tot,
        ];
    }

    usort($contribItems, fn($a, $b) => ($b['total'] <=> $a['total']) ?: ($b['achieved'] <=> $a['achieved']));
    $top3 = array_slice($contribItems, 0, 3);

    $slices = [];
    $palette = ['#1B65C5', '#EA580C', '#168A53', '#94A3B8', '#7C3AED'];
    $i = 0;
    $otherTotal = 0;
    foreach ($contribItems as $item) {
        if ($i < 3) {
            $pct = $totalCount > 0 ? round(($item['total'] / $totalCount) * 100) : 0;
            $slices[] = [
                'label'      => $item['code'],
                'count'      => $item['total'],
                'percentage' => $pct,
                'color'      => $palette[$i % count($palette)],
            ];
        } else {
            $otherTotal += $item['total'];
        }
        $i++;
    }
    if ($otherTotal > 0) {
        $pct = $totalCount > 0 ? round(($otherTotal / $totalCount) * 100) : 0;
        $slices[] = [
            'label'      => 'Other Types',
            'count'      => $otherTotal,
            'percentage' => $pct,
            'color'      => '#94A3B8',
        ];
    }

    $facultyContrib = [
        'mode'           => 'category',
        'title'          => 'All Categories Contribution',
        'sub_title'      => 'Top 3 Categories',
        'chart_label'    => 'Category-wise Contribution',
        'items'          => $contribItems,
        'top3'           => $top3,
        'donut_slices'   => $slices,
        'total_target'   => $totalTarget,
        'total_achieved' => $totalAchieved,
        'total_in_prog'  => $totalInProg,
        'total_count'    => $totalCount,
    ];

    $slideDeck = [];

    $slideDeck[] = [
        'type'                => 'target_summary',
        'title'               => 'Summary of Target Achievements',
        'faculty'             => $faculty,
        'academic_year'       => $academicYear,
        'academic_targets'    => $deptTargetSummary['academic_targets'],
        'targets_achieved'    => $deptTargetSummary['targets_achieved'],
        'targets_in_progress' => $deptTargetSummary['targets_in_progress'],
        'contributions'       => $facultyContrib,
        'overall'             => $overallSummary,
    ];

    $slideDeck[] = [
        'type'          => 'intro',
        'title'         => 'INDIVIDUAL FACULTY ACHIEVEMENT REPORT',
        'faculty'       => $faculty,
        'academic_year' => $academicYear,
        'contributions' => $facultyContrib,
        'overall'       => $overallSummary,
    ];

    $slideDeck[] = [
        'type'          => 'overall_summary',
        'title'         => 'Target vs Achievement Summary',
        'faculty'       => $faculty,
        'academic_year' => $academicYear,
        'contributions' => $facultyContrib,
        'overall'       => $overallSummary,
    ];

    foreach ($slides as $catSlide) {
        $slideDeck[] = array_merge(['faculty' => $faculty, 'academic_year' => $academicYear], $catSlide);
    }

    $slideDeck[] = [
        'type'          => 'final_summary',
        'title'         => 'Faculty Achievement Summary',
        'faculty'       => $faculty,
        'academic_year' => $academicYear,

        'categories'    => array_values(array_filter(
            $categorySummaries,
            static fn(array $c): bool => $c['achieved'] > 0 || !empty($c['configured'])
        )),
        'overall'       => $overallSummary,
    ];

    return [
        'faculty'       => $faculty,
        'academic_year' => $academicYear,
        'overall'       => $overallSummary,
        'categories'    => $categorySummaries,
        'slides'        => $slideDeck,
    ];
}
