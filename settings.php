<?php
require_once __DIR__ . '/includes/layout.php';
require_admin();

$msg = '';
$err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $result = change_portal_password(
        (string) ($_POST['current_password'] ?? ''),
        (string) ($_POST['new_password'] ?? ''),
        (string) ($_POST['confirm_password'] ?? '')
    );
    if ($result['ok']) {
        $msg = 'Password updated.';
    } else {
        $err = $result['error'];
    }
}

$user = current_user();
render_header('Settings', 'settings');
?>
<div class="panel" style="max-width:480px">
  <h2>Change portal password</h2>
  <p class="muted">Signed in as <strong><?= h($user['username'] ?? '') ?></strong></p>

  <?php if ($msg): ?>
    <div class="error" style="background:rgba(47,158,139,.15);border-color:rgba(47,158,139,.4);color:#7be0c0"><?= h($msg) ?></div>
  <?php endif; ?>
  <?php if ($err): ?>
    <div class="error"><?= h($err) ?></div>
  <?php endif; ?>

  <form method="post" autocomplete="off" class="settings-form">
    <label>Current password
      <input type="password" name="current_password" required>
    </label>
    <label>New password
      <input type="password" name="new_password" required minlength="6">
    </label>
    <label>Confirm new password
      <input type="password" name="confirm_password" required minlength="6">
    </label>
    <button class="btn" type="submit">Update password</button>
  </form>
</div>
<?php render_footer(); ?>
