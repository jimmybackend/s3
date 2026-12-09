#!/usr/bin/env bash
# Optional Mail Cloud inventory, verification and disabled configuration staging.
set -euo pipefail
export LC_ALL=C
[[ $# -le 1 ]] || exit 2
mode="${1:---check}"
case "$mode" in
  --help) printf '%s\n' 'Usage: bash install_esforzados_mail.sh --check|--verify|--adopt-existing|--prepare-client|--plan-fresh' 'Read-only inventory or verification; staging creates disabled configuration only.'; exit 0 ;;
  --check|--verify|--adopt-existing) ;;
  --plan-fresh) exec python3 "$(dirname -- "${BASH_SOURCE[0]}")/mail_cloud_fresh_plan.py" ;;
  --prepare-client) exec python3 "$(dirname -- "${BASH_SOURCE[0]}")/mail_cloud_stage.py" --stage-disabled ;;
  *) printf '%s\n' 'Unsupported operation; see --help.' >&2; exit 2 ;;
esac
missing=0
for command in php openssl systemctl postfix doveadm fail2ban-client; do
  if command -v "$command" >/dev/null 2>&1; then
    printf 'command %s: present\n' "$command"
  else
    printf 'command %s: missing\n' "$command"
    missing=1
  fi
done
for service in postfix dovecot fail2ban; do
  if command -v systemctl >/dev/null 2>&1 && systemctl is-active --quiet "$service" 2>/dev/null; then
    printf 'service %s: active\n' "$service"
  else
    printf 'service %s: inactive or unavailable\n' "$service"
    missing=1
  fi
done
for path in /var/vmail /etc/dovecot/esforzados-users /etc/dovecot/conf.d/99-esforzados-mail.conf /etc/postfix/esforzados-mailboxes /etc/postfix/esforzados-mailboxes.db /var/spool/postfix/private/dovecot-lmtp /etc/letsencrypt/live/mail.mailit.click/fullchain.pem; do
  if [[ -e "$path" ]]; then
    printf 'path %s: present\n' "$path"
  else
    printf 'path %s: absent or inaccessible\n' "$path"
    missing=1
  fi
done
printf '%s\n' 'Mail Cloud activation: not performed' 'SMTP delivery: not tested' 'Mailbox authentication: not tested'
if [[ "$missing" -ne 0 ]]; then exit 1; fi
if [[ "$mode" != --check ]]; then
  python3 "$(dirname -- "${BASH_SOURCE[0]}")/mail_cloud_verify.py" || exit 1
fi
if [[ "$mode" == --adopt-existing ]]; then
  exec python3 "$(dirname -- "${BASH_SOURCE[0]}")/mail_cloud_stage.py" --stage-disabled
fi
exit 0
