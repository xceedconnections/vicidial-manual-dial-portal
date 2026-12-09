<?php
/**
 * CDR ingest endpoint for Asterisk AGI (JSON file only — no Vicidial DB).
 * Auth: X-Portal-Token or token= query/body matching data/ingest_token.txt
 */
require_once dirname(__DIR__) . '/includes/json_db.php';
ensure_data_dir();

header('Content-Type: application/json');

$tokenFile = DATA_DIR . '/ingest_token.txt';
if (!is_file($tokenFile)) {
    $token = bin2hex(random_bytes(16));
    file_put_contents($tokenFile, $token . "\n", LOCK_EX);
} else {
    $token = trim(file_get_contents($tokenFile));
}

$provided = $_SERVER['HTTP_X_PORTAL_TOKEN'] ?? ($_POST['token'] ?? ($_GET['token'] ?? ''));
if (!hash_equals($token, (string) $provided)) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'unauthorized']);
    exit;
}

$raw = file_get_contents('php://input');
$payload = json_decode($raw, true);
if (!is_array($payload)) {
    $payload = $_POST;
}

$event = strtolower(trim($payload['event'] ?? 'start'));
$uniqueid = trim($payload['uniqueid'] ?? '');
if ($uniqueid === '') {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'uniqueid required']);
    exit;
}

$now = date('Y-m-d H:i:s');
$existing = cdr_find($uniqueid) ?: [];

if ($event === 'start') {
    $cdr = array_merge($existing, [
        'uniqueid' => $uniqueid,
        'agent' => preg_replace('/\D/', '', $payload['agent'] ?? ($existing['agent'] ?? '')),
        'destination' => preg_replace('/\D/', '', $payload['destination'] ?? ($existing['destination'] ?? '')),
        'start_time' => $payload['start_time'] ?? ($existing['start_time'] ?? $now),
        'status' => 'DIALING',
        'dialstatus' => '',
        'duration' => 0,
        'billsec' => 0,
        'recording' => $payload['recording'] ?? ($existing['recording'] ?? ''),
        'channel' => $payload['channel'] ?? ($existing['channel'] ?? ''),
        'updated_at' => $now,
    ]);
} else {
    $dialstatus = $payload['dialstatus'] ?? ($existing['dialstatus'] ?? '');
    $status = normalize_status($dialstatus);
    $duration = (int) ($payload['duration'] ?? 0);
    $billsec = (int) ($payload['billsec'] ?? 0);
    if ($billsec <= 0 && strtoupper((string) $dialstatus) === 'ANSWER') {
        $billsec = $duration;
    }
    $cdr = array_merge($existing, [
        'uniqueid' => $uniqueid,
        'agent' => preg_replace('/\D/', '', $payload['agent'] ?? ($existing['agent'] ?? '')),
        'destination' => preg_replace('/\D/', '', $payload['destination'] ?? ($existing['destination'] ?? '')),
        'end_time' => $payload['end_time'] ?? $now,
        'status' => $status,
        'dialstatus' => $dialstatus,
        'duration' => $duration,
        'billsec' => $billsec,
        'recording' => $payload['recording'] ?? ($existing['recording'] ?? ''),
        'hangupcause' => $payload['hangupcause'] ?? ($existing['hangupcause'] ?? ''),
        'updated_at' => $now,
    ]);
    if (empty($cdr['start_time'])) {
        $cdr['start_time'] = $now;
    }
}

cdr_upsert($cdr);
echo json_encode(['ok' => true, 'uniqueid' => $uniqueid, 'status' => $cdr['status'] ?? '']);
