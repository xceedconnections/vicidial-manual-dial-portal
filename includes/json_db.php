<?php
require_once __DIR__ . '/config.php';

function ensure_data_dir()
{
    if (!is_dir(DATA_DIR)) {
        mkdir(DATA_DIR, 0755, true);
    }
    if (!file_exists(CDR_FILE)) {
        file_put_contents(CDR_FILE, "[]\n", LOCK_EX);
    }
    if (!file_exists(USERS_FILE)) {
        $default = [
            [
                'username' => 'admin',
                'password' => password_hash('admin123', PASSWORD_DEFAULT),
                'name' => 'Administrator',
                'role' => 'admin',
            ],
        ];
        file_put_contents(USERS_FILE, json_encode($default, JSON_PRETTY_PRINT) . "\n", LOCK_EX);
    }
    if (!file_exists(SETTINGS_FILE)) {
        $settings = [
            'portal_title' => PORTAL_NAME,
            'timezone' => date_default_timezone_get(),
        ];
        file_put_contents(SETTINGS_FILE, json_encode($settings, JSON_PRETTY_PRINT) . "\n", LOCK_EX);
    }
}

function json_read($file)
{
    ensure_data_dir();
    if (!is_readable($file)) {
        return [];
    }
    $fp = fopen($file, 'r');
    if (!$fp) {
        return [];
    }
    flock($fp, LOCK_SH);
    $raw = stream_get_contents($fp);
    flock($fp, LOCK_UN);
    fclose($fp);
    $data = json_decode($raw ?: '[]', true);
    return is_array($data) ? $data : [];
}

