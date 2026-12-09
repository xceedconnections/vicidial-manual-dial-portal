<?php
require_once __DIR__ . '/includes/layout.php';
require_login();

$filters = [
    'agent' => trim($_GET['agent'] ?? ''),
    'status' => trim($_GET['status'] ?? ''),
    'date_from' => trim($_GET['date_from'] ?? ''),
    'date_to' => trim($_GET['date_to'] ?? ''),
    'q' => trim($_GET['q'] ?? ''),
];
$perPageOptions = [25, 50, 100];
$perPage = (int) ($_GET['per_page'] ?? 25);
if (!in_array($perPage, $perPageOptions, true)) {
    $perPage = 25;
}
$page = max(1, (int) ($_GET['page'] ?? 1));

$allFiltered = filter_cdrs($filters);
$filteredCount = count($allFiltered);
$totalAll = count(cdr_all());
$totalPages = max(1, (int) ceil($filteredCount / $perPage));
if ($page > $totalPages) {
    $page = $totalPages;
}
$offset = ($page - 1) * $perPage;
$rows = array_slice($allFiltered, $offset, $perPage);
$from = $filteredCount === 0 ? 0 : ($offset + 1);
$to = min($offset + count($rows), $filteredCount);

$queryBase = array_filter(array_merge($filters, ['per_page' => $perPage]), function ($v) {
    return $v !== '' && $v !== null;
});
$qs = http_build_query($queryBase);
$filterOnlyQs = http_build_query(array_filter($filters, function ($v) {
    return $v !== '';
}));
$filterActive = $filterOnlyQs !== '';

function cdr_page_url(array $base, $pageNum)
{
    $q = $base;
    $q['page'] = (int) $pageNum;
    return 'cdr.php?' . http_build_query($q);
}

