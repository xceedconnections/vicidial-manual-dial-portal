<?php
require_once __DIR__ . '/auth.php';

function h($s)
{
    return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
}

function render_header($title, $active = '')
{
    $user = current_user();
    $name = $user['name'] ?? '';
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8">';
    echo '<meta name="viewport" content="width=device-width, initial-scale=1">';
    echo '<title>' . h($title) . ' — ' . h(PORTAL_NAME) . '</title>';
    echo '<link rel="stylesheet" href="assets/style.css">';
    echo '</head><body>';
    echo '<div class="app">';
    echo '<aside class="side">';
    echo '<div class="brand"><span class="brand-mark">DD</span><div><strong>Direct Dial</strong><small>CDR Portal</small></div></div>';
    echo '<nav>';
    $links = [
        'dashboard' => ['dashboard.php', 'Dashboard'],
        'cdr' => ['cdr.php', 'CDR Log'],
        'reports' => ['reports.php', 'Reports'],
    ];
    if (is_admin()) {
        $links['settings'] = ['settings.php', 'Settings'];
    }
    foreach ($links as $key => $info) {
        $cls = $active === $key ? ' class="active"' : '';
        echo '<a href="' . h($info[0]) . '"' . $cls . '>' . h($info[1]) . '</a>';
    }
    echo '</nav>';
    echo '<div class="side-foot"><div class="who">' . h($name) . '</div><a class="logout" href="logout.php">Logout</a></div>';
    echo '</aside><main class="main">';
    echo '<header class="top"><h1>' . h($title) . '</h1></header><div class="content">';
}

function render_footer()
{
    echo '</div></main></div></body></html>';
}
