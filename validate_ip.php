<?php
/**
 * Softphone IP validation — same Vicidial phone user/pass as /access.php.
 * Reuses dynportal includes so IP is logged via logvalidip() identically.
 */
require_once __DIR__ . '/includes/config.php';

$DYNPORTAL_ROOT = dirname(PORTAL_ROOT);
$loginstate = 0; // 0=none, 1=fail, 2=ok
$remoteip = $_SERVER['REMOTE_ADDR'] ?? '';
$error = '';
$okMsg = '';
$postedUser = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postedUser = trim($_POST['phone_user'] ?? '');
    $pass = (string) ($_POST['phone_pass'] ?? '');

    if ($postedUser === '' || $pass === '') {
        $loginstate = 1;
        $error = 'Enter your phone username and password.';
    } elseif (!is_dir($DYNPORTAL_ROOT . '/inc')) {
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
        if (validate_pw($postedUser, $pass)) {
            $loginstate = 2;
            logvalidip($postedUser, $remoteip, $usergroup);
            if (!empty($PORTAL_submitlocal) && (int) $PORTAL_submitlocal === 1 && preg_match('/^\d{1,3}(\.\d{1,3}){3}$/', $remoteip)) {
                @shell_exec('/usr/sbin/ipset add dynamiclist ' . escapeshellarg($remoteip) . ' 2>&1');
            }
            $okMsg = 'IP validated for ' . $remoteip . ' (user ' . $postedUser . '). You can use your softphone now.';
        } else {
            $loginstate = 1;
            $error = 'Login incorrect — IP was not validated.';
        }
        if ($cwd) {
            @chdir($cwd);
        }
    }
}

$tab = 'validate';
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
      <p>Validate your current IP with phone credentials (same as Vicidial / access.php)</p>

      <div class="login-tabs">
        <a href="login.php">Admin sign in</a>
        <a class="active" href="validate_ip.php">Validate IP</a>
      </div>

      <?php if ($loginstate === 2): ?>
        <div class="error" style="background:rgba(47,158,139,.15);border-color:rgba(47,158,139,.4);color:#7be0c0"><?= htmlspecialchars($okMsg) ?></div>
        <p class="muted" style="margin-top:12px">Your IP: <strong><?= htmlspecialchars($remoteip) ?></strong></p>
        <p class="muted"><a href="../access.php">Open original access.php</a> · <a href="validate_ip.php">Validate again</a></p>
      <?php else: ?>
        <?php if ($error): ?><div class="error"><?= htmlspecialchars($error) ?></div><?php endif; ?>
        <form method="post" autocomplete="off">
          <label>Phone / Vicidial username
            <input type="text" name="phone_user" required autofocus value="<?= htmlspecialchars($postedUser) ?>" placeholder="e.g. 8001">
          </label>
          <label>Phone password
            <input type="password" name="phone_pass" required placeholder="Same as softphone password">
          </label>
          <p class="muted" style="margin:0 0 10px;font-size:12px">Your current IP <strong><?= htmlspecialchars($remoteip) ?></strong> will be validated on success.</p>
          <button class="btn" type="submit">Validate my IP</button>
        </form>
        <p class="muted" style="margin-top:14px;font-size:12px">Uses the same check as <a href="../access.php">/access.php</a>.</p>
      <?php endif; ?>
    </div>
  </div>
</body>
</html>