render_header('CDR Log', 'cdr');
?>
<div class="panel">
  <?php if (isset($_GET['deleted'])): ?>
    <div class="error" style="background:rgba(47,158,139,.15);border-color:rgba(47,158,139,.4);color:#7be0c0">
      Deleted <?= (int) $_GET['deleted'] ?> CDR record(s).
    </div>
  <?php endif; ?>

  <form class="filters" method="get">
    <input type="hidden" name="page" value="1">
    <label>Agent
      <select name="agent">
        <option value="">All</option>
        <?php foreach (AGENT_EXTENSIONS as $ext): ?>
          <option value="<?= h($ext) ?>" <?= $filters['agent'] === $ext ? 'selected' : '' ?>><?= h($ext) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <label>Status
      <select name="status">
        <?php
        $statuses = ['' => 'All', 'CONNECTED' => 'Connected', 'CANCELLED' => 'Cancelled', 'BUSY' => 'Busy', 'NOANSWER' => 'No Answer', 'FAILED' => 'Failed'];
        foreach ($statuses as $val => $label):
        ?>
          <option value="<?= h($val) ?>" <?= $filters['status'] === $val ? 'selected' : '' ?>><?= h($label) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <label>From
      <input type="date" name="date_from" value="<?= h($filters['date_from']) ?>">
    </label>
    <label>To
      <input type="date" name="date_to" value="<?= h($filters['date_to']) ?>">
    </label>
    <label>Search
      <input type="text" name="q" placeholder="number / uniqueid" value="<?= h($filters['q']) ?>">
    </label>
    <label>Per page
      <select name="per_page">
        <?php foreach ($perPageOptions as $n): ?>
          <option value="<?= $n ?>" <?= $perPage === $n ? 'selected' : '' ?>><?= $n ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <button class="btn" type="submit">Filter</button>
    <a class="btn ghost" href="cdr.php">Reset</a>
  </form>

  <div class="cdr-toolbar">
    <p class="muted" style="margin:0">
      Showing <?= (int) $from ?>–<?= (int) $to ?> of <?= (int) $filteredCount ?><?= $filterActive ? ' filtered' : '' ?>
      (<?= (int) $totalAll ?> total) — connected talk time only
    </p>
    <?php if (is_admin()): ?>
    <div class="bulk-actions">
      <label class="chk"><input type="checkbox" name="with_file_global" id="withFileGlobal"> Also delete recording files</label>
      <button type="button" class="btn ghost" id="btnDeleteSelected">Delete selected</button>
      <?php if ($filterActive && $filteredCount): ?>
      <button type="button" class="btn ghost" id="btnDeleteFiltered">Delete filtered (<?= (int) $filteredCount ?>)</button>
      <?php endif; ?>
      <button type="button" class="btn ghost danger" id="btnDeleteAll">Delete all (<?= (int) $totalAll ?>)</button>
    </div>
    <?php endif; ?>
  </div>

  <?php if (!$rows): ?>
    <div class="empty">No CDRs match these filters.</div>
  <?php else: ?>
  <form method="post" action="api/delete_cdr.php" id="cdrBulkForm">
    <input type="hidden" name="mode" id="bulkMode" value="selected">
    <input type="hidden" name="with_file" id="bulkWithFile" value="">
    <input type="hidden" name="redirect" value="cdr.php<?= $qs !== '' ? ('?' . h($qs)) : '' ?>">
    <input type="hidden" name="agent" value="<?= h($filters['agent']) ?>">
    <input type="hidden" name="status" value="<?= h($filters['status']) ?>">
    <input type="hidden" name="date_from" value="<?= h($filters['date_from']) ?>">
    <input type="hidden" name="date_to" value="<?= h($filters['date_to']) ?>">
    <input type="hidden" name="q" value="<?= h($filters['q']) ?>">

  <table>
    <thead>
      <tr>
        <?php if (is_admin()): ?>
        <th style="width:36px"><input type="checkbox" id="checkAll" title="Select all on this page"></th>
        <?php endif; ?>
        <th>Call time</th>
        <th>Agent</th>
        <th>Dialed number</th>
        <th>Status</th>
        <th>Duration</th>
        <th>Recording</th>
        <th></th>
      </tr>
    </thead>
    <tbody>
    <?php foreach ($rows as $row):
      $uid = $row['uniqueid'] ?? '';
      $dialed = $row['destination'] ?? ($row['number'] ?? '');
      $talk = (int) ($row['billsec'] ?? $row['duration'] ?? 0);
      $recState = recording_state($row);
    ?>
      <tr>
        <?php if (is_admin()): ?>
        <td><input type="checkbox" class="row-check" name="ids[]" value="<?= h($uid) ?>"></td>
        <?php endif; ?>
        <td><?= h($row['start_time'] ?? '') ?></td>
        <td><?= h($row['agent'] ?? '') ?></td>
        <td><?= h($dialed) ?></td>
        <td><span class="badge <?= h(status_badge_class($row['status'] ?? '')) ?>"><?= h($row['status'] ?? '') ?></span></td>
        <td><?= h(format_duration($talk)) ?></td>
        <td>
          <?php if ($recState === 'available'): ?>
          <div class="rec-actions">
            <audio controls preload="none" src="api/recording.php?id=<?= urlencode($uid) ?>&action=play"></audio>
            <a class="btn ghost" href="api/recording.php?id=<?= urlencode($uid) ?>&action=download">Download</a>
          </div>
          <?php elseif ($recState === 'deleted'): ?>
            <span class="badge mute">Recording deleted</span>
          <?php elseif ($recState === 'missing' || $recState === 'failed'): ?>
            <span class="badge warn">Recording unavailable</span>
          <?php else: ?>
            <span class="muted">—</span>
          <?php endif; ?>
        </td>
        <td>
          <?php if (is_admin()): ?>
          <button class="btn ghost" type="submit"
            onclick="document.getElementById('oneId').value='<?= h($uid) ?>'; return confirm('Delete this CDR row?');"
            form="cdrOneForm" title="Delete CDR">Delete</button>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </form>

  <?php if ($totalPages > 1): ?>
  <nav class="pager" aria-label="CDR pagination">
    <?php if ($page > 1): ?>
      <a class="btn ghost" href="<?= h(cdr_page_url($queryBase, $page - 1)) ?>">Prev</a>
    <?php else: ?>
      <span class="btn ghost disabled">Prev</span>
    <?php endif; ?>

    <?php
    $window = 2;
    $start = max(1, $page - $window);
    $end = min($totalPages, $page + $window);
    if ($start > 1) {
        echo '<a class="btn ghost" href="' . h(cdr_page_url($queryBase, 1)) . '">1</a>';
        if ($start > 2) {
            echo '<span class="pager-gap">…</span>';
        }
    }
    for ($i = $start; $i <= $end; $i++) {
        if ($i === $page) {
            echo '<span class="btn pager-current">' . $i . '</span>';
        } else {
            echo '<a class="btn ghost" href="' . h(cdr_page_url($queryBase, $i)) . '">' . $i . '</a>';
        }
    }
    if ($end < $totalPages) {
        if ($end < $totalPages - 1) {
            echo '<span class="pager-gap">…</span>';
        }
        echo '<a class="btn ghost" href="' . h(cdr_page_url($queryBase, $totalPages)) . '">' . $totalPages . '</a>';
    }
    ?>

    <?php if ($page < $totalPages): ?>
      <a class="btn ghost" href="<?= h(cdr_page_url($queryBase, $page + 1)) ?>">Next</a>
    <?php else: ?>
      <span class="btn ghost disabled">Next</span>
    <?php endif; ?>
    <span class="muted pager-meta">Page <?= (int) $page ?> / <?= (int) $totalPages ?></span>
  </nav>
  <?php endif; ?>

  <?php if (is_admin()): ?>
  <form method="post" action="api/delete_cdr.php" id="cdrOneForm" style="display:none">
    <input type="hidden" name="mode" value="one">
    <input type="hidden" name="id" id="oneId" value="">
    <input type="hidden" name="redirect" value="cdr.php<?= $qs !== '' ? ('?' . h($qs)) : '' ?>">
  </form>
  <?php endif; ?>
  <?php endif; ?>
