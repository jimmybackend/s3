#!/usr/bin/env python3
from pathlib import Path
import sys

sys.path.insert(0, str(Path(__file__).resolve().parents[1] / "bin"))
from mail_cloud_institutional_admin import add_domain, parse_address, passwd_line, passwd_quota


def refused(action):
    try:
        action()
    except ValueError:
        return
    raise AssertionError("Unsafe institutional change accepted")


email = parse_address("prueba@campus.example")
hash_value = "$6$fixture$" + "x" * 86
created = passwd_line(email, hash_value, 105, 106, 500)
assert created == f"{email}:{{SHA512-CRYPT}}{hash_value}:105:106::/var/vmail/campus.example/prueba::userdb_quota_rule=*:storage=500M\n"
other = created.replace("prueba@", "another@").replace("/prueba::", "/another::")
assert passwd_quota(other + created, email, 300) == other + created.replace("storage=500M", "storage=300M")
refused(lambda: passwd_quota(created + created, email, 300))
refused(lambda: passwd_quota(created.replace("userdb_quota_rule", "userdb_quota_rule=\"example quoted\" userdb_quota_rule"), email, 300))
refused(lambda: parse_address("../@campus.example"))
events = []


def cli(*args):
    events.append(args)
    return "localhost" if args[-1] == "mydestination" else ""


assert add_domain("espacio.example", ["campus.example"], cli, False) == "preview"
assert not any("-e" in command for command in events)
refused(lambda: add_domain("campus.example", [], lambda *args: "hash:/etc/postfix/custom-domains", False))
print("Institutional admin validation, preview, quota updates and route guards passed")
