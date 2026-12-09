<?php
require_once __DIR__ . '/includes/auth.php';
ensure_data_dir();
if (!empty($_SESSION['user'])) {
    header('Location: dashboard.php');
} else {
    header('Location: login.php');
}
exit;
