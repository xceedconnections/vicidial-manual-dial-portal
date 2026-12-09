<?php
require_once dirname(__DIR__) . '/includes/auth.php';
require_login();

$id = trim($_GET['id'] ?? '');
$action = trim($_GET['action'] ?? 'play');
if ($id === '' || !preg_match('/^[0-9.]+$/', $id)) {
    http_response_code(400);
    echo 'Invalid id';
    exit;
}

$cdr = cdr_find($id);
$path = $cdr ? resolve_recording_path($cdr) : '';

if ($path === '' || !is_file($path)) {
    http_response_code(404);
    echo 'Recording not found';
    exit;
}

$realRec = realpath($path);
if ($realRec === false) {
    http_response_code(404);
    echo 'Recording not found';
    exit;
}

$allowed = false;
foreach (RECORDING_ALLOWED_DIRS as $dir) {
    $realDir = realpath($dir);
    if ($realDir !== false && strpos($realRec, $realDir) === 0) {
        $allowed = true;
        break;
    }
}
if (!$allowed) {
    http_response_code(403);
    echo 'Forbidden';
    exit;
}

$filename = basename($realRec);
$ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
$ctype = ($ext === 'mp3') ? 'audio/mpeg' : 'audio/wav';
$size = filesize($realRec);
$start = 0;
$end = $size - 1;
$httpStatus = 200;

if (isset($_SERVER['HTTP_RANGE']) && preg_match('/bytes=(\d*)-(\d*)/', $_SERVER['HTTP_RANGE'], $m)) {
    if ($m[1] !== '') {
        $start = (int) $m[1];
    }
    if ($m[2] !== '') {
        $end = (int) $m[2];
    }
    if ($start > $end || $start >= $size) {
        http_response_code(416);
        header("Content-Range: bytes */$size");
        exit;
    }
    $httpStatus = 206;
}

$length = $end - $start + 1;
http_response_code($httpStatus);
header('Content-Type: ' . $ctype);
header('Accept-Ranges: bytes');
header('Content-Length: ' . $length);
if ($httpStatus === 206) {
    header("Content-Range: bytes $start-$end/$size");
}
if ($action === 'download') {
    header('Content-Disposition: attachment; filename="' . $filename . '"');
} else {
    header('Content-Disposition: inline; filename="' . $filename . '"');
}
header('Cache-Control: private, max-age=0, must-revalidate');

$fp = fopen($realRec, 'rb');
if ($fp === false) {
    http_response_code(500);
    echo 'Unable to read recording';
    exit;
}
if ($start > 0) {
    fseek($fp, $start);
}
$remaining = $length;
while ($remaining > 0 && !feof($fp)) {
    $chunk = fread($fp, min(8192, $remaining));
    if ($chunk === false || $chunk === '') {
        break;
    }
    echo $chunk;
    $remaining -= strlen($chunk);
}
fclose($fp);
exit;
