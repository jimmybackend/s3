#!/usr/bin/env python3
"""Stage a disabled Mail Cloud configuration; no service or package changes."""
import json
import os
import stat
import sys
import tempfile
from pathlib import Path

def stage(directory, example):
    # Production caller uses a fixed root-owned directory. Never follow a symlink.
    info = directory.lstat()
    if not stat.S_ISDIR(info.st_mode) or info.st_uid != os.geteuid() or info.st_mode & 0o022:
        raise ValueError("Configuration directory must be owned by the operator and not group/world writable")
    data = json.loads(example.read_text(encoding="utf-8"))
    if data.get("schema_version") != 1 or data.get("enabled") is not False or data["institutional"]["smtp"]["enabled"] is not False or data["backup"]["enabled"] is not False:
        raise ValueError("Unsafe configuration template")
    target = directory / "mail-cloud.json"
    fd, temporary = tempfile.mkstemp(prefix=".mail-cloud-", dir=directory)
    try:
        with os.fdopen(fd, "w", encoding="utf-8") as stream:
            json.dump(data, stream, indent=2)
            stream.write("\n")
            stream.flush()
            os.fsync(stream.fileno())
        try:
            os.link(temporary, target, follow_symlinks=False)
        except FileExistsError:
            info = target.lstat()
            if not stat.S_ISREG(info.st_mode) or info.st_uid != os.geteuid() or info.st_mode & 0o077:
                raise ValueError("Existing configuration has unsafe ownership, type or permissions")
            print("Existing configuration preserved; not validated or activated")
            return
        print("Disabled configuration staged; no service changes")
    finally:
        os.unlink(temporary)

def main():
    if sys.argv[1:] != ["--stage-disabled"] or os.geteuid() != 0:
        print("Explicit --stage-disabled and root required", file=sys.stderr)
        return 2
    try:
        stage(Path("/etc/arcadecloud-drive"), Path(__file__).resolve().parent.parent / "config/mail-cloud.json.example")
    except (OSError, ValueError, KeyError) as exc:
        print("Staging refused: " + str(exc), file=sys.stderr)
        return 1
    return 0

if __name__ == "__main__":
    sys.exit(main())
