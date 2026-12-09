<?php
require_once dirname(__DIR__) . '/includes/auth.php';
require_admin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo 'Method not allowed';
    exit;
}

$mode = trim($_POST['mode'] ?? 'one');
$withFile = !empty($_POST['with_file']);
$redirect = trim($_POST['redirect'] ?? 'cdr.php');
// Keep safe relative redirects inside portal
if ($redirect === '' || strpos($redirect, '..') !== false || preg_match('#^https?://#i', $redirect)) {
    $redirect = 'cdr.php';
}

$deleted = 0;

if ($mode === 'one') {
    $id = trim($_POST['id'] ?? '');
    if ($id === '' || !preg_match('/^[0-9.]+$/', $id)) {
        header('Location: ../cdr.php?err=invalid');
        exit;
    }
    $deleted = cdr_delete_by_uniqueid($id, $withFile);
} elseif ($mode === 'selected') {
    $ids = $_POST['ids'] ?? [];
    if (!is_array($ids)) {
        $ids = [];
    }
    $deleted = cdr_delete_many($ids, $withFile);
} elseif ($mode === 'filtered') {
    $filters = [
        'agent' => trim($_POST['agent'] ?? ''),
        'status' => trim($_POST['status'] ?? ''),
        'date_from' => trim($_POST['date_from'] ?? ''),
        'date_to' => trim($_POST['date_to'] ?? ''),
        'q' => trim($_POST['q'] ?? ''),
    ];
    $deleted = cdr_delete_by_filters($filters, $withFile);
} elseif ($mode === 'all') {
    $deleted = cdr_delete_by_filters([], $withFile);
} else {
    header('Location: ../cdr.php?err=invalid');
    exit;
}

$sep = (strpos($redirect, '?') === false) ? '?' : '&';
header('Location: ../' . ltrim($redirect, '/') . $sep . 'deleted=' . (int) $deleted);
exit;
