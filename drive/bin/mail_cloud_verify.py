#!/usr/bin/env python3
"""Read-only institutional IMAPS and private path checks."""
import os
import pwd
import grp
import socket
import ssl
import stat
import sys
from pathlib import Path

def private_path(path, uid, gid, mode, kind):
    info = path.lstat()
    return (kind(info.st_mode) and info.st_uid == uid and
            info.st_gid == gid and stat.S_IMODE(info.st_mode) == mode)

def tls_context():
    context = ssl.create_default_context()
    context.minimum_version = ssl.TLSVersion.TLSv1_2
    return context

def probe_imap():
    with socket.create_connection(("127.0.0.1", 993), timeout=5) as raw:
        with tls_context().wrap_socket(raw, server_hostname="mail.mailit.click") as conn:
            with conn.makefile("rb") as stream:
                return stream.readline(4096).startswith(b"* OK ")

def main():
    if sys.argv[1:] or os.geteuid() != 0:
        print("Root required; no arguments accepted")
        return 2
    try:
        vmail = pwd.getpwnam("vmail")
        dovecot = grp.getgrnam("dovecot")
        checks = {
            "authentication file permissions": private_path(Path("/etc/dovecot/esforzados-users"), 0, dovecot.gr_gid, 0o640, stat.S_ISREG),
            "mail root permissions": private_path(Path("/var/vmail"), vmail.pw_uid, vmail.pw_gid, 0o700, stat.S_ISDIR),
            "LMTP socket type": stat.S_ISSOCK(Path("/var/spool/postfix/private/dovecot-lmtp").lstat().st_mode),
            "IMAPS TLS and greeting": probe_imap(),
        }
    except (OSError, KeyError, ValueError):
        print("Institutional verification failed; inspect local configuration")
        return 1
    for name, passed in checks.items():
        print(f"{name}: {'OK' if passed else 'FAIL'}")
    print("Mailbox login and SMTP delivery not tested")
    return 0 if all(checks.values()) else 1

if __name__ == "__main__":
    sys.exit(main())
