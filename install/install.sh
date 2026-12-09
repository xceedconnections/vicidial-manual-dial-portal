#!/bin/bash
# =============================================================================
# Vicidial Manual Dial Portal — interactive installer
# Run on the Vicibox / Asterisk server as root.
# Keeps Vicidial default dialplan intact (portal context is separate).
# =============================================================================
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
REPO_ROOT="$(cd "${SCRIPT_DIR}/.." && pwd)"
ENV_OUT="${SCRIPT_DIR}/last-install.env"

RED='\033[0;31m'; GREEN='\033[0;32m'; YEL='\033[1;33m'; NC='\033[0m'
ok()   { echo -e "${GREEN}[OK]${NC} $*"; }
warn() { echo -e "${YEL}[!]${NC} $*"; }
die()  { echo -e "${RED}[ERR]${NC} $*"; exit 1; }

need_root() {
  [[ $(id -u) -eq 0 ]] || die "Run as root on the Vicibox server."
}

prompt() {
  # prompt "Label" VAR default
  local label="$1" var="$2" def="${3:-}"
  local val=""
  if [[ -n "$def" ]]; then
    read -r -p "$label [$def]: " val || true
    val="${val:-$def}"
  else
    read -r -p "$label: " val || true
  fi
  printf -v "$var" '%s' "$val"
}

prompt_secret() {
  local label="$1" var="$2" def="${3:-}"
  local val=""
  if [[ -n "$def" ]]; then
    read -r -s -p "$label [$def]: " val || true
    echo
    val="${val:-$def}"
  else
    read -r -s -p "$label: " val || true
    echo
  fi
  printf -v "$var" '%s' "$val"
}

mysql_q() {
  mysql -N asterisk -e "$1"
}

mysql_e() {
  mysql asterisk -e "$1"
}

sanitize_id() {
  # alphanumeric underscore hyphen only
  echo "$1" | tr '[:upper:]' '[:lower:]' | sed -E 's/[^a-z0-9_-]+//g'
}

need_root

echo "============================================================"
echo " Vicidial Manual Dial Portal — Installer"
echo "============================================================"
echo "This installs a SEPARATE softphone CDR portal."
echo "Vicidial campaign dialplan stays default (carrier dialplan_entry empty)."
echo

# ---------- prompts ----------
prompt "Portal folder name under dynportal (e.g. lizaaz)" PORTAL_SLUG "lizaaz"
PORTAL_SLUG="$(sanitize_id "$PORTAL_SLUG")"
[[ -n "$PORTAL_SLUG" ]] || die "Portal name required"

prompt "Portal display title" PORTAL_TITLE "Direct Dial CDR Portal"
prompt "Web root (dynportal)" WEB_ROOT "/srv/www/vhosts/dynportal"
PORTAL_DIR="${WEB_ROOT}/${PORTAL_SLUG}"

prompt "Outbound carrier_id (Vicidial SIP trunk name)" CARRIER_ID "$PORTAL_SLUG"
CARRIER_ID="$(sanitize_id "$CARRIER_ID")"
[[ -n "$CARRIER_ID" ]] || die "Carrier id required"

prompt "Asterisk phone context (phones.phone_context + ext_context)" PHONE_CONTEXT "${PORTAL_SLUG}-direct"
PHONE_CONTEXT="$(sanitize_id "$PHONE_CONTEXT")"
REC_CONTEXT="${PHONE_CONTEXT}-rec"

prompt "Phone extension FROM" PHONE_FROM "8001"
prompt "Phone extension TO" PHONE_TO "8010"
[[ "$PHONE_FROM" =~ ^[0-9]+$ && "$PHONE_TO" =~ ^[0-9]+$ ]] || die "Phone range must be numeric"
(( PHONE_TO >= PHONE_FROM )) || die "TO must be >= FROM"

prompt "Timezone (PHP)" TIMEZONE "Asia/Karachi"
prompt "Admin portal username" ADMIN_USER "admin"
prompt_secret "Admin portal password" ADMIN_PASS "admin123"

