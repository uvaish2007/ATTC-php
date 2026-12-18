<?php
require_once __DIR__ . '/../inc/db.php';

function template_resolve_column_label(array $c, ?string $year = null, ?string $em = null, ?string $from = null, ?string $to = null): string
{
    $field  = $c['field'] ?? '';
    $colKey = $c['col_key'] ?? '';
    $label  = (string) ($c['label'] ?? '');

    $year = $year ?: active_academic_year();
    require_once __DIR__ . '/ExecutiveMeeting.php';
    $sch = em_schedule_for_year($year);

    $fmtDate = fn(string $d): string => date('d.m.y', strtotime($d));

    $isP1 = ($field === 'achieved_p1' || $colKey === 'achieved_from' || preg_match('/^Achieved\s*\(From\s+[\d\.]+/i', $label));
    if ($isP1) {
        if ($sch && !empty($sch['em1_start']) && !empty($sch['em1_end'])) {
            return 'Achieved (From ' . $fmtDate($sch['em1_start']) . ' to ' . $fmtDate($sch['em1_end']) . ')';
        }
        return 'Achieved (Period 1)';
    }

    $isP2 = ($field === 'achieved_p2' || $colKey === 'achieved_during' || preg_match('/^Achieved\s*\(During\s+[\d\.]+/i', $label));
    if ($isP2) {
        if ($sch && !empty($sch['em2_start']) && !empty($sch['em2_end'])) {
            return 'Achieved (During ' . $fmtDate($sch['em2_start']) . ' to ' . $fmtDate($sch['em2_end']) . ')';
        }
        return 'Achieved (Period 2)';
    }

    if ($field === 'achieved_value') {
        if ($from && $to) {
            return 'Achieved (' . $fmtDate($from) . ' to ' . $fmtDate($to) . ')';
        }
        if ($em && $em !== 'all' && isset(EM_MEETINGS[$em])) {
            $w = em_filter_window($em, $year);
            if ($w && empty($w['empty'])) {
                return 'Achieved (' . $fmtDate($w['from']) . ' to ' . $fmtDate($w['to']) . ')';
            }
            return 'Achieved (' . (EM_MEETINGS[$em] ?? $em) . ')';
        }
        return 'Achieved';
    }

    return $label;
}

function template_resolve_columns(array $columns, ?string $year = null, ?string $em = null, ?string $from = null, ?string $to = null): array
{
    foreach ($columns as &$c) {
        $c['label'] = template_resolve_column_label($c, $year, $em, $from, $to);
    }
    unset($c);
    return $columns;
}

function template_columns(?string $year = null, ?string $em = null, bool $resolve = true, ?string $from = null, ?string $to = null): array
{
    $cols = db()->query('SELECT * FROM report_columns ORDER BY sort_order, id')->fetchAll();
    if ($resolve) {
        return template_resolve_columns($cols, $year ?: active_academic_year(), $em, $from, $to);
    }
    return $cols;
}

function template_label_columns(): array
{
    return array_values(array_filter(template_columns(), fn($c) => ($c['source'] ?? 'label') === 'label'));
}

function target_data_fields(): array
{
    return [
        'fixed_text'     => 'Fixed (text, e.g. "10 Lakhs")',
        'target_value'   => 'Fixed (number)',
        'achieved_p1'    => 'Achieved — period 1',
        'achieved_p2'    => 'Achieved — period 2',
        'achieved_value' => 'Achieved (number)',
        'coordinator'    => 'Coordinator',
        'remarks'        => 'Progress / Remarks',
    ];
}

function template_rows(): array
{
    $rows = db()->query('SELECT * FROM report_rows ORDER BY sort_order, id')->fetchAll();
    foreach ($rows as &$r) {
        $decoded    = json_decode((string) ($r['cells'] ?? ''), true);
        $r['cells'] = is_array($decoded) ? $decoded : [];
    }
    return $rows;
}

function template_make_key(string $label): string
{
    $base = preg_replace('/[^a-z0-9]+/', '_', strtolower(trim($label)));
    $base = trim((string) $base, '_') ?: 'col';

    $existing = db()->query('SELECT col_key FROM report_columns')->fetchAll(PDO::FETCH_COLUMN);
    $key = $base;
    $n   = 2;
    while (in_array($key, $existing, true)) {
        $key = $base . '_' . $n++;
    }
    return $key;
}

function template_norm_source(string $source, ?string $field): array
{
    $source = $source === 'data' ? 'data' : 'label';
    if ($source === 'data') {
        $field = array_key_exists((string) $field, target_data_fields()) ? (string) $field : 'fixed_text';
    } else {
        $field = null;
    }
    return [$source, $field];
}

