<?php
require_once __DIR__ . '/inc/auth.php';
require_once __DIR__ . '/models/Announcement.php';
require_once __DIR__ . '/models/Department.php';

$user = require_role(['Admin']);
require_module('announcements-archive');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    if ((string) input('action') === 'restore') {
        [$ok, $msg] = announcement_restore_from_archive(
            (int) input('archive_id'),
            (int) $user['id'],
            (string) input('new_expires_at')
        );
        flash($ok ? 'success' : 'error', $msg);
    }

    // Back to the view the decision was made from. Only ordinary query
    // characters are carried over, so nothing can be smuggled into Location.
    $back      = '/announcements-archive.php';
    $backInput = (string) input('back', '');

    if ($backInput !== '' && preg_match('/^[\w=&%.+\-:]+$/', $backInput)) {
        $back .= '?' . $backInput;
    }

    redirect($back);
}

announcement_sync_expired();

$archiveReady = announcements_archive_ready();

$sorts = [
    'archived_new' => 'Newest archived',
    'archived_old' => 'Oldest archived',
    'expiry_new'   => 'Newest expiry',
    'expiry_old'   => 'Oldest expiry',
    'title'        => 'Title (A–Z)',
];

$filters = [
    'search'         => trim((string) input('q', '')),
    'category'       => trim((string) input('category', '')),
    'department'     => trim((string) input('department', '')),
    'restore_status' => trim((string) input('state', '')),
    'archived_from'  => trim((string) input('from', '')),
    'archived_to'    => trim((string) input('to', '')),
    'sort'           => trim((string) input('sort', 'archived_new')),
    'page'           => (int) input('page', 1),
    'per_page'       => 10,
];

if (!isset($sorts[$filters['sort']]))                                 $filters['sort'] = 'archived_new';
if (!in_array($filters['restore_status'], ['Archived', 'Restored'], true)) $filters['restore_status'] = '';
if (!in_array($filters['category'], announcement_categories(), true))  $filters['category'] = '';

$list        = announcements_archive_list($filters);
$counts      = announcement_archive_counts();
$categories  = announcement_categories();
$departments = $archiveReady ? departments_all() : [];

$attachments = announcement_archive_attachments(array_column($list['rows'], 'original_announcement_id'));

$backQuery = http_build_query(array_filter([
    'q'          => $filters['search'],
    'category'   => $filters['category'],
    'department' => $filters['department'],
    'state'      => $filters['restore_status'],
    'from'       => $filters['archived_from'],
    'to'         => $filters['archived_to'],
    'sort'       => $filters['sort'] !== 'archived_new' ? $filters['sort'] : null,
    'page'       => $filters['page'] > 1 ? $filters['page'] : null,
]));

$activeFilters = ($filters['search'] !== '' ? 1 : 0) + ($filters['category'] !== '' ? 1 : 0)
               + ($filters['department'] !== '' ? 1 : 0) + ($filters['restore_status'] !== '' ? 1 : 0)
               + ($filters['archived_from'] !== '' ? 1 : 0) + ($filters['archived_to'] !== '' ? 1 : 0)
               + ($filters['sort'] !== 'archived_new' ? 1 : 0);

$fmt = static fn(?string $value): string => $value ? date('d-m-Y H:i', strtotime($value)) : '—';

$pageTitle  = 'Announcement Archive';
$breadcrumb = 'Announcement Archive';
require __DIR__ . '/inc/header.php';
?>

<div class="page-head">
  <div>
    <h1>Announcement Archive</h1>
    <div class="sub">Historical archive of expired announcements</div>
  </div>
  <div class="actions">
    <a class="btn btn-outline btn-sm" href="<?= e(url('announcements.php')) ?>">
      <?= icon('megaphone', 14) ?> Announcements
    </a>
  </div>
</div>

<div class="tabs" role="tablist">
  <a class="tab" href="<?= e(url('announcements.php')) ?>">
    <?= icon('megaphone', 15) ?> Announcements
  </a>
  <a class="tab active" href="<?= e(url('announcements-archive.php')) ?>">
    <?= icon('archive', 15) ?> Archive
  </a>
</div>

