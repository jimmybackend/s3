import importlib.util
import pathlib

path = pathlib.Path(__file__).resolve().parents[1] / "bin" / "mail_cloud_institutional_inventory.py"
spec = importlib.util.spec_from_file_location("mail_inventory", path)
inventory = importlib.util.module_from_spec(spec)
spec.loader.exec_module(inventory)

address = "inf@campus.example"
responses = {
    ("postconf", "-h", "virtual_mailbox_maps"): (0, "hash:/etc/postfix/esforzados-mailboxes"),
    ("postconf", "-h", "virtual_mailbox_domains"): (0, "campus.example, example.org"),
    ("postmap", "-q", address, inventory.MAILBOX_MAP): (0, "private-path"),
    ("doveadm", "user", "-f", "home", address): (0, "/private/mail"),
    ("doveadm", "-f", "table", "quota", "get", "-u", address): (
        0, "Quota name   Type    Value  Limit  %\nUser quota   STORAGE  769   512000  0\nUser quota MESSAGE 1 - 0"
    ),
}
good = inventory.report(address, lambda *command: responses[command])
assert good == {
    "postfix_domain": "configured", "postfix_recipient": "registered", "dovecot_user": "recognized",
    "quota": {"state": "available", "storage": [{"used_kib": 769, "limit_kib": 512000}]},
}
assert "private" not in str(good)
responses[("postconf", "-h", "virtual_mailbox_domains")] = (0, "hash:/etc/postfix/custom-domains")
responses[("postconf", "-h", "virtual_mailbox_maps")] = (0, "hash:/etc/postfix/custom-recipients")
responses[("doveadm", "user", "-f", "home", address)] = (1, "private-error")
responses.pop(("postmap", "-q", address, inventory.MAILBOX_MAP))
responses.pop(("doveadm", "-f", "table", "quota", "get", "-u", address))
different = inventory.report(address, lambda *command: responses[command])
assert different["postfix_domain"] == "indirect" and different["postfix_recipient"] == "unverified"
assert different["quota"]["state"] == "unavailable"
assert not inventory.ADDRESS.fullmatch("-u@example.org")
print("Institutional inventory quota parsing and private-output contract passed")

mailbox = "inf@campus.example"
effective = {
    ("doveadm", "user", "-f", "home", mailbox): (0, "/var/vmail/campus.example/inf"),
    ("doveadm", "user", "-f", "mail", mailbox): (0, ""),
    ("doveconf", "-h", "mail_location"): (0, "maildir:/var/vmail/%d/%n/Maildir"),
}
assert str(inventory.receipt_path(mailbox, lambda *args: effective[args])) == "/var/vmail/campus.example/inf/Maildir/new"
effective[("doveadm", "user", "-f", "mail", mailbox)] = (0, "mdbox:/private/custom")
assert inventory.receipt_path(mailbox, lambda *args: effective[args]) is None
