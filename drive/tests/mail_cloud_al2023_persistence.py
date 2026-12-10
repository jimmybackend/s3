"""Verify synthetic mailbox survives daemon restart and exposes default quota."""
import imaplib
import os
import ssl
import time

context = ssl.create_default_context(cafile="/etc/letsencrypt/live/mail.example.com/fullchain.pem")
context.minimum_version = ssl.TLSVersion.TLSv1_2
for attempt in range(30):
    try:
        conn = imaplib.IMAP4_SSL("mail.example.com", 993, ssl_context=context, timeout=5)
        break
    except OSError:
        if attempt == 29:
            raise
        time.sleep(1)
with conn as imap:
    imap.login("ci@example.org", os.environ["LAB_PASSWORD"])
    assert imap.select("INBOX", readonly=True)[0] == "OK"
    status, rows = imap.uid("SEARCH", None, "ALL")
    assert status == "OK" and rows[0].split(), "Message lost on restart"
    status, data = imap.uid("FETCH", rows[0].split()[-1], "(BODY.PEEK[])")
    assert status == "OK" and any(isinstance(x, tuple) and b"mail-cloud-lmtp-ci-marker" in x[1] for x in data)
    status, data = imap.getquotaroot("INBOX")
    assert status == "OK", "QUOTA command unavailable"
    import re
    quota = b" ".join(x for x in data if isinstance(x, bytes))
    # imaplib returns QUOTAROOT plus QUOTA response in getquotaroot.
    match = re.search(rb"STORAGE\s+(\d+)\s+(\d+)", quota)
    assert match and int(match.group(2)) == 512000, "Unexpected default quota"
    assert 0 <= int(match.group(1)) <= 512000
print("Message persisted after daemon restart; IMAP quota reports 512000 KiB")
