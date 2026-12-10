#!/usr/bin/env bash
set -euo pipefail
base="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.." && pwd)"
script="$base/bin/install_esforzados_mail.sh"
bash -n "$script"
bash "$script" --help | grep -q 'Read-only'
if bash "$script" --install >/dev/null 2>&1; then exit 1; else [[ $? -eq 2 ]]; fi
if bash "$script" --check extra >/dev/null 2>&1; then exit 1; else [[ $? -eq 2 ]]; fi
python3 - "$base/config/mail-cloud.json.example" <<'PY'
import json, sys
with open(sys.argv[1]) as f:
    c=json.load(f)
assert c["enabled"] is False
assert c["institutional"]["smtp"]["enabled"] is False
assert c["institutional"]["imap"]["tls_required"] is True
assert c["institutional"]["imap"]["tls_peer_name"] == "mail.mailit.click"
assert c["backup"]["enabled"] is False
PY
printf '%s\n' 'Mail Cloud phase 1a contract passed'
