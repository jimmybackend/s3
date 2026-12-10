#!/usr/bin/env bash
# Synthetic accounts only; run in the network-isolated disposable CI container.
set -euo pipefail
[[ -f /.dockerenv && "${MAIL_CLOUD_CI_LAB:-}" == YES ]] || exit 2
[[ $# -eq 1 && -f "$1/dovecot.conf" && -f "$1/postfix/main.cf" ]] || exit 2
tmp="$1"
getent group vmail >/dev/null || groupadd -r vmail
id vmail >/dev/null 2>&1 || useradd -r -g vmail -d /var/vmail -s /sbin/nologin vmail
uid="$(id -u vmail)"
gid="$(id -g vmail)"
install -d -m 0700 -o vmail -g vmail /var/vmail /var/vmail/example.org /var/vmail/example.org/ci /var/vmail/example.org/ci/Maildir
# Random disposable password, not printed or stored in Git.
export LAB_PASSWORD="$(openssl rand -hex 24)"
hash="$(doveadm pw -s BLF-CRYPT -p "$LAB_PASSWORD")"
umask 077
printf 'ci@example.org:%s:%s:%s::/var/vmail/example.org/ci::\n' "$hash" "$uid" "$gid" > /etc/dovecot/esforzados-users
chown root:dovecot /etc/dovecot/esforzados-users
chmod 640 /etc/dovecot/esforzados-users
printf 'ci@example.org OK\n' > /etc/postfix/esforzados-mailboxes
postmap hash:/etc/postfix/esforzados-mailboxes
cp "$tmp/postfix/main.cf" /etc/postfix/main.cf
# Lab-only listener restriction; production candidate is unchanged.
postconf -e 'inet_interfaces = loopback-only' 'smtpd_peername_lookup = no'
dovecot -c "$tmp/dovecot.conf"
postfix start
python3 /repo/drive/tests/mail_cloud_al2023_delivery.py
php -v
php /repo/drive/tests/mail_cloud_phase2_al2023.php
postfix stop
dovecot stop
dovecot -c "$tmp/dovecot.conf"
postfix start
python3 /repo/drive/tests/mail_cloud_al2023_persistence.py
postfix stop
dovecot stop
