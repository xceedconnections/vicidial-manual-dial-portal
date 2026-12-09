<?php
require_once __DIR__ . '/json_db.php';

function require_login()
{
    ensure_data_dir();
    if (empty($_SESSION['user'])) {
        header('Location: login.php');
        exit;
    }
}

function attempt_login($username, $password)
{
    ensure_data_dir();
    foreach (json_read(USERS_FILE) as $user) {
        if (($user['username'] ?? '') === $username && password_verify($password, $user['password'] ?? '')) {
            $_SESSION['user'] = [
                'username' => $user['username'],
                'name' => $user['name'] ?? $user['username'],
                'role' => $user['role'] ?? 'admin',
            ];
            return true;
        }
    }
    return false;
}

function current_user()
{
    return $_SESSION['user'] ?? null;
}

function is_admin()
{
    $u = current_user();
    return $u && (($u['role'] ?? '') === 'admin');
}

function require_admin()
{
    require_login();
    if (!is_admin()) {
        http_response_code(403);
        echo 'Admin only';
        exit;
    }
}

function logout_user()
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}

/**
 * Change password for the logged-in admin.
 * Returns [ok=>bool, error=>string]
 */
function change_portal_password($currentPassword, $newPassword, $confirmPassword)
{
    $u = current_user();
    if (!$u || ($u['role'] ?? '') !== 'admin') {
        return ['ok' => false, 'error' => 'Admin only.'];
    }
    $username = $u['username'] ?? '';
    if ($username === '') {
        return ['ok' => false, 'error' => 'Not logged in.'];
    }
    if ($newPassword === '' || strlen($newPassword) < 6) {
        return ['ok' => false, 'error' => 'New password must be at least 6 characters.'];
    }
    if ($newPassword !== $confirmPassword) {
        return ['ok' => false, 'error' => 'New password and confirmation do not match.'];
    }

    $rows = json_read(USERS_FILE);
    $found = false;
    foreach ($rows as $i => $row) {
        if (($row['username'] ?? '') !== $username) {
            continue;
        }
        if (!password_verify($currentPassword, $row['password'] ?? '')) {
            return ['ok' => false, 'error' => 'Current password is incorrect.'];
        }
        $rows[$i]['password'] = password_hash($newPassword, PASSWORD_DEFAULT);
        $found = true;
        break;
    }
    if (!$found) {
        return ['ok' => false, 'error' => 'User not found.'];
    }
    if (!json_write(USERS_FILE, $rows)) {
        return ['ok' => false, 'error' => 'Could not save password.'];
    }
    return ['ok' => true, 'error' => ''];
}
