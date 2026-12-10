#!/usr/bin/env python3
"""Report mail-related DNS records without making network or DNS changes to the domain."""
import argparse
import json
import re
import shlex
import subprocess

from mail_cloud_institutional_inventory import LABEL

NAME = re.compile(rf"{LABEL}(?:\.{LABEL})+\Z")
SELECTOR = re.compile(r"[a-z0-9_](?:[a-z0-9_-]{0,61}[a-z0-9_])?(?:\.[a-z0-9_](?:[a-z0-9_-]{0,61}[a-z0-9_])?)*\Z")


def lookup(name, kind):
    try:
        result = subprocess.run(["dig", "+nocmd", "+noall", "+comments", "+answer", "+time=3", "+tries=1",
                                 name + ".", kind], capture_output=True, text=True, timeout=8, check=False)
    except (OSError, subprocess.SubprocessError, UnicodeError):
        return None
    if result.returncode != 0 or not re.search(r"status: (?:NOERROR|NXDOMAIN),", result.stdout):
        return None

    values = []
    for line in result.stdout.splitlines():
        if line.startswith(";"):
            continue
        fields = line.split(None, 4)
        if len(fields) != 5 or fields[3] != kind:
            continue
        if kind == "TXT":
            try:
                values.append("".join(shlex.split(fields[4])))
            except ValueError:
                return None
        else:
            values.append(fields[4])
    return values


def tags(value):
    fields = {}
    for piece in value.split(";"):
        key, separator, data = piece.strip().partition("=")
        if not piece.strip():
            continue
        key = key.strip().lower()
        if not separator or not key or key in fields:
            return {}
        fields[key] = data.strip()
    return fields


def policy_records(rows, marker):
    if rows is None:
        return None
    version = re.compile(r"^\s*" + re.escape(marker) + r"(?=\s|;|$)", re.IGNORECASE)
    return [row for row in rows if version.match(row)]



def audit(domain, expected_mx=None, selectors=(), query=lookup):
    mx = query(domain, "MX")
    servers = [] if mx is None else [row.split()[-1].rstrip(".").lower() for row in mx if row.split()]
    mx_status = "unavailable" if mx is None else ("present" if any(servers) else "missing")
    if mx_status == "present" and expected_mx:
        mx_status = "expected_present" if expected_mx in servers else "different"

    spf = policy_records(query(domain, "TXT"), "v=spf1")
    spf_status = "unavailable" if spf is None else (
        "missing" if not spf else "one_record" if len(spf) == 1 else "multiple"
    )
    dmarc = policy_records(query("_dmarc." + domain, "TXT"), "v=dmarc1")
    policy = tags(dmarc[0]).get("p") if dmarc and len(dmarc) == 1 else None
    dmarc_status = "unavailable" if dmarc is None else (
        "missing" if not dmarc else "multiple" if len(dmarc) > 1
        else "present" if policy in {"none", "quarantine", "reject"} else "invalid"
    )

    dkim = {}
    for selector in selectors:
        rows = query(selector + "._domainkey." + domain, "TXT")
        keys = [tags(row) for row in rows or ()]
        records = [value for value in keys if "p" in value and value.get("v", "DKIM1") == "DKIM1"]
        dkim[selector] = "unavailable" if rows is None else (
            "missing" if not records else "multiple" if len(records) > 1 else "present" if records[0]["p"] else "revoked"
        )
    return {"domain": domain, "mx": {"state": mx_status, "records": mx},
            "spf": {"state": spf_status}, "dmarc": {"state": dmarc_status, "policy": policy},
            "dkim": {"selectors": dkim, "state": "checked" if selectors else "selector_not_supplied"}}


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--domain", required=True)
    parser.add_argument("--expected-mx")
    parser.add_argument("--dkim-selector", action="append", default=[])
    args = parser.parse_args()
    domain = args.domain.lower().rstrip(".")
    expected = args.expected_mx.lower().rstrip(".") if args.expected_mx else None
    selectors = list(dict.fromkeys(value.lower() for value in args.dkim_selector))
    if len(domain) > 253 or not NAME.fullmatch(domain) or (expected and (len(expected) > 253 or not NAME.fullmatch(expected))):
        parser.error("Indica un dominio o nombre MX ASCII válido.")
    if any(not SELECTOR.fullmatch(value) or len(value + "._domainkey." + domain) > 253 for value in selectors):
        parser.error("Selector DKIM inválido.")
    print(json.dumps(audit(domain, expected, selectors), indent=2))


if __name__ == "__main__":
    main()
