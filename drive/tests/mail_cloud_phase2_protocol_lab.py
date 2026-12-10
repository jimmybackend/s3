"""Local TLS protocol fixtures; no real provider or network credentials."""
import base64
import pathlib
import socket
import ssl
import subprocess
import tempfile
import threading

ROOT = pathlib.Path(__file__).resolve().parent
EML = b"From: ci@example.org\r\nSubject: test\r\n\r\nhello\r\n"

def run(mode, context, ca):
    listener = socket.socket()
    listener.bind(("127.0.0.1", 0))
    listener.listen(1)
    listener.settimeout(10)
    errors = []
    def serve():
        try:
            raw, _ = listener.accept()
            with raw:
                raw.settimeout(8)
                try:
                    conn = context.wrap_socket(raw, server_side=True)
                except ssl.SSLError:
                    if mode == "bad-peer":
                        return
                    raise
                with conn, conn.makefile("rb") as reader:
                    if mode == "bad-peer":
                        # PHP may reject the hostname after the TLS handshake.
                        # The PHP process must assert connect returned false; also ensure no application data arrives.
                        assert reader.read(1) == b"", "Application data on invalid peer connection"
                        return
                    def send(data):
                        conn.sendall(data)
                    def expect(value):
                        got = reader.readline(65536)
                        if got != value:
                            raise AssertionError("Unexpected protocol command")
                    def command(value, response):
                        line = reader.readline(65536)
                        tag, rest = line.split(b" ", 1)
                        assert rest == value + b"\r\n"
                        send(response + tag + b" OK completed\r\n")
                    if mode == "imap":
                        send(b"* OK ready\r\n")
                        command(b"CAPABILITY", b"* CAPABILITY IMAP4rev1 AUTH=PLAIN\r\n")
                        line = reader.readline()
                        tag, rest = line.split(b" ", 1)
                        assert rest == b"AUTHENTICATE PLAIN\r\n"
                        send(b"+ \r\n")
                        expect(base64.b64encode(b"\0ci@example.org\0synthetic-password") + b"\r\n")
                        send(b"* CAPABILITY IMAP4rev1 AUTH=PLAIN\r\n* OK authentication complete\r\n" + tag + b" OK authenticated\r\n")
                        command(b'LIST "" "*"', b'* LIST (\\HasNoChildren) "/" "INBOX"\r\n')
                        command(b'EXAMINE "INBOX"', b"* 1 EXISTS\r\n* OK [UIDVALIDITY 77] valid\r\n* OK [UIDNEXT 43] next\r\n")
                        command(b"UID SEARCH UID 1:42", b"* SEARCH 42\r\n")
                        command(b"UID FETCH 42 (UID FLAGS RFC822.SIZE)", b"* 1 FETCH (UID 42 FLAGS () RFC822.SIZE 50)\r\n")
                        command(b'EXAMINE "INBOX"', b"* 100000 EXISTS\r\n* OK [UIDVALIDITY 77] valid\r\n* OK [UIDNEXT 100001] next\r\n")
                        command(b"UID SEARCH UID 99501:100000", b"* SEARCH 99999 100000\r\n")
                        command(b"UID FETCH 100000,99999 (UID FLAGS RFC822.SIZE)", b"* 1 FETCH (UID 99999 FLAGS () RFC822.SIZE 51)\r\n* 2 FETCH (UID 100000 FLAGS () RFC822.SIZE 52)\r\n")
                        command(b'EXAMINE "INBOX"', b"* OK [UIDVALIDITY 77] valid\r\n")
                        command(b"UID FETCH 42 (UID BODY.PEEK[])", b"* 1 FETCH (UID 42 BODY[] {" + str(len(EML)).encode() + b"}\r\n" + EML + b")\r\n")
                    else:
                        send(b"220 mail.example.org ready\r\n")
                        expect(b"EHLO localhost\r\n")
                        send(b"250-mail.example.org\r\n250 AUTH XOAUTH2\r\n")
                        expect(b"AUTH XOAUTH2 " + base64.b64encode(b"user=ci@example.org\x01auth=Bearer synthetic-token\x01\x01") + b"\r\n")
                        send(b"235 authenticated\r\n")
                        if mode == "smtp-spoof":
                            assert reader.read(1) == b"", "Envelope sent for prohibited headers"
                            return
                        expect(b"MAIL FROM:<ci@example.org>\r\n")
                        send(b"250 OK\r\n")
                        expect(b"RCPT TO:<ok@example.org>\r\n")
                        send(b"250 OK\r\n")
                        expect(b"RCPT TO:<bad@example.org>\r\n")
                        send(b"550 rejected\r\n")
                        expect(b"DATA\r\n")
                        send(b"354 continue\r\n")
                        for line in [b"From: ci@example.org\r\n",b"To: ok@example.org\r\n",b"Subject: test\r\n",b"\r\n",b"..dot\r\n",b".\r\n"]:
                            expect(line)
                        if mode != "smtp-unknown":
                            send(b"250 queued\r\n")
        except Exception as exc:
            errors.append(exc)
        finally:
            listener.close()
    worker = threading.Thread(target=serve, daemon=True)
    worker.start()
    result = subprocess.run(["php", str(ROOT/"mail_cloud_phase2_protocol.php"),mode,str(listener.getsockname()[1]),str(ca)],timeout=25)
    worker.join(10)
    if worker.is_alive() or errors or result.returncode:
        raise RuntimeError(f"Scenario failed: {mode}: {errors}")

with tempfile.TemporaryDirectory() as d:
    ca = pathlib.Path(d)/"cert.pem"
    key = pathlib.Path(d)/"key.pem"
    subprocess.run(["openssl","req","-x509","-newkey","rsa:2048","-nodes","-days","1","-subj","/CN=mail.example.org","-addext","subjectAltName=DNS:mail.example.org","-keyout",str(key),"-out",str(ca)],check=True,stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL)
    context=ssl.SSLContext(ssl.PROTOCOL_TLS_SERVER)
    context.minimum_version=ssl.TLSVersion.TLSv1_2
    context.load_cert_chain(ca,key)
    for mode in ["imap","smtp","smtp-unknown","smtp-spoof","bad-peer"]:
        run(mode,context,ca)
print("Local TLS protocol fixtures completed")
