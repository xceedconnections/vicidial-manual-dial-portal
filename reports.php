<?php
require_once __DIR__ . '/includes/layout.php';
require_login();

$date_from = trim($_GET['date_from'] ?? date('Y-m-d', strtotime('-7 days')));
$date_to = trim($_GET['date_to'] ?? date('Y-m-d'));
$agent = trim($_GET['agent'] ?? '');

$filters = [
    'date_from' => $date_from,
    'date_to' => $date_to,
    'agent' => $agent,
];
$rows = filter_cdrs($filters);
$sum = summarize_cdrs($rows);

render_header('Reports', 'reports');
?>
<div class="panel">
  <form class="filters" method="get">
    <label>From
      <input type="date" name="date_from" value="<?= h($date_from) ?>" required>
    </label>
    <label>To
      <input type="date" name="date_to" value="<?= h($date_to) ?>" required>
    </label>
    <label>Agent
      <select name="agent">
        <option value="">All agents</option>
        <?php foreach (AGENT_EXTENSIONS as $ext): ?>
          <option value="<?= h($ext) ?>" <?= $agent === $ext ? 'selected' : '' ?>><?= h($ext) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <button class="btn" type="submit">Run report</button>
  </form>

  <div class="cards">
    <div class="card"><div class="label">Numbers dialed</div><div class="value"><?= (int)$sum['total'] ?></div></div>
    <div class="card ok"><div class="label">Connected</div><div class="value"><?= (int)$sum['connected'] ?></div></div>
    <div class="card warn"><div class="label">Cancelled</div><div class="value"><?= (int)$sum['cancelled'] ?></div></div>
    <div class="card bad"><div class="label">Failed / Busy / NA</div><div class="value"><?= (int)($sum['failed'] + $sum['busy'] + $sum['noanswer']) ?></div></div>
    <div class="card"><div class="label">Total talk time</div><div class="value" style="font-size:20px"><?= h(format_duration($sum['talk_seconds'])) ?></div></div>
  </div>
</div>

<div class="panel">
  <h2>Date-wise</h2>
  <?php if (!$sum['by_date']): ?>
    <div class="empty">No data for this range.</div>
  <?php else: ?>
  <table>
    <thead>
      <tr>
        <th>Date</th>
        <th>Dialed</th>
        <th>Connected</th>
        <th>Cancelled</th>
        <th>Failed/Other</th>
        <th>Talk time</th>
      </tr>
    </thead>
    <tbody>
    <?php foreach ($sum['by_date'] as $d): ?>
      <tr>
        <td><?= h($d['date']) ?></td>
        <td><?= (int)$d['total'] ?></td>
        <td><?= (int)$d['connected'] ?></td>
        <td><?= (int)$d['cancelled'] ?></td>
        <td><?= (int)$d['failed'] ?></td>
        <td><?= h(format_duration($d['talk_seconds'])) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>
</div>

<div class="panel">
  <h2>Agent-wise</h2>
  <?php if (!$sum['by_agent']): ?>
    <div class="empty">No agent activity for this range.</div>
  <?php else: ?>
  <table>
    <thead>
      <tr>
        <th>Agent</th>
        <th>Numbers dialed</th>
        <th>Connected</th>
        <th>Cancelled</th>
        <th>Failed/Other</th>
        <th>Talk time</th>
      </tr>
    </thead>
    <tbody>
    <?php foreach ($sum['by_agent'] as $a): ?>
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
<?php render_footer(); ?>
