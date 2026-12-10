"""Verify the PHP-submitted message reaches the synthetic local mailbox."""
import imaplib
import os
import ssl
import time
context = ssl.create_default_context(cafile="/etc/letsencrypt/live/mail.example.com/fullchain.pem")
with imaplib.IMAP4_SSL("mail.example.com", 993, ssl_context=context, timeout=10) as imap:
    imap.login("ci@example.org", os.environ["LAB_PASSWORD"])
    for _ in range(30):
        assert imap.select("INBOX", readonly=True)[0] == "OK"
        status, rows = imap.uid("SEARCH", None, "SUBJECT", '"PHP submission fixture"')
        assert status == "OK"
        if rows[0].split():
            status, data = imap.uid("FETCH", rows[0].split()[-1], "(BODY.PEEK[])")
            assert status == "OK" and any(isinstance(x,tuple) and b"mail-cloud-php-submission-marker" in x[1] for x in data)
            break
        time.sleep(1)
    else:
        raise AssertionError("PHP-submitted message did not arrive")
print("PHP SMTP -> Postfix -> LMTP -> Maildir delivery verified")
