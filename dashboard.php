<?php
require_once __DIR__ . '/includes/layout.php';
require_login();

$today = date('Y-m-d');
$todayRows = filter_cdrs(['date_from' => $today, 'date_to' => $today]);
$allRows = cdr_all();
$todaySum = summarize_cdrs($todayRows);
$allSum = summarize_cdrs($allRows);

render_header('Dashboard', 'dashboard');
?>
<div class="cards">
  <div class="card"><div class="label">Dialed today</div><div class="value"><?= (int)$todaySum['total'] ?></div></div>
  <div class="card ok"><div class="label">Connected today</div><div class="value"><?= (int)$todaySum['connected'] ?></div></div>
  <div class="card warn"><div class="label">Cancelled today</div><div class="value"><?= (int)$todaySum['cancelled'] ?></div></div>
  <div class="card bad"><div class="label">Failed / other today</div><div class="value"><?= (int)($todaySum['failed'] + $todaySum['busy'] + $todaySum['noanswer']) ?></div></div>
  <div class="card"><div class="label">Talk time today</div><div class="value" style="font-size:20px"><?= h(format_duration($todaySum['talk_seconds'])) ?></div></div>
  <div class="card"><div class="label">All-time calls</div><div class="value"><?= (int)$allSum['total'] ?></div></div>
</div>

<div class="panel">
  <h2>Today — agent breakdown</h2>
  <?php if (!$todaySum['by_agent']): ?>
    <div class="empty">No direct dials logged today yet.</div>
  <?php else: ?>
  <table>
    <thead>
      <tr>
        <th>Agent</th>
        <th>Total</th>
        <th>Connected</th>
        <th>Cancelled</th>
        <th>Failed/Other</th>
        <th>Talk time</th>
      </tr>
    </thead>
    <tbody>
    <?php foreach ($todaySum['by_agent'] as $a): ?>
      <tr>
        <td><?= h($a['agent']) ?></td>
        <td><?= (int)$a['total'] ?></td>
        <td><?= (int)$a['connected'] ?></td>
        <td><?= (int)$a['cancelled'] ?></td>
        <td><?= (int)$a['failed'] ?></td>
        <td><?= h(format_duration($a['talk_seconds'])) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>
</div>

<div class="panel">
  <h2>Latest calls</h2>
  <?php
  $latest = array_slice($allRows, 0, 15);
  if (!$latest): ?>
    <div class="empty">No CDR records yet. Dial from Eyebeam/X-Lite (8001–8010) to populate logs.</div>
  <?php else: ?>
  <table>
    <thead>
      <tr>
        <th>Time</th>
        <th>Agent</th>
        <th>Number</th>
        <th>Status</th>
        <th>Duration</th>
      </tr>
    </thead>
    <tbody>
    <?php foreach ($latest as $row): ?>
      <tr>
        <td><?= h($row['start_time'] ?? '') ?></td>
        <td><?= h($row['agent'] ?? '') ?></td>
        <td><?= h($row['destination'] ?? ($row['number'] ?? '')) ?></td>
        <td><span class="badge <?= h(status_badge_class($row['status'] ?? '')) ?>"><?= h($row['status'] ?? '') ?></span></td>
        <td><?= h(format_duration((int)($row['billsec'] ?? $row['duration'] ?? 0))) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>
</div>
<?php render_footer(); ?>
