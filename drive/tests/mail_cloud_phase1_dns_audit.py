from pathlib import Path
import sys

sys.path.insert(0, str(Path(__file__).resolve().parents[1] / "bin"))
from mail_cloud_dns_audit import audit

domain = "escuela.example"
answers = {
    (domain, "MX"): ["10 mail.escuela.example."],
    (domain, "TXT"): [" v=unrelated", "v=spf1 include:fixture.example -all"],
    ("_dmarc." + domain, "TXT"): ["v=DMARC1;p=quarantine; rua=mailto:fixture@example.org"],
    ("dkim1._domainkey." + domain, "TXT"): ["v=DKIM1; k=rsa; p=fixture"],
    ("old._domainkey." + domain, "TXT"): ["v=DKIM1; p="],
}
result = audit(domain, "mail.escuela.example", ["dkim1", "old"], lambda name, kind: answers.get((name, kind), []))
assert result["mx"]["state"] == "expected_present"
assert result["spf"]["state"] == "one_record"
assert result["dmarc"]["policy"] == "quarantine"
assert result["dkim"]["selectors"] == {"dkim1": "present", "old": "revoked"}
assert "mailto" not in str(result)
answers[(domain, "MX")] = ["0 ."]
answers[(domain, "TXT")].append("v=spf1 -all")
answers[("_dmarc." + domain, "TXT")] = ["v=DMARC1; p=bogus"]
assert audit(domain, query=lambda name, kind: answers.get((name, kind))) == {
    "domain": domain, "mx": {"state":"missing","records":["0 ."]},
    "spf":{"state":"multiple"}, "dmarc":{"state":"invalid","policy":"bogus"},
    "dkim":{"state":"selector_not_supplied","selectors":{}},
}
assert audit(domain, query=lambda *_: None)["spf"]["state"] == "unavailable"
print("Mail DNS audit classifications passed")
