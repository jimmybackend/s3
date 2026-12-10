#!/usr/bin/env python3
"""Offline fresh reception installation plan. Never install or modify anything."""
import json
import sys
from pathlib import Path

PROTECTED = (
    "/var/vmail", "/etc/postfix", "/etc/dovecot",
    "/etc/fail2ban/jail.d/esforzados-mail.local",
    "/etc/letsencrypt/live/mail.mailit.click",
)

def build_plan(root):
    existing = [p for p in PROTECTED if (root / p.lstrip("/")).exists() or (root / p.lstrip("/")).is_symlink()]
    return {
        "mode": "fresh-reception-plan",
        "apply_supported": False,
        "existing_paths": existing,
        "disposition": "review-existing-or-adopt" if existing else "candidate-for-disposable-host-testing",
        "candidate_packages": ["postfix", "dovecot", "fail2ban"],
        "required_checks": [
            "Verify Amazon Linux 2023 package availability and versions",
            "Verify domain DNS and certificate issuance",
            "Validate explicit virtual recipient mapping and relay denial",
            "Validate private LMTP socket and Maildir ownership",
            "Validate loopback-only IMAPS with TLS hostname verification",
            "Validate nftables and Fail2ban without enabling firewalld",
            "Test delivery, rejection, service persistence and rollback on disposable host",
        ],
        "changes_performed": [],
    }

def main():
    if sys.argv[1:]:
        return 2
    print(json.dumps(build_plan(Path("/")), indent=2))
    return 0

if __name__ == "__main__":
    sys.exit(main())
