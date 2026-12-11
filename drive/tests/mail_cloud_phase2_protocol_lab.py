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
                        command(b"CAPABILITY", b"* CAPABILITY IMAP4rev1 SPECIAL-USE\r\n")
                        command(b'LIST "" "*" RETURN (SPECIAL-USE)', (
                            b'* LIST (\\HasNoChildren) "/" "INBOX"\r\n'
                            b'* LIST (\\Sent) "/" "Archivado local"\r\n'
                            b'* LIST (\\Noselect \\Trash) "/" "Virtual"\r\n'
                        ))

                        def summary_headers(uid, raw, uid_first=True):
                            section = b"BODY[HEADER.FIELDS (FROM TO SUBJECT DATE CONTENT-TYPE CONTENT-DISPOSITION MESSAGE-ID REFERENCES IN-REPLY-TO)]"
                            identity = f"UID {uid}".encode()
                            prefix = b"* 1 FETCH (" + (identity + b" " if uid_first else b"")
                            suffix = b")\r\n" if uid_first else b" " + identity + b")\r\n"
                            command(b"UID FETCH " + str(uid).encode()
                                    + b" (UID BODY.PEEK[HEADER.FIELDS (FROM TO SUBJECT DATE CONTENT-TYPE CONTENT-DISPOSITION MESSAGE-ID REFERENCES IN-REPLY-TO)]<0.4096>)",
                                    prefix + section + b"<0> {" + str(len(raw)).encode() + b"}\r\n" + raw + suffix)

                        command(b'EXAMINE "INBOX"', b"* 1 EXISTS\r\n* OK [UIDVALIDITY 77] valid\r\n* OK [UIDNEXT 43] next\r\n")
                        command(b"UID SEARCH UID 1:42", b"* SEARCH 42\r\n")
                        command(b"UID FETCH 42 (UID FLAGS RFC822.SIZE)", b"* 1 FETCH (UID 42 FLAGS () RFC822.SIZE 50)\r\n")
                        command(b'EXAMINE "INBOX"', b"* 100000 EXISTS\r\n* OK [UIDVALIDITY 77] valid\r\n* OK [UIDNEXT 100001] next\r\n")
                        command(b"UID SEARCH UID 99501:100000", b"* SEARCH 99999 100000\r\n")
                        command(b"UID FETCH 100000,99999 (UID FLAGS RFC822.SIZE)", b"* 1 FETCH (UID 99999 FLAGS () RFC822.SIZE 51)\r\n* 2 FETCH (UID 100000 FLAGS () RFC822.SIZE 52)\r\n")
                        def sparse_mailbox(validity=77):
                            command(b'EXAMINE "INBOX"', f"* 3 EXISTS\r\n* OK [UIDVALIDITY {validity}] valid\r\n* OK [UIDNEXT 10001] next\r\n".encode())

                        single_mailbox = b"* 1 EXISTS\r\n* OK [UIDVALIDITY 77] valid\r\n* OK [UIDNEXT 43] next\r\n"
                        command(b'EXAMINE "INBOX"', single_mailbox)
                        line = reader.readline()
                        tag, rest = line.split(b" ", 1)
                        search = "teología".encode()
                        assert rest == b"UID SEARCH CHARSET UTF-8 UID 1:42 UNSEEN TEXT {" + str(len(search)).encode() + b"}\r\n"
                        send(b"+ Ready for literal\r\n")
                        expect(search + b"\r\n")
                        send(b"* SEARCH 42\r\n" + tag + b" OK completed\r\n")
                        command(b"UID FETCH 42 (UID FLAGS RFC822.SIZE)", b"* 1 FETCH (UID 42 FLAGS () RFC822.SIZE 50)\r\n")
                        summary_headers(42, b"Subject: filter match\r\n\r\n")
                        command(b'EXAMINE "INBOX"', single_mailbox)
                        command(b"UID SEARCH UID 1:42 FLAGGED", b"* SEARCH\r\n")
                        sparse_mailbox()
                        command(b"UID SEARCH UID 9501:10000", b"* SEARCH 9999 10000\r\n")
                        command(b"UID FETCH 10000 (UID FLAGS RFC822.SIZE)", b"* 3 FETCH (UID 10000 FLAGS () RFC822.SIZE 50)\r\n")
                        summary_headers(10000, b"From: ci@example.org\r\nTo: receiver@example.org\r\nSubject: test\r\n folded\r\nMessage-ID: <test@ci.example.org>\r\nReferences: <root@ci.example.org>\r\nContent-Type: multipart/mixed; boundary=a\r\n\r\n")
                        sparse_mailbox()
                        command(b"UID SEARCH UID 9500:9999", b"* SEARCH 9999\r\n")
                        for lower in [9000, 8500, 8000]:
                            command(f"UID SEARCH UID {lower}:{lower + 499}".encode(), b"* SEARCH\r\n")
                        command(b"UID FETCH 9999 (UID FLAGS RFC822.SIZE)", b"* 2 FETCH (UID 9999 FLAGS (\\Seen) RFC822.SIZE 51)\r\n")
                        summary_headers(9999, b"Subject: read\r\n\r\n", uid_first=False)
                        sparse_mailbox()
                        for lower in [7500, 7000, 6500, 6000]:
                            command(f"UID SEARCH UID {lower}:{lower + 499}".encode(), b"* SEARCH\r\n")
                        sparse_mailbox()
                        for lower in [5500, 5000, 4500, 4000]:
                            command(f"UID SEARCH UID {lower}:{lower + 499}".encode(), b"* SEARCH 4200\r\n" if lower == 4000 else b"* SEARCH\r\n")
                        command(b"UID FETCH 4200 (UID FLAGS RFC822.SIZE)", b"* 1 FETCH (UID 4200 FLAGS () RFC822.SIZE 52)\r\n")
                        summary_headers(4200, b"Subject: " + b"x" * (4096 - len(b"Subject: ")))
                        sparse_mailbox(validity=78)
                        command(b'EXAMINE "INBOX"', b"* OK [UIDVALIDITY 77] valid\r\n")
                        command(b"UID FETCH 42 (UID BODY.PEEK[])", b"* 1 FETCH (UID 42 BODY[] {" + str(len(EML)).encode() + b"}\r\n" + EML + b")\r\n")
                        command(b'EXAMINE "INBOX"', b"* OK [UIDVALIDITY 77] valid\r\n")
                        command(b"UID FETCH 42 (UID BODY.PEEK[])", b"* 1 FETCH (BODY[] {" + str(len(EML)).encode() + b"}\r\n" + EML + b" UID 42)\r\n")
                        command(b'EXAMINE "INBOX"', b"* 4 EXISTS\r\n* OK [UIDVALIDITY 77] valid\r\n* OK [UIDNEXT 100] next\r\n")
                        command(b"UID SEARCH UID 3:99", b"* SEARCH 80 22 3 17\r\n")
                        command(b'EXAMINE "INBOX"', b"* 1 EXISTS\r\n* OK [UIDVALIDITY 78] valid\r\n* OK [UIDNEXT 100] next\r\n")
                        command(b"UID SEARCH UID 1:99", b"* SEARCH 7\r\n")
                        for apply in (False, True):
                            command(b'EXAMINE "INBOX"', single_mailbox)
                            command(b"UID SEARCH UID 42:42", b"* SEARCH 42\r\n")
                            command(b'EXAMINE "INBOX"', single_mailbox)
                            command(b"UID FETCH 42 (UID BODY.PEEK[])", b"* 1 FETCH (UID 42 BODY[] {" + str(len(EML)).encode() + b"}\r\n" + EML + b")\r\n")
                            if apply:
                                command(b"CAPABILITY", b"* CAPABILITY IMAP4rev1 UIDPLUS\r\n")
                                command(b'SELECT "INBOX"', single_mailbox)
                                command(b"UID STORE 42 +FLAGS.SILENT (\\Deleted)", b"")
                                command(b"UID EXPUNGE 42", b"* 1 EXPUNGE\r\n")
                                command(b"UID SEARCH UID 42:42", b"* SEARCH\r\n")
                        command(b'SELECT "INBOX"', single_mailbox)
                        command(b"UID FETCH 42 (UID)", b"* 1 FETCH (UID 42)\r\n")
                        command(b"UID STORE 42 +FLAGS.SILENT (\\Seen)", b"")
                        command(b'SELECT "INBOX"', single_mailbox.replace(b"UIDVALIDITY 77", b"UIDVALIDITY 78"))
                        command(b'SELECT "INBOX"', single_mailbox)
                        command(b"UID FETCH 42,43 (UID)", b"* 1 FETCH (UID 42)\r\n")
                        command(b"CAPABILITY", b"* CAPABILITY IMAP4rev1 MOVE SPECIAL-USE\r\n")
                        command(b"CAPABILITY", b"* CAPABILITY IMAP4rev1 MOVE SPECIAL-USE\r\n")
                        command(b'LIST "" "*" RETURN (SPECIAL-USE)', b'* LIST (\\Archive) "/" "Historico"\r\n')
                        command(b'SELECT "INBOX"', single_mailbox)
                        command(b"UID FETCH 42 (UID)", b"* 1 FETCH (UID 42)\r\n")
                        command(b'UID MOVE 42 "Historico"', b"")
                        command(b"CAPABILITY", b"* CAPABILITY IMAP4rev1\r\n")
                        for index in range(2):
                            command(b"CAPABILITY", b"* CAPABILITY IMAP4rev1 SPECIAL-USE\r\n")
                            command(b'LIST "" "*" RETURN (SPECIAL-USE)', b'* LIST (\\Sent) "/" "Enviados"\r\n')
                            command(b'EXAMINE "Enviados"', single_mailbox)
                            command(b'UID SEARCH HEADER Message-ID "<fixture@example.org>"', b"* SEARCH 42\r\n" if index else b"* SEARCH\r\n")
                            if index == 0:
                                line = reader.readline()
                                tag, rest = line.split(b" ", 1)
                                assert rest == b'APPEND "Enviados" (\\Seen) {' + str(len(EML)).encode() + b"}\r\n"
                                send(b"+ Ready for message\r\n")
                                assert reader.read(len(EML)) == EML
                                expect(b"\r\n")
                                send(tag + b" OK append completed\r\n")
                        command(b"CAPABILITY", b"* CAPABILITY IMAP4rev1 MOVE\r\n")
                        command(b"CAPABILITY", b"* CAPABILITY IMAP4rev1 MOVE\r\n")
                        command(b'LIST "" "*"', b'* LIST () "/" "INBOX"\r\n')
                        command(b'CREATE "Trash"', b"")
                        command(b'SELECT "INBOX"', single_mailbox)
                        command(b"UID FETCH 42 (UID)", b"* 1 FETCH (UID 42)\r\n")
                        command(b'UID MOVE 42 "Trash"', b"")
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
