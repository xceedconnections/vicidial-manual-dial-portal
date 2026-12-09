# Vicidial Manual Dial Portal

Separate **softphone (Eyebeam/X-Lite) CDR + recording portal** for Vicidial/Vicibox.

- Softphones dial out without AGC login  
- Portal stores CDRs in JSON (not Vicidial call tables)  
- Recordings land in `monitorDONE/MP3` (Vicidial cleanup cron compatible)  
- Recording starts **only when the call is connected**  
- **Vicidial campaign dialplan stays default** (portal context is separate)  
- IP validation uses the same Vicidial phone user/pass flow as `/access.php`

## Demo layout (example)

| Item | Value |
|------|--------|
| Portal URL | `http://server:81/lizaaz/` |
| Phones | 8001–8010 |
| Phone / Exten context | `direct-dial-portal` (or `lizaaz-direct` via installer) |
| Outbound SIP carrier | `lizaaz` |
| Admin | portal `admin` user (not Vicidial) |

## Install

Full steps: **[INSTALL.md](INSTALL.md)**

```bash
git clone https://github.com/xceedconnections/vicidial-manual-dial-portal.git
cd vicidial-manual-dial-portal
chmod +x install/install.sh
sudo bash install/install.sh
```

The installer asks for:

1. **Portal name** (folder under dynportal, e.g. `lizaaz`)  
2. **Carrier name** (create or reuse Vicidial SIP carrier)  
3. **Phone range** (e.g. `8001` to `8010`)  
4. **Phone context** (written to `phones.phone_context` **and** `phones.ext_context`)

## Features

- Dashboard + CDR log + reports  
- Play / download recordings (browser-friendly MP3)  
- Marks **Recording deleted** when Vicidial cron removes files  
- Admin delete: selected / filtered / all  
- CDR pagination  
- **Validate IP** — one-click button (Vicidial user `access` / `access`, same as `/access.php`)

## Architecture (keep Vicidial safe)

```
phones 8001-8010  →  Asterisk context (e.g. lizaaz-direct)  →  Dial(SIP/num@carrier)
 Vicidial agents  →  default / trunkinbound / call_log       →  unchanged
```

Portal dialplan lives in `extensions-custom.conf` only.  
Carrier `dialplan_entry` is left empty so Vicidial rebuilds stay clean.

## License

Proprietary — Xceed Connections. Internal / customer use as licensed.