SERVER_IP="$(mysql_q "SELECT server_ip FROM servers WHERE active='Y' ORDER BY server_id LIMIT 1;" | head -1)"
prompt "Vicidial server_ip" SERVER_IP "${SERVER_IP}"

EXISTING_CARRIER="$(mysql_q "SELECT carrier_id FROM vicidial_server_carriers WHERE carrier_id='${CARRIER_ID}' LIMIT 1;" || true)"
CREATE_CARRIER="N"
if [[ -z "$EXISTING_CARRIER" ]]; then
  echo
  warn "Carrier '${CARRIER_ID}' not found — will create a SIP carrier entry."
  prompt "Create carrier now? (Y/N)" CREATE_CARRIER "Y"
  CREATE_CARRIER="$(echo "$CREATE_CARRIER" | tr '[:lower:]' '[:upper:]')"
  if [[ "$CREATE_CARRIER" == "Y" ]]; then
    prompt "SIP host / IP for carrier" SIP_HOST
    prompt "SIP username (can be blank)" SIP_USER ""
    prompt_secret "SIP secret (can be blank)" SIP_SECRET ""
    prompt "SIP fromuser (optional)" SIP_FROMUSER "${SIP_USER}"
    prompt "Carrier display name" CARRIER_NAME "$CARRIER_ID"
  fi
else
  ok "Carrier '${CARRIER_ID}' already exists — will reuse it (dialplan_entry kept empty of portal hooks)."
fi

prompt "HTTP web user (chown)" WWW_USER "wwwrun"
prompt "HTTP web group (chown)" WWW_GROUP "www"

echo
echo "-------------------- Summary --------------------"
echo " Portal URL path : /${PORTAL_SLUG}/"
echo " Install path    : ${PORTAL_DIR}"
echo " Carrier         : ${CARRIER_ID}"
echo " Phone context   : ${PHONE_CONTEXT}"
echo " Rec context     : ${REC_CONTEXT}"
echo " Phones          : ${PHONE_FROM} .. ${PHONE_TO}"
echo " Server IP       : ${SERVER_IP}"
echo "------------------------------------------------"
prompt "Proceed with install? (Y/N)" GO "Y"
GO="$(echo "$GO" | tr '[:lower:]' '[:upper:]')"
[[ "$GO" == "Y" ]] || die "Aborted"

# ---------- build extension list ----------
# ---------- dirs ----------
mkdir -p "${PORTAL_DIR}"
mkdir -p /var/spool/asterisk/monitor/direct
mkdir -p /var/spool/asterisk/monitorDONE/MP3
mkdir -p /var/spool/asterisk/monitorDONE/ORIG
chmod 777 /var/spool/asterisk/monitor/direct /var/spool/asterisk/monitorDONE/MP3 /var/spool/asterisk/monitorDONE/ORIG || true

# ---------- copy portal files ----------
ok "Copying portal files → ${PORTAL_DIR}"
rsync -a --delete \
  --exclude '.git' \
  --exclude 'install/last-install.env' \
  --exclude 'data/users.json' \
  --exclude 'data/cdrs.json' \
  "${REPO_ROOT}/" "${PORTAL_DIR}/"

# ---------- write config.php ----------
python3 - <<PY
from pathlib import Path
exts = list(range(${PHONE_FROM}, ${PHONE_TO}+1))
ext_php = "[" + ",".join("'"+str(e)+"'" for e in exts) + "]"
def php_str(s):
    return "'" + s.replace("\\\\","\\\\\\\\").replace("'","\\\\'") + "'"
