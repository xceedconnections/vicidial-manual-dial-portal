<?php
/**
 * One-click IP validation using fixed Vicidial user: access / access
 * Same backend as /access.php (validate_pw + logvalidip).
 */
require_once __DIR__ . '/includes/config.php';

/** Default validation account (Vicidial user) */
define('VALIDATE_USER', 'access');
define('VALIDATE_PASS', 'access');

$DYNPORTAL_ROOT = dirname(PORTAL_ROOT);
$loginstate = 0; // 0=none, 1=fail, 2=ok
$remoteip = $_SERVER['REMOTE_ADDR'] ?? '';
$error = '';
$okMsg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!is_dir($DYNPORTAL_ROOT . '/inc')) {
        $loginstate = 1;
        $error = 'IP validation is not available on this host.';
    } else {
        $cwd = getcwd();
        chdir($DYNPORTAL_ROOT);
        require_once $DYNPORTAL_ROOT . '/inc/defaults.inc.php';
        require_once $DYNPORTAL_ROOT . '/inc/dbconnect.inc.php';
        require_once $DYNPORTAL_ROOT . '/inc/functions.inc.php';

        if (!empty($PORTAL_incurdelay) && (int) $PORTAL_incurdelay > 0) {
            sleep((int) $PORTAL_incurdelay);
        }

        $usergroup = '';
        if (validate_pw(VALIDATE_USER, VALIDATE_PASS)) {
            $loginstate = 2;
            logvalidip(VALIDATE_USER, $remoteip, $usergroup);
            if (!empty($PORTAL_submitlocal) && (int) $PORTAL_submitlocal === 1 && preg_match('/^\d{1,3}(\.\d{1,3}){3}$/', $remoteip)) {
                @shell_exec('/usr/sbin/ipset add dynamiclist ' . escapeshellarg($remoteip) . ' 2>&1');
            }
            $okMsg = 'IP validated for ' . $remoteip . '. You can use your softphone now.';
        } else {
            $loginstate = 1;
            $error = 'Validation failed — check Vicidial user "' . VALIDATE_USER . '" is active.';
        }
        if ($cwd) {
            @chdir($cwd);
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Validate IP — <?= htmlspecialchars(PORTAL_NAME) ?></title>
  <link rel="stylesheet" href="assets/style.css">
</head>
<body>
  <div class="login-wrap">
    <div class="login-box login-box-wide">
      <h1>Direct Dial</h1>
      <p>Validate your current IP for softphone access</p>

      <div class="login-tabs">
        <a href="login.php">Admin sign in</a>
        <a class="active" href="validate_ip.php">Validate IP</a>
      </div>

      <?php if ($loginstate === 2): ?>
        <div class="error" style="background:rgba(47,158,139,.15);border-color:rgba(47,158,139,.4);color:#7be0c0"><?= htmlspecialchars($okMsg) ?></div>
        <p class="muted" style="margin-top:12px">Your IP: <strong><?= htmlspecialchars($remoteip) ?></strong></p>
        <p class="muted"><a href="validate_ip.php">Validate again</a></p>
      <?php else: ?>
        <?php if ($error): ?><div class="error"><?= htmlspecialchars($error) ?></div><?php endif; ?>
        <p class="muted" style="margin:0 0 14px">Your current IP: <strong><?= htmlspecialchars($remoteip) ?></strong></p>
        <form method="post">
          <button class="btn" type="submit" name="validate" value="1">Validate</button>
        </form>
      <?php endif; ?>
    </div>
  </div>
</body>
</html>