function template_column_add(string $label, int $width, string $align, string $source = 'label', ?string $field = null): array
{
    $label = trim($label);
    if ($label === '') {
        return [false, 'A column needs a name.'];
    }
    $align = in_array($align, ['left', 'center', 'right'], true) ? $align : 'left';
    $width = max(3, min(60, $width ?: 12));
    [$source, $field] = template_norm_source($source, $field);
    $next  = (int) db()->query('SELECT COALESCE(MAX(sort_order),0)+1 FROM report_columns')->fetchColumn();

    $stmt = db()->prepare('INSERT INTO report_columns (col_key, label, width, align, source, field, sort_order) VALUES (?,?,?,?,?,?,?)');
    $stmt->execute([template_make_key($label), $label, $width, $align, $source, $field, $next]);
    return [true, 'Column added.'];
}

function template_column_update(int $id, string $label, int $width, string $align, string $source = 'label', ?string $field = null): array
{
    $label = trim($label);
    if ($label === '') {
        return [false, 'A column needs a name.'];
    }
    $align = in_array($align, ['left', 'center', 'right'], true) ? $align : 'left';
    $width = max(3, min(60, $width ?: 12));
    [$source, $field] = template_norm_source($source, $field);

    $stmt = db()->prepare('UPDATE report_columns SET label=?, width=?, align=?, source=?, field=? WHERE id=?');
    $stmt->execute([$label, $width, $align, $source, $field, $id]);
    return [true, 'Column updated.'];
}

function template_column_delete(int $id): array
{
    if ((int) db()->query('SELECT COUNT(*) FROM report_columns')->fetchColumn() <= 1) {
        return [false, 'The report needs at least one column.'];
    }
    db()->prepare('DELETE FROM report_columns WHERE id=?')->execute([$id]);
    return [true, 'Column removed.'];
}

function template_move(string $table, int $id, string $dir): array
{
    if (!in_array($table, ['report_rows', 'report_columns'], true)) {
        return [false, 'Invalid table.'];
    }
    if (!in_array($dir, ['up', 'down'], true)) {
        return [false, 'Invalid direction.'];
    }
    $pdo = db();
    $stmt = $pdo->prepare("SELECT id, sort_order FROM `$table` WHERE id=?");
    $stmt->execute([$id]);
    $cur = $stmt->fetch();
    if (!$cur) {
        return [false, 'Not found.'];
    }

    $op   = $dir === 'up' ? '<' : '>';
    $ord  = $dir === 'up' ? 'DESC' : 'ASC';
    $find = $pdo->prepare("SELECT id, sort_order FROM `$table` WHERE sort_order $op ? ORDER BY sort_order $ord, id $ord LIMIT 1");
    $find->execute([$cur['sort_order']]);
    $swap = $find->fetch();
    if (!$swap) {
        return [true, ''];   
    }

    $upd = $pdo->prepare("UPDATE `$table` SET sort_order=? WHERE id=?");
    $upd->execute([$swap['sort_order'], $cur['id']]);
    $upd->execute([$cur['sort_order'], $swap['id']]);
    return [true, ''];
}

function template_reorder(string $table, array $ids): array
{
    if (!in_array($table, ['report_rows', 'report_columns'], true)) {
        return [false, 'Invalid table.'];
    }
    if (empty($ids)) {
        return [false, 'No items to reorder.'];
    }
    $pdo = db();
    $stmt = $pdo->prepare("UPDATE `$table` SET sort_order = ? WHERE id = ?");
    $pdo->beginTransaction();
    try {
        $order = 1;
        foreach ($ids as $id) {
            $id = (int) $id;
            if ($id > 0) {
                $stmt->execute([$order++, $id]);
            }
        }
        $pdo->commit();
        return [true, 'Order updated.'];
    } catch (\Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return [false, 'Failed to update order: ' . $e->getMessage()];
    }
}

function template_row_add(array $cells): array
{
    $next = (int) db()->query('SELECT COALESCE(MAX(sort_order),0)+1 FROM report_rows')->fetchColumn();
    $stmt = db()->prepare('INSERT INTO report_rows (sort_order, cells) VALUES (?,?)');
    $stmt->execute([$next, json_encode(template_clean_cells($cells), JSON_UNESCAPED_UNICODE)]);
    return [true, 'Row added.'];
}

function template_row_update(int $id, array $cells): array
{
    $stmt = db()->prepare('UPDATE report_rows SET cells=? WHERE id=?');
    $stmt->execute([json_encode(template_clean_cells($cells), JSON_UNESCAPED_UNICODE), $id]);
    return [true, 'Row saved.'];
}

function template_row_delete(int $id): array
{
    db()->prepare('DELETE FROM report_rows WHERE id=?')->execute([$id]);
    return [true, 'Row removed.'];
}

function template_clean_cells(array $cells): array
{
    $clean = [];
    foreach (template_label_columns() as $c) {
        $k = $c['col_key'];
        if (isset($cells[$k]) && trim((string) $cells[$k]) !== '') {
            $clean[$k] = (string) $cells[$k];
        }
    }
    return $clean;
}
