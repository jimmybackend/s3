#!/usr/bin/env python3
"""Read-only inventory for an explicitly selected institutional mailbox."""
import argparse
import json
import os
import re
import subprocess

MAILBOX_MAP = "hash:/etc/postfix/esforzados-mailboxes"
LABEL = r"[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?"
ADDRESS = re.compile(rf"[A-Za-z0-9][A-Za-z0-9._+-]{{0,63}}@{LABEL}(?:\.{LABEL})+\Z")
STORAGE = re.compile(r"^\s*.+?\s+STORAGE\s+(\d+)\s+(\d+|-)\s+(?:\d+|-|\d+%)\s*$")


def probe(*arguments):
    try:
        result = subprocess.run(arguments, capture_output=True, text=True, timeout=8, check=False,
                                env={"PATH": "/usr/sbin:/usr/bin:/sbin:/bin", "LC_ALL": "C"})
        return result.returncode, result.stdout.strip()
    except (OSError, subprocess.SubprocessError, UnicodeError):
        return None, ""


def storage_rows(output):
    rows = []
    for line in output.splitlines():
        match = STORAGE.fullmatch(line)
        if match:
            value, limit = match.groups()
            rows.append({"used_kib": int(value), "limit_kib": None if limit in {"0", "-"} else int(limit)})
    return rows


def report(address, run=probe):
    domain = address.rsplit("@", 1)[1]
    map_status, maps = run("postconf", "-h", "virtual_mailbox_maps")
    domain_status, domains = run("postconf", "-h", "virtual_mailbox_domains")
    ready_map = map_status == 0 and MAILBOX_MAP in re.split(r"[,\s]+", maps)
    if domain_status != 0:
        domain_state = "unavailable"
    else:
        entries = re.split(r"[,\s]+", domains.lower())
        domain_state = "configured" if domain in entries else (
            "indirect" if any(":" in value or value.startswith("$") for value in entries) else "not_listed"
        )

    registration = "unverified"
    if ready_map:
        code, target = run("postmap", "-q", address, MAILBOX_MAP)
        if code == 0 and target:
            registration = "registered"
        elif code == 1:
            # Postmap also uses nonzero status for lookup failures. Inspect locally to distinguish.
            registration = "no_result"

    user_code, home = run("doveadm", "user", "-f", "home", address)
    found = user_code == 0 and home.startswith("/")
    quota = {"state": "unavailable", "storage": []}
    if found:
        code, values = run("doveadm", "-f", "table", "quota", "get", "-u", address)
        if code == 0:
            rows = storage_rows(values)
            quota = {"state": "available" if rows else "not_reported", "storage": rows}

    return {"postfix_domain": domain_state, "postfix_recipient": registration,
            "dovecot_user": "recognized" if found else "unverified", "quota": quota}


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--mailbox", required=True)
    args = parser.parse_args()
    if os.geteuid() != 0:
        parser.error("Ejecuta este inventario como administrador del nodo.")
    if len(args.mailbox) > 254 or not ADDRESS.fullmatch(args.mailbox):
        parser.error("Dirección institucional inválida.")
    local, domain = args.mailbox.rsplit("@", 1)
    print(json.dumps(report(local + "@" + domain.lower())))


if __name__ == "__main__":
    main()