cfg = f"""<?php
/**
 * Generated by install/install.sh
 */
define('PORTAL_NAME', {php_str(${PORTAL_TITLE@Q})});
define('PORTAL_SLUG', {php_str(${PORTAL_SLUG@Q})});
define('PORTAL_ROOT', dirname(__DIR__));

define('DATA_DIR', getenv('DIRECT_DIAL_DATA_DIR') ?: (PORTAL_ROOT . '/data'));
define('CDR_FILE', getenv('DIRECT_DIAL_CDR_FILE') ?: '/var/spool/asterisk/monitor/direct/cdrs.json');
define('USERS_FILE', DATA_DIR . '/users.json');
define('SETTINGS_FILE', DATA_DIR . '/settings.json');

define('RECORDING_DONE', '/var/spool/asterisk/monitorDONE');
define('RECORDING_MP3', '/var/spool/asterisk/monitorDONE/MP3');
define('RECORDING_ORIG', '/var/spool/asterisk/monitorDONE/ORIG');
define('RECORDING_DIRECT', '/var/spool/asterisk/monitor/direct');

define('RECORDING_ALLOWED_DIRS', [
    RECORDING_MP3,
    RECORDING_DONE,
    RECORDING_ORIG,
    RECORDING_DIRECT,
]);

define('OUTBOUND_CARRIER', {php_str(${CARRIER_ID@Q})});
define('PHONE_CONTEXT', {php_str(${PHONE_CONTEXT@Q})});
define('AGENT_EXTENSIONS', {ext_php});

date_default_timezone_set({php_str(${TIMEZONE@Q})});

if (session_status() === PHP_SESSION_NONE) {{
    session_start();
}}
"""
Path("${PORTAL_DIR}/includes/config.php").write_text(cfg)
print("config.php written")
PY

# ---------- admin user ----------
mkdir -p "${PORTAL_DIR}/data"
if [[ ! -f /var/spool/asterisk/monitor/direct/cdrs.json ]]; then
  echo '[]' > /var/spool/asterisk/monitor/direct/cdrs.json
  chmod 666 /var/spool/asterisk/monitor/direct/cdrs.json
fi

python3 - <<PY
import json, subprocess, os
admin_user = ${ADMIN_USER@Q}
admin_pass = ${ADMIN_PASS@Q}
path = "${PORTAL_DIR}/data/users.json"
h = subprocess.check_output(["php","-r","echo password_hash(getenv('P'), PASSWORD_DEFAULT);"], env={**os.environ, "P": admin_pass}).decode()
u=[{"username": admin_user, "password": h, "name": "Administrator", "role": "admin"}]
open(path,"w").write(json.dumps(u, indent=2)+"\n")
print("admin user written")
PY
python3 - <<PY
import json
open("${PORTAL_DIR}/data/settings.json","w").write(json.dumps({
  "portal_title": ${PORTAL_TITLE@Q},
  "timezone": ${TIMEZONE@Q},
}, indent=2)+"\n")
PY

# ---------- AGI ----------
ok "Installing AGI direct_cdr_logger.agi"
install -m 755 -o asterisk -g asterisk \
  "${REPO_ROOT}/agi/direct_cdr_logger.agi" \
  /var/lib/asterisk/agi-bin/direct_cdr_logger.agi
# ensure unix LF
sed -i 's/\r$//' /var/lib/asterisk/agi-bin/direct_cdr_logger.agi || true

# ---------- dialplan in extensions-custom.conf ----------
ok "Writing portal dialplan into extensions-custom.conf (context=${PHONE_CONTEXT})"
CUSTOM="/etc/asterisk/extensions-custom.conf"
[[ -f "$CUSTOM" ]] || echo "; custom dialplan" > "$CUSTOM"
MARKER_BEGIN="; BEGIN direct-dial-portal:${PORTAL_SLUG}"
MARKER_END="; END direct-dial-portal:${PORTAL_SLUG}"

# strip previous block for this portal
python3 - <<PY
from pathlib import Path
p=Path("${CUSTOM}")
t=p.read_text()
begin="${MARKER_BEGIN}"
end="${MARKER_END}"
while begin in t and end in t:
    a=t.index(begin)
    b=t.index(end, a)+len(end)
    # also eat trailing newlines
    while b < len(t) and t[b] in "\r\n":
        b+=1
    t=t[:a]+t[b:]
