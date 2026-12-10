import importlib.util
import unittest
from pathlib import Path

root = Path(__file__).resolve().parent.parent
spec = importlib.util.spec_from_file_location("candidate", root / "bin/mail_cloud_fresh_candidate.py")
module = importlib.util.module_from_spec(spec)
spec.loader.exec_module(module)

class CandidateTest(unittest.TestCase):
    def test_closed_relay_and_empty_accounts(self):
        result = module.candidate("mail.example.com", "example.org")
        p = result["postfix_main_cf_settings"]
        self.assertEqual(p["smtpd_relay_restrictions"], "reject_unauth_destination")
        self.assertEqual(p["smtpd_reject_unlisted_recipient"], "yes")
        self.assertEqual(p["smtpd_sasl_auth_enable"], "no")
        self.assertEqual(p["message_size_limit"], "26214400")
        self.assertEqual(result["initial_recipient_map"], "")
        self.assertEqual(result["initial_passwd_file"], "")
        self.assertFalse(result["apply_supported"])
        self.assertEqual(result["changes_performed"], [])
        self.assertIn("address = 127.0.0.1", result["dovecot_2_3_standalone_candidate"])
        self.assertIn("ssl_min_protocol = TLSv1.2", result["dovecot_2_3_standalone_candidate"])

    def test_reject_injection(self):
        for value in ["example.org\nssl = no", "../example.org", "a..org", "a.org;bad", "-a.org", "a.org "]:
            with self.subTest(value=value):
                with self.assertRaises(ValueError):
                    module.candidate("mail.example.com", value)

    def test_reject_equal_names(self):
        with self.assertRaises(ValueError):
            module.candidate("example.org", "example.org")

if __name__ == "__main__":
    unittest.main()
