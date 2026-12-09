"""End-to-end SMTP/LMTP/IMAPS check against the isolated CI services."""
import imaplib
import os
import smtplib
import socket
import ssl
import time
from email.message import EmailMessage

def ready(port):
    for _ in range(30):
        try:
            with socket.create_connection(("127.0.0.1", port), timeout=1):
                return
        except OSError:
            time.sleep(1)
    raise RuntimeError(f"Service port {port} unavailable")

def require(condition, message):
    if not condition:
        raise AssertionError(message)

ready(25)
ready(993)
with smtplib.SMTP("127.0.0.1", 25, timeout=10) as smtp:
    smtp.ehlo()
    for recipient, expected in [("missing@example.org", 550), ("relay@example.net", 554)]:
        require(smtp.mail("sender@example.net")[0] == 250, "MAIL FROM rejected")
        code, _ = smtp.rcpt(recipient)
        require(code == expected, f"Expected {expected}, got {code}")
        smtp.rset()
    message = EmailMessage()
    message["From"] = "sender@example.net"
    message["To"] = "ci@example.org"
    message["Subject"] = "Mail Cloud synthetic integration"
    message.set_content("mail-cloud-lmtp-ci-marker")
    require(not smtp.send_message(message), "SMTP rejected known mailbox")
print("SMTP accepted known recipient and rejected unknown recipient and relay")
context = ssl.create_default_context(cafile="/etc/letsencrypt/live/mail.example.com/fullchain.pem")
context.minimum_version = ssl.TLSVersion.TLSv1_2
# Docker hostname and hosts mapping point to loopback; certificate name is verified.
with imaplib.IMAP4_SSL("mail.example.com", 993, ssl_context=context, timeout=10) as imap:
    imap.login("ci@example.org", os.environ["LAB_PASSWORD"])
    for _ in range(30):
        status, _ = imap.select("INBOX", readonly=True)
        require(status == "OK", "INBOX selection failed")
        status, rows = imap.uid("SEARCH", None, "ALL")
        require(status == "OK", "UID SEARCH failed")
        ids = rows[0].split()
        if ids:
            status, data = imap.uid("FETCH", ids[-1], "(BODY.PEEK[])")
            require(status == "OK" and any(isinstance(item, tuple) and b"mail-cloud-lmtp-ci-marker" in item[1] for item in data), "Message content mismatch")
            break
        time.sleep(1)
    else:
        raise AssertionError("LMTP message did not arrive")
print("SMTP -> LMTP -> Maildir -> authenticated IMAPS verified")
