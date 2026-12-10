#!/usr/bin/env python3
"""Integration against isolated lab Postfix, Dovecot and synthetic account."""
from pathlib import Path
from types import SimpleNamespace
import os
import secrets
import smtplib
import sys

if not Path("/.dockerenv").is_file() or os.environ.get("MAIL_CLOUD_CI_LAB") != "YES":
    raise SystemExit("Disposable CI container required")

sys.path.insert(0, str(Path(__file__).resolve().parents[1] / "bin"))
from mail_cloud_institutional_admin import add_domain, apply_mailbox, command, dovecot_profile, postfix_profile
from mail_cloud_institutional_inventory import MAILBOX_MAP, storage_rows

conf = sys.argv[1]
mailbox = "nuevo@escuela.example"
domain = "escuela.example"
password = secrets.token_hex(24)
args = SimpleNamespace(operation="add", quota_mib=350, apply=True, dovecot_config=conf)
dovecot_profile(command, conf)
domains = postfix_profile(command)
assert add_domain(domain, domains, command, False) == "preview"
assert domain not in postfix_profile(command)
assert add_domain(domain, domains, command, True) == "applied"
assert domain in postfix_profile(command)
assert apply_mailbox(args, mailbox, command, (lambda _: password, lambda _: password)) == "applied"
assert command("postmap", "-q", mailbox, MAILBOX_MAP) == "OK"
with smtplib.SMTP("127.0.0.1", 25, timeout=10) as smtp:
    refused = smtp.sendmail("fixture@example.org", [mailbox],
                            "From: fixture@example.org\r\nTo: " + mailbox + "\r\nSubject: synthetic test\r\n\r\nProvisioned mailbox.\r\n")
    assert refused == {}
args.operation = "quota"
args.quota_mib = 257
assert apply_mailbox(args, mailbox, command) == "applied"
quota = storage_rows(command("doveadm", "-c", conf, "-f", "table", "quota", "get", "-u", mailbox))
assert any(row["limit_kib"] == 257 * 1024 for row in quota), quota
print("Institutional administration lab: domain, mailbox, SMTP acceptance and per-user quota passed")