tpl=Path("${REPO_ROOT}/dialplan/portal-context.conf.template").read_text()
repl={
  "__PORTAL_SLUG__": "${PORTAL_SLUG}",
  "__PHONE_CONTEXT__": "${PHONE_CONTEXT}",
  "__REC_CONTEXT__": "${REC_CONTEXT}",
  "__OUTBOUND_CARRIER__": "${CARRIER_ID}",
  "__PHONE_FROM__": "${PHONE_FROM}",
  "__PHONE_TO__": "${PHONE_TO}",
}
for k,v in repl.items():
    tpl=tpl.replace(k,v)
block=f"{begin}\n{tpl.rstrip()}\n{end}\n"
p.write_text(t.rstrip()+"\n\n"+block)
print("custom dialplan updated")
PY

# ensure extensions.conf includes custom
if ! grep -q 'extensions-custom.conf' /etc/asterisk/extensions.conf; then
  echo '#include extensions-custom.conf' >> /etc/asterisk/extensions.conf
  ok "Added #include extensions-custom.conf"
fi

# ---------- carrier DB ----------
if [[ "$CREATE_CARRIER" == "Y" ]]; then
  ok "Creating Vicidial carrier ${CARRIER_ID}"
  # Minimal SIP account_entry; dialplan_entry EMPTY so Vicidial rebuild stays clean
  ACCOUNT_ENTRY=$(cat <<AE
[${CARRIER_ID}]
disallow=all
allow=ulaw
allow=alaw
type=friend
host=${SIP_HOST}
AE
)
  if [[ -n "$SIP_USER" ]]; then
    ACCOUNT_ENTRY+=$'\n'"username=${SIP_USER}"
    ACCOUNT_ENTRY+=$'\n'"fromuser=${SIP_FROMUSER}"
  fi
  if [[ -n "$SIP_SECRET" ]]; then
    ACCOUNT_ENTRY+=$'\n'"secret=${SIP_SECRET}"
  fi
  ACCOUNT_ENTRY+=$'\ninsecure=port,invite'
  ACCOUNT_ENTRY+=$'\ncontext=trunkinbound'

  ESC_ACC="$(printf '%s' "$ACCOUNT_ENTRY" | python3 -c 'import sys,json; print(json.dumps(sys.stdin.read()))')"
  mysql_e "INSERT INTO vicidial_server_carriers
    (carrier_id,carrier_name,registration_string,template_id,account_entry,protocol,globals_string,dialplan_entry,server_ip,active,carrier_description,user_group)
    VALUES
    ('${CARRIER_ID}','${CARRIER_NAME}','','--NONE--',${ESC_ACC},'SIP','','','${SERVER_IP}','Y','Manual dial portal trunk','---ALL---');"
else
  # ensure dialplan_entry does not contain portal MixMonitor hooks
  ok "Clearing portal hooks from carrier dialplan_entry (keep Vicidial default)"
  mysql_e "UPDATE vicidial_server_carriers SET dialplan_entry='' WHERE carrier_id='${CARRIER_ID}';"
fi

# ---------- phones DB: Phone Context + Exten Context ----------
ok "Updating phones ${PHONE_FROM}-${PHONE_TO}: phone_context + ext_context = ${PHONE_CONTEXT}"
mysql_e "UPDATE phones
  SET phone_context='${PHONE_CONTEXT}',
      ext_context='${PHONE_CONTEXT}'
  WHERE extension REGEXP '^[0-9]+\$'
    AND CAST(extension AS UNSIGNED) BETWEEN ${PHONE_FROM} AND ${PHONE_TO};"

UPDATED="$(mysql_q "SELECT COUNT(*) FROM phones WHERE CAST(extension AS UNSIGNED) BETWEEN ${PHONE_FROM} AND ${PHONE_TO} AND phone_context='${PHONE_CONTEXT}';")"
ok "Phones updated with context: ${UPDATED}"

