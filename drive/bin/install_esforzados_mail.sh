#!/usr/bin/env bash
# Optional Mail Cloud preflight. Never installs or changes services.
set -euo pipefail
export LC_ALL=C
case "${1:---check}" in
  --help) printf '%s\n' 'Usage: bash install_esforzados_mail.sh --check' 'Read-only inventory; no activation or package changes.'; exit 0 ;;
  --check) ;;
  *) printf '%s\n' 'Unsupported operation; only --check is implemented.' >&2; exit 2 ;;
esac
[[ $# -le 1 ]] || exit 2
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
printf '%s\n' 'Mail Cloud activation: not performed' 'SMTP delivery: not tested' 'TLS/IMAP authentication: not tested'
exit "$missing"
