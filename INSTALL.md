# Installation Guide

Interactive installer for **Vicidial Manual Dial Portal** — a separate softphone CDR/recording portal that does **not** break default Vicidial campaign dialing.

## Requirements

- Vicibox / Asterisk with Vicidial MySQL (`asterisk` database)
- PHP (CLI + Apache/httpd) with session support
- Root SSH on the dialer
- Web vhost already serving `/srv/www/vhosts/dynportal` on port **81** (or adjust paths)
- Tools: `bash`, `mysql`, `rsync`, `python3`, `php`, `asterisk`

## Quick install

```bash
cd /usr/src
git clone https://github.com/xceedconnections/vicidial-manual-dial-portal.git
cd vicidial-manual-dial-portal
chmod +x install/install.sh
sudo bash install/install.sh
```

The script asks for:

| Prompt | Example | Purpose |
|--------|---------|---------|
| Portal folder name | `lizaaz` | Creates `/srv/www/vhosts/dynportal/lizaaz/` |
| Portal title | `Direct Dial CDR Portal` | UI title |
| Carrier id | `lizaaz` | Vicidial SIP trunk used as `Dial(SIP/number@lizaaz)` |
| Phone context | `lizaaz-direct` | Asterisk context + DB `phone_context` / `ext_context` |
| Phone FROM / TO | `8001` / `8010` | Softphone range to update |
| Admin user/pass | `admin` / `…` | Portal login |
| Create carrier? | Y/N | If carrier missing, create SIP peer (host/user/secret) |

## What it configures

1. **Portal files** under `/srv/www/vhosts/dynportal/<portal>/`
2. **AGI** `/var/lib/asterisk/agi-bin/direct_cdr_logger.agi`
3. **Dialplan** in `/etc/asterisk/extensions-custom.conf`  
   - Contexts: `<phone-context>` + `<phone-context>-rec`  
   - Recording starts **only after answer** (`U(…-rec)`)
4. **Vicidial DB**
   - Carrier `dialplan_entry` left **empty** (keeps Vicidial default)
   - Phones in range: `phone_context` + `ext_context` = your phone context
5. **SIP peers** context patched in `sip-vicidial.conf` + reload
6. CDR JSON: `/var/spool/asterisk/monitor/direct/cdrs.json`  
   MP3: `/var/spool/asterisk/monitorDONE/MP3/` (Vicidial cleanup cron compatible)

## After install

```text
http://YOUR-SERVER:81/<portal>/login.php          Admin CDR portal
http://YOUR-SERVER:81/<portal>/validate_ip.php    One-click IP validate (Vicidial user access/access)
```

Re-register Eyebeam/X-Lite phones so they pick up the new SIP context.

### Verify

```bash
asterisk -rx "dialplan show lizaaz-direct"
mysql asterisk -e "SELECT extension,phone_context,ext_context FROM phones WHERE extension BETWEEN '8001' AND '8010';"
mysql asterisk -e "SELECT carrier_id,LENGTH(dialplan_entry) FROM vicidial_server_carriers WHERE carrier_id='lizaaz';"
```

## Important: keep Vicidial default

- Do **not** put portal MixMonitor/AGI lines into `vicidial_server_carriers.dialplan_entry`.
- Portal outbound lives only in `extensions-custom.conf`.
- Vicidial agents on other phones should stay on `default` / `trunkinbound`.

## Manual / re-install notes

- Re-running `install.sh` with the same portal name updates files and rewrites that portal’s dialplan block (markers `BEGIN/END direct-dial-portal:<slug>`).
- Answers are saved to `install/last-install.env` (no admin password stored).
- Change admin password after first login (edit `data/users.json` hash or re-run install).

## Uninstall (manual)

1. Remove portal dir: `rm -rf /srv/www/vhosts/dynportal/<portal>`
2. Remove dialplan block from `extensions-custom.conf` (between BEGIN/END markers)
3. Reset phones:  
   `UPDATE phones SET phone_context='default', ext_context='default' WHERE …`
4. `asterisk -rx "dialplan reload"` and `sip reload`