</div>
<?php if (is_admin()): ?>
<script>
(function () {
  var checkAll = document.getElementById('checkAll');
  var form = document.getElementById('cdrBulkForm');
  var mode = document.getElementById('bulkMode');
  var withFile = document.getElementById('bulkWithFile');
  var withGlobal = document.getElementById('withFileGlobal');
  if (!form) return;

  function syncWithFile() {
    withFile.value = withGlobal && withGlobal.checked ? '1' : '';
  }

  if (checkAll) {
    checkAll.addEventListener('change', function () {
      document.querySelectorAll('.row-check').forEach(function (c) { c.checked = checkAll.checked; });
    });
  }

  function selectedCount() {
    return document.querySelectorAll('.row-check:checked').length;
  }

  document.getElementById('btnDeleteSelected').addEventListener('click', function () {
    var n = selectedCount();
    if (!n) { alert('Select at least one CDR.'); return; }
    syncWithFile();
    if (!confirm('Delete ' + n + ' selected CDR(s)?')) return;
    mode.value = 'selected';
    form.submit();
  });

  var btnFiltered = document.getElementById('btnDeleteFiltered');
  if (btnFiltered) {
    btnFiltered.addEventListener('click', function () {
      syncWithFile();
      if (!confirm('Delete all CDRs matching the current filters (<?= (int) $filteredCount ?>)?')) return;
      mode.value = 'filtered';
      form.submit();
    });
  }

  document.getElementById('btnDeleteAll').addEventListener('click', function () {
    syncWithFile();
    if (!confirm('Delete ALL <?= (int) $totalAll ?> CDR records? This cannot be undone.')) return;
    if (!confirm('Confirm again: delete the entire portal CDR log?')) return;
    mode.value = 'all';
    form.submit();
  });
})();
</script>
<?php endif; ?>
<?php render_footer(); ?>
