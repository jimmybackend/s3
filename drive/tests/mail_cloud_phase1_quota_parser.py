import unittest
from mail_cloud_quota_parser import storage_quota

class QuotaParserTest(unittest.TestCase):
    def test_nested_response(self):
        self.assertEqual(storage_quota([[b'INBOX "User quota"'], [b'"User quota" (STORAGE 1 512000)']]), (1, 512000))
    def test_missing(self):
        for value in [None, [], [[b'INBOX'], [None]], [[b'INBOX'], [b'root (MESSAGE 1 2)']]]:
            with self.subTest(value=value):
                with self.assertRaises(ValueError):
                    storage_quota(value)
    def test_ambiguous(self):
        with self.assertRaises(ValueError):
            storage_quota([[b'INBOX root1 root2'], [b'root1 (STORAGE 1 2)', b'root2 (STORAGE 3 4)']])

if __name__ == "__main__":
    unittest.main()
