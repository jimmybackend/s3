import importlib.util
import os
import ssl
import stat
import tempfile
import unittest
from pathlib import Path
from unittest.mock import patch
root = Path(__file__).resolve().parent.parent
spec = importlib.util.spec_from_file_location("verify", root / "bin/mail_cloud_verify.py")
module = importlib.util.module_from_spec(spec)
spec.loader.exec_module(module)

class VerifyTest(unittest.TestCase):
    def test_path(self):
        with tempfile.TemporaryDirectory() as d:
            p = Path(d) / "auth"
            p.touch()
            p.chmod(0o640)
            self.assertTrue(module.private_path(p, os.getuid(), os.getgid(), 0o640, stat.S_ISREG))
            p.chmod(0o644)
            self.assertFalse(module.private_path(p, os.getuid(), os.getgid(), 0o640, stat.S_ISREG))
            link = Path(d) / "link"
            link.symlink_to(p)
            self.assertFalse(module.private_path(link, os.getuid(), os.getgid(), 0o644, stat.S_ISREG))
    def test_tls(self):
        ctx = module.tls_context()
        self.assertTrue(ctx.check_hostname)
        self.assertEqual(ctx.verify_mode, ssl.CERT_REQUIRED)
        self.assertEqual(ctx.minimum_version, ssl.TLSVersion.TLSv1_2)
    def test_greeting(self):
        with patch.object(module.socket, "create_connection") as connect, patch.object(module, "tls_context") as context:
            raw = connect.return_value.__enter__.return_value
            tls = context.return_value.wrap_socket.return_value.__enter__.return_value
            stream = tls.makefile.return_value.__enter__.return_value
            stream.readline.return_value = b"* OK Dovecot ready\r\n"
            self.assertTrue(module.probe_imap())
            connect.assert_called_with(("127.0.0.1", 993), timeout=5)
            context.return_value.wrap_socket.assert_called_with(raw, server_hostname="mail.mailit.click")
            stream.readline.return_value = b"* BYE unavailable\r\n"
            self.assertFalse(module.probe_imap())

if __name__ == "__main__":
    unittest.main()
