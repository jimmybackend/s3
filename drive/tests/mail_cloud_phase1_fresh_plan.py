import importlib.util
import tempfile
import unittest
from pathlib import Path

root = Path(__file__).resolve().parent.parent
spec = importlib.util.spec_from_file_location("plan", root / "bin/mail_cloud_fresh_plan.py")
module = importlib.util.module_from_spec(spec)
spec.loader.exec_module(module)

class FreshPlanTest(unittest.TestCase):
    def test_empty_host(self):
        with tempfile.TemporaryDirectory() as d:
            p = Path(d)
            result = module.build_plan(p)
            self.assertFalse(result["apply_supported"])
            self.assertEqual(result["disposition"], "candidate-for-disposable-host-testing")
            self.assertEqual(result["changes_performed"], [])
            self.assertEqual(list(p.iterdir()), [])

    def test_existing_config_preserved(self):
        with tempfile.TemporaryDirectory() as d:
            p = Path(d)
            config = p / "etc/postfix"
            config.mkdir(parents=True)
            marker = config / "main.cf"
            marker.write_text("existing")
            result = module.build_plan(p)
            self.assertEqual(result["disposition"], "review-existing-or-adopt")
            self.assertIn("/etc/postfix", result["existing_paths"])
            self.assertEqual(marker.read_text(), "existing")

    def test_dangling_symlink_detected(self):
        with tempfile.TemporaryDirectory() as d:
            p = Path(d)
            (p / "var").mkdir()
            (p / "var/vmail").symlink_to(p / "missing")
            self.assertIn("/var/vmail", module.build_plan(p)["existing_paths"])

if __name__ == "__main__":
    unittest.main()
