<?php
require_once __DIR__ . '/includes/auth.php';
ensure_data_dir();

if (!empty($_SESSION['user'])) {
    header('Location: dashboard.php');
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $user = trim($_POST['username'] ?? '');
    $pass = $_POST['password'] ?? '';
    if (attempt_login($user, $pass)) {
        header('Location: dashboard.php');
        exit;
    }
    $error = 'Invalid username or password.';
}

$clientIp = $_SERVER['REMOTE_ADDR'] ?? '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Login — <?= htmlspecialchars(PORTAL_NAME) ?></title>
  <link rel="stylesheet" href="assets/style.css">
</head>
<body>
  <div class="login-wrap">
    <div class="login-box login-box-wide">
      <h1>Direct Dial CDR</h1>
      <p>Admin portal for softphone extensions 8001–8010</p>

      <div class="login-tabs">
        <a class="active" href="login.php">Admin sign in</a>
        <a href="validate_ip.php">Validate IP</a>
      </div>

      <?php if ($error): ?><div class="error"><?= htmlspecialchars($error) ?></div><?php endif; ?>
      <form method="post" autocomplete="off">
        <label>Username
          <input type="text" name="username" required autofocus value="admin">
        </label>
        <label>Password
          <input type="password" name="password" required>
        </label>
        <button class="btn" type="submit">Sign in</button>
      </form>

      <div class="login-note">
        <strong>Softphone users:</strong> before dialing, validate your IP with your phone username/password
        (same as Vicidial) via <a href="validate_ip.php">Validate IP</a>
        or <a href="../access.php">access.php</a>.
        Your IP now: <code><?= htmlspecialchars($clientIp) ?></code>
      </div>
    </div>
  </div>
</body>
</html>