<?php if (!$archiveReady): ?>

  <!-- The archive table has not been created yet -->
  <div class="card">
    <div class="card-body">
      <div class="note-row">
        <div class="note-ic"><?= icon('alert-triangle', 16) ?></div>
        <div>
          <div class="fw-500">One setup step is left</div>
          <div class="card-sub">
            The announcement archive table has not been created yet. Run this once, from the
            <code>php-app</code> folder:
            <br><br>
            <code>mysql -u root -p <?= e(DB_NAME) ?> &lt; sql/announcements_archive.sql</code>
            <br><br>
            Until then announcements still expire exactly as before — nothing else in the portal
            is affected, and no announcement is lost.
          </div>
        </div>
      </div>
    </div>
  </div>

<?php else: ?>

  <!-- ======================= Summary cards ======================= -->
  <?php
    $cards = [
        ['Archived Announcements', $counts['total'],    'archive', 'brand'],
        ['Still Archived',         $counts['archived'], 'clock',   'navy'],
        ['Restored',               $counts['restored'], 'refresh', $counts['restored'] ? 'brand' : 'navy'],
    ];
  ?>
  <div class="stat-grid grid-4">
    <?php foreach ($cards as [$label, $value, $iconName, $tone]): ?>
      <div class="stat">
        <div class="stat-top">
          <div class="stat-label"><?= e($label) ?></div>
          <div class="stat-ic <?= $tone ?>"><?= icon($iconName) ?></div>
        </div>
        <div class="stat-value tabular"><?= (int) $value ?></div>
      </div>
    <?php endforeach; ?>
  </div>

  <!-- ======================= Search and filters ======================= -->
  <form method="get" class="fbar mt-5">
    <span class="fbar-title"><?= icon('filter', 14) ?> Filters</span>

    <label class="fb-field fb-search<?= $filters['search'] !== '' ? ' is-set' : '' ?>">
      <?= icon('search', 15) ?>
      <input type="search" name="q" value="<?= e($filters['search']) ?>"
             placeholder="Search title or message…" aria-label="Search the archive">
      <button type="submit" class="fb-go" title="Search" aria-label="Search"><?= icon('arrow-right', 14) ?></button>
    </label>

    <label class="fb-field<?= $filters['category'] !== '' ? ' is-set' : '' ?>"><span class="fb-k">Category</span>
      <select name="category" onchange="this.form.submit()">
        <option value="">All</option>
        <?php foreach ($categories as $category): ?>
          <option value="<?= e($category) ?>" <?= $filters['category'] === $category ? 'selected' : '' ?>><?= e($category) ?></option>
        <?php endforeach; ?>
      </select>
    </label>

    <label class="fb-field<?= $filters['department'] !== '' ? ' is-set' : '' ?>"><span class="fb-k">Department</span>
      <select name="department" onchange="this.form.submit()">
        <option value="">All</option>
        <?php foreach ($departments as $dept): ?>
          <?php $dname = is_array($dept) ? (string) ($dept['name'] ?? '') : (string) $dept; ?>
          <?php if ($dname === '') continue; ?>
          <option value="<?= e($dname) ?>" <?= $filters['department'] === $dname ? 'selected' : '' ?>><?= e($dname) ?></option>
        <?php endforeach; ?>
      </select>
    </label>

    <label class="fb-field<?= $filters['restore_status'] !== '' ? ' is-set' : '' ?>"><span class="fb-k">State</span>
      <select name="state" onchange="this.form.submit()">
        <option value="">All</option>
        <option value="Archived" <?= $filters['restore_status'] === 'Archived' ? 'selected' : '' ?>>Archived</option>
        <option value="Restored" <?= $filters['restore_status'] === 'Restored' ? 'selected' : '' ?>>Restored</option>
      </select>
    </label>

    <label class="fb-field<?= $filters['archived_from'] !== '' ? ' is-set' : '' ?>"><span class="fb-k">Archived from</span>
      <input type="date" name="from" value="<?= e($filters['archived_from']) ?>" onchange="this.form.submit()">
    </label>

    <label class="fb-field<?= $filters['archived_to'] !== '' ? ' is-set' : '' ?>"><span class="fb-k">to</span>
      <input type="date" name="to" value="<?= e($filters['archived_to']) ?>" onchange="this.form.submit()">
    </label>

    <label class="fb-field<?= $filters['sort'] !== 'archived_new' ? ' is-set' : '' ?>"><span class="fb-k">Sort</span>
      <select name="sort" onchange="this.form.submit()">
        <?php foreach ($sorts as $key => $label): ?>
          <option value="<?= e($key) ?>" <?= $filters['sort'] === $key ? 'selected' : '' ?>><?= e($label) ?></option>
        <?php endforeach; ?>
      </select>
    </label>

    <span class="fbar-end">
      <?php if ($activeFilters): ?>
        <span class="fbar-count"><?= (int) $activeFilters ?> active</span>
        <a class="fbar-clear" href="<?= e(url('announcements-archive.php')) ?>"><?= icon('x', 13) ?> Clear all</a>
      <?php else: ?>
        <span class="fbar-note">Newest archived first</span>
      <?php endif; ?>
    </span>
  </form>

  <?php if (empty($list['rows'])): ?>

    <div class="card">
      <div class="empty">
        <div class="ic"><?= icon('archive', 20) ?></div>
        <p><?= $activeFilters ? 'No archived announcements match these filters' : 'No expired announcements have been archived yet.' ?></p>
        <div class="note">
          <?php if ($activeFilters): ?>
            Try widening the search or clearing the filters.
          <?php else: ?>
            An announcement is copied here automatically once its expiry date passes.
          <?php endif; ?>
        </div>
      </div>
    </div>

  <?php else: ?>

    <div class="card">
      <div class="card-head">
        <div>
          <div class="card-title">Archived Announcements</div>
          <div class="card-sub">
            Copied here automatically when a notice expired &middot;
            showing <?= count($list['rows']) ?> of <?= (int) $list['total'] ?>
          </div>
        </div>
      </div>
      <style>
        .archive-list { display:flex; flex-direction:column; gap:0; }
        .archive-item {
          display:grid;
          grid-template-columns:1fr auto;
          align-items:center;
          gap:8px 16px;
          padding:14px 18px;
          border-bottom:1px solid var(--hairline);
          transition:background var(--dur) var(--ease);
        }
        .archive-item:last-child { border-bottom:none; }
        .archive-item:hover { background:var(--navy-50); }
        .archive-item-main { display:flex; flex-direction:column; gap:4px; min-width:0; }
        .archive-item-title {
          font-weight:600; font-size:13.5px; color:var(--ink);
          white-space:nowrap; overflow:hidden; text-overflow:ellipsis;
        }
        .archive-item-excerpt {
          font-size:12px; color:var(--ink-faint); line-height:1.4;
          white-space:nowrap; overflow:hidden; text-overflow:ellipsis;
        }
        .archive-item-meta {
          display:flex; flex-wrap:wrap; align-items:center; gap:6px 12px;
          font-size:11.5px; color:var(--ink-muted); margin-top:2px;
        }
        .archive-item-meta .sep { color:var(--hairline); }
        .archive-item-action { flex-shrink:0; }
        @media (max-width:600px) {
          .archive-item { grid-template-columns:1fr; }
          .archive-item-action { justify-self:start; margin-top:6px; }
        }
      </style>
      <div class="archive-list">
        <?php foreach ($list['rows'] as $row): ?>
          <?php
            $archiveId  = (int) $row['archive_id'];
            $originalId = (int) $row['original_announcement_id'];
            $restored   = $row['restore_status'] === 'Restored';
            $files      = $attachments[$originalId] ?? [];

            $payload = [
                'archive_id'   => $archiveId,
                'original_id'  => $originalId,
                'title'        => (string) $row['title'],
                'body'         => (string) $row['body'],
                'category'     => (string) $row['category'],
                'priority'     => (string) $row['priority'],
                'audience'     => (string) $row['audience'],
                'department'   => (string) ($row['department'] ?: 'All departments'),
                'status'       => (string) $row['original_status'],
                'published'    => $fmt($row['publish_at'] ?? null),
                'expires'      => $fmt($row['expires_at'] ?? null),
                'created'      => $fmt($row['created_at'] ?? null),
                'archived'     => $fmt($row['archived_at'] ?? null),
                'author'       => (string) ($row['created_by_name'] ?: 'Unknown'),
                'views'        => (int) $row['views'],
                'require_read' => (int) $row['require_read'] ? 'Yes' : 'No',
                'restored'     => $restored,
                'restored_at'  => $fmt($row['restored_at'] ?? null),
                'restored_by'  => (string) ($row['restored_by_name'] ?: ''),
                'restored_id'  => (int) ($row['restored_announcement_id'] ?? 0),
                'live'         => (int) $row['original_exists'] > 0,
                'needs_expiry' => announcement_archive_needs_expiry($row),
                'files'        => array_map(static fn($f) => [
                    'id'   => (int) $f['id'],
                    'name' => (string) $f['file_name'],
                    'size' => human_size((int) $f['size_bytes']),
                ], $files),
            ];
          ?>
          <div class="archive-item" id="ar-<?= $archiveId ?>">
            <div class="archive-item-main">
              <div class="archive-item-title" title="<?= e($row['title']) ?>"><?= e($row['title']) ?></div>
              <div class="archive-item-excerpt"><?= e(excerpt((string) $row['body'], 100)) ?></div>
              <div class="archive-item-meta">
                <span class="badge badge-neutral" style="font-size:10.5px;padding:2px 8px"><?= e($row['category']) ?></span>
                <span><?= e($row['department'] ?: 'All departments') ?></span>
                <span class="sep">·</span>
                <span>Expired <?= e($fmt($row['expires_at'] ?? null)) ?></span>
                <span class="sep">·</span>
                <span>Archived <?= e($fmt($row['archived_at'] ?? null)) ?></span>
                <span class="sep">·</span>
                <span class="badge badge-<?= $restored ? 'success' : 'warning' ?>" style="font-size:10.5px;padding:2px 8px"><?= $restored ? 'Restored' : 'Archived' ?></span>
              </div>
            </div>
            <div class="archive-item-action">
              <button type="button" class="btn btn-<?= $restored ? 'outline' : 'primary' ?> btn-sm"
                      onclick='archiveDetails(<?= htmlspecialchars(json_encode($payload, JSON_UNESCAPED_UNICODE), ENT_QUOTES) ?>)'>
                View Details
              </button>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>

    <?php if ($list['pages'] > 1): ?>
      <div class="pager">
        <?php for ($p = 1; $p <= $list['pages']; $p++): ?>
          <?php
            $pageQuery = http_build_query(array_filter([
                'q'          => $filters['search'],
                'category'   => $filters['category'],
                'department' => $filters['department'],
                'state'      => $filters['restore_status'],
                'from'       => $filters['archived_from'],
                'to'         => $filters['archived_to'],
                'sort'       => $filters['sort'] !== 'archived_new' ? $filters['sort'] : null,
                'page'       => $p > 1 ? $p : null,
            ]));
          ?>
          <a class="page-link <?= $p === $list['page'] ? 'active' : '' ?>"
             href="<?= e(url('announcements-archive.php' . ($pageQuery ? '?' . $pageQuery : ''))) ?>"><?= $p ?></a>
        <?php endfor; ?>
      </div>
    <?php endif; ?>

  <?php endif; ?>

  <!-- ======================= Details / restore dialog ======================= -->
  <dialog class="modal" id="archiveDlg" style="max-width:46rem">
    <form method="post" id="restoreForm">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="restore">
      <input type="hidden" name="archive_id" id="ad-archive-id">
      <input type="hidden" name="back" value="<?= e($backQuery) ?>">

      <div class="modal-head">
        <div>
          <h3 id="ad-title">Archived Announcement</h3>
          <div class="msub">Original announcement <span id="ad-orig" class="tabular"></span> &middot; historical archive copy</div>
        </div>
        <span class="badge" id="ad-state"></span>
      </div>

      <div class="modal-body">
        <div style="display:grid;grid-template-columns:140px 1fr;gap:9px 14px;font-size:13.5px">
          <div class="card-sub">Category</div>        <div id="ad-category"></div>
          <div class="card-sub">Priority</div>        <div id="ad-priority"></div>
          <div class="card-sub">Audience</div>        <div id="ad-audience"></div>
          <div class="card-sub">Department</div>      <div id="ad-department"></div>
          <div class="card-sub">Original status</div> <div id="ad-status"></div>
          <div class="card-sub">Created</div>         <div id="ad-created" class="tabular"></div>
          <div class="card-sub">Published</div>       <div id="ad-published" class="tabular"></div>
          <div class="card-sub">Expiry date</div>     <div id="ad-expires" class="tabular"></div>
          <div class="card-sub">Archived</div>        <div id="ad-archived" class="tabular"></div>
          <div class="card-sub">Created by</div>      <div id="ad-author"></div>
          <div class="card-sub">Views</div>           <div id="ad-views" class="tabular"></div>
          <div class="card-sub">Read required</div>   <div id="ad-require"></div>
        </div>

        <div style="margin-top:16px;padding-top:16px;border-top:1px solid var(--hairline)">
          <div class="card-sub" style="margin-bottom:6px">Message</div>
          <div id="ad-body" style="white-space:pre-wrap;font-size:13.5px;line-height:1.6"></div>
        </div>

        <div id="ad-files-wrap" style="margin-top:16px;padding-top:16px;border-top:1px solid var(--hairline);display:none">
          <div class="card-sub" style="margin-bottom:6px">Attachments</div>
          <div id="ad-files" style="display:flex;flex-direction:column;gap:6px;font-size:13px"></div>
        </div>

        <!-- Shown when the original announcement row has been deleted -->
        <div id="ad-gone" style="display:none;margin-top:16px">
          <div class="note-row">
            <div class="note-ic"><?= icon('info', 16) ?></div>
            <div class="card-sub">
              The original announcement has been deleted from the active table. Restoring will
              recreate it from this archive copy under a new announcement ID. Any files that were
              attached to the original were removed with it and cannot be brought back.
            </div>
          </div>
        </div>

        <!-- Already restored: read-only, and the form offers nothing -->
        <div id="ad-restored" style="display:none;margin-top:16px;padding-top:16px;border-top:1px solid var(--hairline)">
          <div style="display:grid;grid-template-columns:140px 1fr;gap:9px 14px;font-size:13.5px">
            <div class="card-sub">Restored</div>    <div id="ad-restored-at" class="tabular"></div>
            <div class="card-sub">Restored by</div> <div id="ad-restored-by"></div>
            <div class="card-sub">Restored as</div> <div id="ad-restored-id" class="tabular"></div>
          </div>
          <div class="card-sub" style="margin-top:10px">
            This archived announcement has already been restored. It is kept here permanently for
            the audit trail and cannot be restored a second time.
          </div>
        </div>

        <!-- Restore controls -->
        <div id="ad-actions" style="display:none;margin-top:18px;padding-top:16px;border-top:1px solid var(--hairline)">
          <div class="field" id="ad-expiry-field">
            <label for="ad-new-expiry">
              New expiry date <span class="req" id="ad-expiry-req">*</span>
            </label>
            <input class="input" type="datetime-local" name="new_expires_at" id="ad-new-expiry">
            <div class="card-sub" style="margin-top:5px" id="ad-expiry-note"></div>
          </div>
        </div>
      </div>

      <div class="modal-foot">
        <button type="button" class="btn btn-outline btn-sm" onclick="this.closest('dialog').close()">Close</button>
        <a class="btn btn-outline btn-sm" id="ad-open-live" href="#" style="display:none">Open announcement</a>
        <button type="submit" class="btn btn-primary btn-sm" id="ad-restore">
          <?= icon('refresh', 14) ?> Restore Announcement
        </button>
      </div>
    </form>
  </dialog>

  <script>  var ARCHIVE_DOWNLOAD = <?= json_encode(url('download.php?file=')) ?>;
  var ARCHIVE_VIEW     = <?= json_encode(url('announcements.php?view=')) ?>;

  function archiveDetails(d) {
    document.getElementById('ad-archive-id').value = d.archive_id;
    document.getElementById('ad-title').textContent = d.title;
    document.getElementById('ad-orig').textContent  = '#' + d.original_id;

    document.getElementById('ad-category').textContent   = d.category;
    document.getElementById('ad-priority').textContent   = d.priority;
    document.getElementById('ad-audience').textContent   = d.audience;
    document.getElementById('ad-department').textContent = d.department;
    document.getElementById('ad-status').textContent     = d.status;
    document.getElementById('ad-created').textContent    = d.created;
    document.getElementById('ad-published').textContent  = d.published;
    document.getElementById('ad-expires').textContent    = d.expires;
    document.getElementById('ad-archived').textContent   = d.archived;
    document.getElementById('ad-author').textContent     = d.author;
    document.getElementById('ad-views').textContent      = d.views;
    document.getElementById('ad-require').textContent    = d.require_read;
    document.getElementById('ad-body').textContent       = d.body;

    var badge = document.getElementById('ad-state');
    badge.textContent = d.restored ? 'Restored' : 'Archived';
    badge.className   = 'badge badge-' + (d.restored ? 'success' : 'warning');

    var filesWrap = document.getElementById('ad-files-wrap');
    var filesBox  = document.getElementById('ad-files');
    filesBox.textContent = '';

    if (d.files && d.files.length) {
      filesWrap.style.display = 'block';
      d.files.forEach(function (f) {
        var a = document.createElement('a');
        a.href = ARCHIVE_DOWNLOAD + f.id;
        a.textContent = f.name + ' (' + f.size + ')';
        filesBox.appendChild(a);
      });
    } else {
      filesWrap.style.display = 'none';
    }

    document.getElementById('ad-gone').style.display = d.live ? 'none' : 'block';

    var openLive = document.getElementById('ad-open-live');
    if (d.live) {
      openLive.style.display = 'inline-flex';
      openLive.href = ARCHIVE_VIEW + d.original_id;
    } else {
      openLive.style.display = 'none';
    }

    var restoredBox = document.getElementById('ad-restored');
    var actions     = document.getElementById('ad-actions');
    var restoreBtn  = document.getElementById('ad-restore');
    var expiry      = document.getElementById('ad-new-expiry');

    restoredBox.style.display = d.restored ? 'block' : 'none';
    actions.style.display     = d.restored ? 'none'  : 'block';
    restoreBtn.style.display  = d.restored ? 'none'  : 'inline-flex';
    expiry.disabled           = d.restored;

    if (d.restored) {
      document.getElementById('ad-restored-at').textContent = d.restored_at;
      document.getElementById('ad-restored-by').textContent = d.restored_by || 'Admin';
      document.getElementById('ad-restored-id').textContent = d.restored_id ? '#' + d.restored_id : '—';
    } else {
      expiry.value = '';

      var mustChoose = !!d.needs_expiry;
      expiry.required = mustChoose;

      var now = new Date(Date.now() - new Date().getTimezoneOffset() * 60000);
      expiry.min = now.toISOString().slice(0, 16);

      document.getElementById('ad-expiry-req').style.display = mustChoose ? 'inline' : 'none';
      document.getElementById('ad-expiry-note').textContent = mustChoose
        ? 'The original expiry date (' + d.expires + ') has passed. Choose a new expiry date before restoring.'
        : (d.expires === '—'
            ? 'This announcement had no expiry date and will be restored without one. Set a date here to give it one.'
            : 'The original expiry date (' + d.expires + ') is still in the future and will be kept. Set a date here to change it.');
    }

    document.getElementById('archiveDlg').showModal();
  }

  document.getElementById('restoreForm').addEventListener('submit', function (ev) {
    var expiry = document.getElementById('ad-new-expiry');

    if (expiry.required && expiry.value.trim() === '') {
      ev.preventDefault();
      expiry.focus();
      alert('The original expiry date has passed. Choose a new expiry date before restoring.');
      return;
    }

    if (expiry.value.trim() !== '' && new Date(expiry.value) <= new Date()) {
      ev.preventDefault();
      expiry.focus();
      alert('The new expiry date must be in the future.');
    }
  });
  </script>

<?php endif; ?>
<?php require __DIR__ . '/inc/footer.php'; ?>
