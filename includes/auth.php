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
