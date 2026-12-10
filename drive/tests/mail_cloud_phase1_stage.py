import importlib.util
import json
import os
import tempfile
import unittest
from pathlib import Path

root = Path(__file__).resolve().parent.parent
spec = importlib.util.spec_from_file_location("stage", root / "bin/mail_cloud_stage.py")
module = importlib.util.module_from_spec(spec)
spec.loader.exec_module(module)

class StageTest(unittest.TestCase):
    def test_idempotence_and_permissions(self):
        with tempfile.TemporaryDirectory() as d:
            directory = Path(d)
            example = root / "config/mail-cloud.json.example"
            module.stage(directory, example)
            target = directory / "mail-cloud.json"
            self.assertEqual(target.stat().st_mode & 0o777, 0o600)
            self.assertIs(json.loads(target.read_text())["enabled"], False)
            target.write_text("preserve me")
            module.stage(directory, example)
            self.assertEqual(target.read_text(), "preserve me")
            self.assertEqual(list(directory.iterdir()), [target])

    def test_symlink_refused(self):
        with tempfile.TemporaryDirectory() as d:
            directory = Path(d)
            target = directory / "mail-cloud.json"
            target.symlink_to(directory / "missing")
            with self.assertRaises(ValueError):
                module.stage(directory, root / "config/mail-cloud.json.example")
            self.assertTrue(target.is_symlink())

    def test_unsafe_directory_refused(self):
        with tempfile.TemporaryDirectory() as d:
            directory = Path(d)
            directory.chmod(0o777)
            with self.assertRaises(ValueError):
                module.stage(directory, root / "config/mail-cloud.json.example")

if __name__ == "__main__":
    unittest.main()
