<?php
/**
 * Direct Dial CDR Portal — config (JSON storage, no Vicidial DB).
 * On a fresh server run: bash install/install.sh
 * (install.sh regenerates this file from answers).
 */
define('PORTAL_NAME', 'Direct Dial CDR Portal');
define('PORTAL_SLUG', 'lizaaz');
define('PORTAL_ROOT', dirname(__DIR__));

define(
    'DATA_DIR',
    getenv('DIRECT_DIAL_DATA_DIR') ?: (PORTAL_ROOT . '/data')
);

/** CDRs written by Asterisk AGI (Asterisk-writable path) */
define(
    'CDR_FILE',
    getenv('DIRECT_DIAL_CDR_FILE') ?: '/var/spool/asterisk/monitor/direct/cdrs.json'
);
define('USERS_FILE', DATA_DIR . '/users.json');
define('SETTINGS_FILE', DATA_DIR . '/settings.json');

/** Vicidial-compatible recording locations (cleanup cron uses monitorDONE) */
define('RECORDING_DONE', '/var/spool/asterisk/monitorDONE');
define('RECORDING_MP3', '/var/spool/asterisk/monitorDONE/MP3');
define('RECORDING_ORIG', '/var/spool/asterisk/monitorDONE/ORIG');
define('RECORDING_DIRECT', '/var/spool/asterisk/monitor/direct');

/** Allowed roots for play/download (realpath prefix check) */
define('RECORDING_ALLOWED_DIRS', [
    RECORDING_MP3,
    RECORDING_DONE,
    RECORDING_ORIG,
    RECORDING_DIRECT,
]);

/** SIP trunk / Vicidial carrier_id used for Dial(SIP/number@CARRIER) */
define('OUTBOUND_CARRIER', 'lizaaz');

/** Asterisk context for softphone outbound (phones.phone_context / ext_context) */
define('PHONE_CONTEXT', 'direct-dial-portal');

/** Softphone agent extensions covered by this portal */
define('AGENT_EXTENSIONS', ['8001','8002','8003','8004','8005','8006','8007','8008','8009','8010']);

date_default_timezone_set('Asia/Karachi');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