function json_write($file, array $data)
{
    ensure_data_dir();
    $fp = fopen($file, 'c+');
    if (!$fp) {
        return false;
    }
    flock($fp, LOCK_EX);
    ftruncate($fp, 0);
    rewind($fp);
    fwrite($fp, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
    fflush($fp);
    flock($fp, LOCK_UN);
    fclose($fp);
    return true;
}

function cdr_all()
{
    $rows = json_read(CDR_FILE);
    usort($rows, function ($a, $b) {
        return strcmp($b['start_time'] ?? '', $a['start_time'] ?? '');
    });
    return $rows;
}

function cdr_save_all(array $rows)
{
    return json_write(CDR_FILE, array_values($rows));
}

function cdr_upsert(array $cdr)
{
    $rows = json_read(CDR_FILE);
    $found = false;
    foreach ($rows as $i => $row) {
        if (($row['uniqueid'] ?? '') === ($cdr['uniqueid'] ?? '')) {
            $rows[$i] = array_merge($row, $cdr);
            $found = true;
            break;
        }
    }
    if (!$found) {
        $rows[] = $cdr;
    }
    return cdr_save_all($rows);
}

function cdr_find($uniqueid)
{
    foreach (json_read(CDR_FILE) as $row) {
        if (($row['uniqueid'] ?? '') === $uniqueid) {
            return $row;
        }
    }
    return null;
}

function normalize_status($dialstatus, $hangup_source = '')
{
    $ds = strtoupper(trim((string) $dialstatus));
    switch ($ds) {
        case 'ANSWER':
        case 'ANSWERED':
            return 'CONNECTED';
        case 'CANCEL':
        case 'CANCELLED':
            return 'CANCELLED';
        case 'BUSY':
            return 'BUSY';
        case 'NOANSWER':
        case 'NO ANSWER':
            return 'NOANSWER';
        case 'CONGESTION':
        case 'CHANUNAVAIL':
        case 'FAILED':
            return 'FAILED';
        default:
            if ($ds === '' || $ds === 'UNKNOWN') {
                return 'FAILED';
            }
            return $ds;
    }
}

function status_badge_class($status)
{
    switch (strtoupper($status)) {
        case 'CONNECTED':
            return 'ok';
        case 'CANCELLED':
            return 'warn';
        case 'BUSY':
        case 'NOANSWER':
            return 'mute';
        default:
            return 'bad';
    }
}

/**
 * Resolve recording UI state for a CDR row.
 * Returns: available | deleted | missing | none | failed
 * When Vicidial cron removes the file, persist recording_status=deleted.
 */
function recording_state(array $row)
{
    $path = trim((string) ($row['recording'] ?? ''));
    $explicit = strtolower((string) ($row['recording_status'] ?? ''));
    if ($explicit === 'deleted') {
        return 'deleted';
    }
    if ($path === '' || $explicit === 'none') {
        return 'none';
    }

    $resolved = resolve_recording_path($row);
    if ($resolved !== '' && is_file($resolved) && filesize($resolved) > 500) {
        return 'available';
    }

    // Path was set but file is gone (Vicidial cleanup cron) → mark deleted
    if ($path !== '' || $explicit === 'ok' || $explicit === 'pending') {
        mark_recording_deleted($row['uniqueid'] ?? '');
        return 'deleted';
    }
    if ($explicit === 'failed' || $explicit === 'missing') {
        return $explicit;
    }
    return 'missing';
}

/** Find a playable recording path for a CDR row (MP3 preferred). */
function resolve_recording_path(array $row)
{
    $path = trim((string) ($row['recording'] ?? ''));
    $candidates = [];
    if ($path !== '') {
        $candidates[] = $path;
        if (preg_match('/\.wav$/i', $path)) {
            $asMp3 = preg_replace('/\.wav$/i', '.mp3', $path);
            $candidates[] = RECORDING_MP3 . '/' . basename($asMp3);
            $candidates[] = $asMp3;
        }
        $base = preg_replace('/\.(wav|mp3)$/i', '', basename($path));
        $candidates[] = RECORDING_MP3 . '/' . $base . '.mp3';
        $candidates[] = RECORDING_MP3 . '/' . $base . '-all.mp3';
    }
    $uid = trim((string) ($row['uniqueid'] ?? ''));
    if ($uid !== '') {
        foreach (glob(RECORDING_MP3 . '/*' . $uid . '*.mp3') ?: [] as $g) {
            $candidates[] = $g;
        }
    }
    foreach ($candidates as $cand) {
        if ($cand && is_file($cand) && filesize($cand) > 500) {
            return $cand;
        }
    }
    return '';
}

function mark_recording_deleted($uniqueid)
{
    $uniqueid = trim((string) $uniqueid);
    if ($uniqueid === '') {
        return;
    }
    $rows = json_read(CDR_FILE);
    $changed = false;
    foreach ($rows as $i => $row) {
        if (($row['uniqueid'] ?? '') !== $uniqueid) {
            continue;
        }
        if (($row['recording_status'] ?? '') === 'deleted') {
            return;
        }
        $rows[$i]['recording_status'] = 'deleted';
        $rows[$i]['recording_deleted_at'] = date('Y-m-d H:i:s');
        $changed = true;
        break;
    }
    if ($changed) {
        cdr_save_all($rows);
    }
}

function cdr_maybe_unlink_recording(array $row)
{
    foreach (['recording', 'recording_wav'] as $k) {
        $p = $row[$k] ?? '';
        if (!$p || !is_file($p)) {
            continue;
        }
        $real = realpath($p) ?: $p;
        if (strpos($real, '/var/spool/asterisk/monitor/direct') === 0
            || strpos($real, '/var/spool/asterisk/monitorDONE/MP3') === 0
            || strpos($real, '/var/spool/asterisk/monitorDONE/ORIG') === 0) {
            @unlink($real);
        }
    }
}

function cdr_delete_by_uniqueid($uniqueid, $deleteFile = false)
{
    $uniqueid = trim((string) $uniqueid);
    if ($uniqueid === '') {
        return 0;
    }
    return cdr_delete_many([$uniqueid], $deleteFile);
}

/** Delete many CDR rows by uniqueid. Returns count removed. */
function cdr_delete_many(array $uniqueids, $deleteFile = false)
{
    $want = [];
    foreach ($uniqueids as $id) {
        $id = trim((string) $id);
        if ($id !== '' && preg_match('/^[0-9.]+$/', $id)) {
            $want[$id] = true;
        }
    }
    if (!$want) {
        return 0;
    }
    $rows = json_read(CDR_FILE);
    $out = [];
    $removed = 0;
    foreach ($rows as $row) {
        $uid = $row['uniqueid'] ?? '';
        if (isset($want[$uid])) {
            if ($deleteFile) {
                cdr_maybe_unlink_recording($row);
            }
            $removed++;
            continue;
        }
        $out[] = $row;
    }
    if ($removed > 0) {
        cdr_save_all($out);
    }
    return $removed;
}

/** Delete all portal CDRs (optionally matching filters). Returns count removed. */
function cdr_delete_by_filters(array $filters, $deleteFile = false)
{
    $hasFilter = false;
    foreach (['agent', 'status', 'date_from', 'date_to', 'q'] as $k) {
        if (!empty($filters[$k])) {
            $hasFilter = true;
            break;
        }
    }
    $targets = $hasFilter ? filter_cdrs($filters) : cdr_all();
    $ids = [];
    foreach ($targets as $row) {
        if (!empty($row['uniqueid'])) {
            $ids[] = $row['uniqueid'];
        }
    }
    return cdr_delete_many($ids, $deleteFile);
}

function format_duration($seconds)
{
    $seconds = (int) $seconds;
    if ($seconds < 0) {
        $seconds = 0;
    }
    $h = intdiv($seconds, 3600);
    $m = intdiv($seconds % 3600, 60);
    $s = $seconds % 60;
    if ($h > 0) {
        return sprintf('%d:%02d:%02d', $h, $m, $s);
    }
    return sprintf('%02d:%02d', $m, $s);
}

function filter_cdrs(array $filters)
{
    $rows = cdr_all();
    $out = [];
    foreach ($rows as $row) {
        $agent = $row['agent'] ?? '';
        $dest = $row['destination'] ?? '';
        $status = $row['status'] ?? '';
        $start = $row['start_time'] ?? '';
        $day = substr($start, 0, 10);

        if (!empty($filters['agent']) && $filters['agent'] !== $agent) {
            continue;
        }
        if (!empty($filters['status']) && $filters['status'] !== $status) {
            continue;
        }
        if (!empty($filters['date_from']) && $day < $filters['date_from']) {
            continue;
        }
        if (!empty($filters['date_to']) && $day > $filters['date_to']) {
            continue;
        }
        if (!empty($filters['q'])) {
            $q = strtolower($filters['q']);
            $hay = strtolower($agent . ' ' . $dest . ' ' . $status . ' ' . ($row['uniqueid'] ?? ''));
            if (strpos($hay, $q) === false) {
                continue;
            }
        }
        $out[] = $row;
    }
    return $out;
}

function summarize_cdrs(array $rows)
{
    $summary = [
        'total' => 0,
        'connected' => 0,
        'cancelled' => 0,
        'failed' => 0,
        'busy' => 0,
        'noanswer' => 0,
        'talk_seconds' => 0,
        'by_agent' => [],
        'by_date' => [],
    ];
    foreach ($rows as $row) {
        $summary['total']++;
        $st = strtoupper($row['status'] ?? '');
        if ($st === 'CONNECTED') {
            $summary['connected']++;
        } elseif ($st === 'CANCELLED') {
            $summary['cancelled']++;
        } elseif ($st === 'BUSY') {
            $summary['busy']++;
        } elseif ($st === 'NOANSWER') {
            $summary['noanswer']++;
        } else {
            $summary['failed']++;
        }
        $dur = (int) ($row['billsec'] ?? $row['duration'] ?? 0);
        $summary['talk_seconds'] += $dur;

        $agent = $row['agent'] ?? 'unknown';
        if (!isset($summary['by_agent'][$agent])) {
            $summary['by_agent'][$agent] = [
                'agent' => $agent,
                'total' => 0,
                'connected' => 0,
                'cancelled' => 0,
                'failed' => 0,
                'talk_seconds' => 0,
            ];
        }
        $summary['by_agent'][$agent]['total']++;
        if ($st === 'CONNECTED') {
            $summary['by_agent'][$agent]['connected']++;
        } elseif ($st === 'CANCELLED') {
            $summary['by_agent'][$agent]['cancelled']++;
        } else {
            $summary['by_agent'][$agent]['failed']++;
        }
        $summary['by_agent'][$agent]['talk_seconds'] += $dur;

        $day = substr($row['start_time'] ?? '', 0, 10);
        if ($day === '') {
            $day = 'unknown';
        }
        if (!isset($summary['by_date'][$day])) {
            $summary['by_date'][$day] = [
                'date' => $day,
                'total' => 0,
                'connected' => 0,
                'cancelled' => 0,
                'failed' => 0,
                'talk_seconds' => 0,
            ];
        }
        $summary['by_date'][$day]['total']++;
        if ($st === 'CONNECTED') {
            $summary['by_date'][$day]['connected']++;
        } elseif ($st === 'CANCELLED') {
            $summary['by_date'][$day]['cancelled']++;
        } else {
            $summary['by_date'][$day]['failed']++;
        }
        $summary['by_date'][$day]['talk_seconds'] += $dur;
    }
    krsort($summary['by_date']);
    ksort($summary['by_agent']);
    return $summary;
}
