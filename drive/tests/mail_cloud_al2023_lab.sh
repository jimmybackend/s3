#!/usr/bin/env bash
# Run ONLY inside the disposable AL2023 CI container.
set -euo pipefail
[[ -f /.dockerenv && "${MAIL_CLOUD_CI_LAB:-}" == "YES" ]] || { echo "Disposable CI container required" >&2; exit 2; }
cd /repo
rpm -q postfix dovecot
dovecot --version
postconf mail_version
tmp="$(mktemp -d)"
trap 'rm -rf -- "$tmp"' EXIT
python3 drive/bin/mail_cloud_fresh_candidate.py --hostname mail.example.com --domain example.org > "$tmp/candidate.json"
mkdir -p "$tmp/postfix" /etc/letsencrypt/live/mail.example.com
openssl req -x509 -newkey rsa:2048 -nodes -days 1 -subj /CN=mail.example.com -addext subjectAltName=DNS:mail.example.com -keyout /etc/letsencrypt/live/mail.example.com/privkey.pem -out /etc/letsencrypt/live/mail.example.com/fullchain.pem >/dev/null 2>&1
chmod 600 /etc/letsencrypt/live/mail.example.com/privkey.pem
python3 - "$tmp" <<'PY'
import json, pathlib, sys
p = pathlib.Path(sys.argv[1])
c = json.loads((p / "candidate.json").read_text())
(p / "postfix/main.cf").write_text("".join(f"{k} = {v}\n" for k,v in c["postfix_main_cf_settings"].items()))
(p / "dovecot.conf").write_text(c["dovecot_2_3_standalone_candidate"])
PY
cp /etc/postfix/master.cf "$tmp/postfix/master.cf"
postconf -c "$tmp/postfix" -n
test "$(postconf -c "$tmp/postfix" -h smtpd_relay_restrictions)" = reject_unauth_destination
test "$(postconf -c "$tmp/postfix" -h smtpd_reject_unlisted_recipient)" = yes
postconf -m | grep -x hash
doveconf -c "$tmp/dovecot.conf" -n
echo "Candidate configuration parsing completed"
bash /repo/drive/tests/mail_cloud_al2023_delivery.sh "$tmp"