# ---------- patch sip-vicidial.conf contexts immediately ----------
if [[ -f /etc/asterisk/sip-vicidial.conf ]]; then
  python3 - <<PY
import re
from pathlib import Path
p=Path('/etc/asterisk/sip-vicidial.conf')
t=p.read_text()
for ext in range(${PHONE_FROM}, ${PHONE_TO}+1):
    pat=rf'(\[{ext}\][^\[]*?\ncontext\s*=\s*)[^\n]+'
    t,n=re.subn(pat, r'\1${PHONE_CONTEXT}', t, count=1, flags=re.S)
    if n: print('sip context', ext)
p.write_text(t)
PY
fi

# ---------- permissions ----------
chown -R "${WWW_USER}:${WWW_GROUP}" "${PORTAL_DIR}" || warn "chown ${WWW_USER}:${WWW_GROUP} failed — adjust manually"
chmod 755 /var/lib/asterisk/agi-bin/direct_cdr_logger.agi

# ---------- rebuild / reload ----------
ok "Triggering Vicidial conf rebuild + dialplan/sip reload"
mysql_e "UPDATE servers SET rebuild_conf_files='Y' WHERE server_ip='${SERVER_IP}';"
if [[ -x /usr/share/astguiclient/ADMIN_keepalive_ALL.pl ]]; then
  timeout 60 /usr/share/astguiclient/ADMIN_keepalive_ALL.pl --quiet || warn "keepalive timed out / failed (non-fatal)"
fi
asterisk -rx "dialplan reload" || true
asterisk -rx "sip reload" || true

# re-assert sip contexts after rebuild (keepalive may regenerate)
if [[ -f /etc/asterisk/sip-vicidial.conf ]]; then
  python3 - <<PY
import re
from pathlib import Path
p=Path('/etc/asterisk/sip-vicidial.conf')
t=p.read_text()
for ext in range(${PHONE_FROM}, ${PHONE_TO}+1):
    pat=rf'(\[{ext}\][^\[]*?\ncontext\s*=\s*)[^\n]+'
    t,_=re.subn(pat, r'\1${PHONE_CONTEXT}', t, count=1, flags=re.S)
p.write_text(t)
PY
  asterisk -rx "sip reload" || true
fi

# ---------- save env ----------
cat > "${ENV_OUT}" <<EOF
PORTAL_SLUG=${PORTAL_SLUG}
PORTAL_DIR=${PORTAL_DIR}
PORTAL_TITLE=${PORTAL_TITLE}
CARRIER_ID=${CARRIER_ID}
PHONE_CONTEXT=${PHONE_CONTEXT}
REC_CONTEXT=${REC_CONTEXT}
PHONE_FROM=${PHONE_FROM}
PHONE_TO=${PHONE_TO}
SERVER_IP=${SERVER_IP}
INSTALLED_AT=$(date -u +%Y-%m-%dT%H:%M:%SZ)
EOF

echo
ok "Install complete"
echo
echo " Portal files : ${PORTAL_DIR}"
echo " Open URL     : http://YOUR-SERVER:81/${PORTAL_SLUG}/"
echo " Admin login  : ${ADMIN_USER} / (password you set)"
echo " Validate IP  : http://YOUR-SERVER:81/${PORTAL_SLUG}/validate_ip.php"
echo " Phone ctx    : ${PHONE_CONTEXT}  (ext_context + phone_context)"
echo " Carrier      : ${CARRIER_ID}  (Dial SIP/number@${CARRIER_ID})"
echo
echo "Verify:"
echo "  asterisk -rx 'dialplan show ${PHONE_CONTEXT}'"
echo "  mysql asterisk -e \"SELECT extension,phone_context,ext_context FROM phones WHERE CAST(extension AS UNSIGNED) BETWEEN ${PHONE_FROM} AND ${PHONE_TO};\""
echo
warn "Re-register softphones after context change."
warn "Do NOT put portal dialplan into vicidial_server_carriers.dialplan_entry — it breaks Vicidial defaults."
