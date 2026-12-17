"""Read-only permission check for tracked PHP/JS. Does not read file contents."""
import json
import os
import sys
from pathlib import Path, PurePosixPath
import stat
import subprocess

ROOT = Path(__file__).resolve().parents[1]


def check(root, names, *, current_user=False):
    root = Path(root)
    issues = []
    checked = 0

    def inspect(path, directory):
        relative = str(path.relative_to(root))
        try:
            mode = path.lstat().st_mode
        except FileNotFoundError:
            issues.append(dict(path=relative, reason="MISSING"))
            return False
        except OSError:
            issues.append(dict(path=relative, reason="STAT_FAILED"))
            return False
        if stat.S_ISLNK(mode):
            issues.append(dict(path=relative, reason="SYMLINK_REQUIRES_REVIEW"))
            return False
        if not (stat.S_ISDIR(mode) if directory else stat.S_ISREG(mode)):
            issues.append(dict(path=relative, reason="UNEXPECTED_TYPE"))
            return False
        if not mode & (0o001 if directory else 0o004):
            reason = "DIRECTORY_NOT_SEARCHABLE" if directory else "SOURCE_NOT_READABLE"
            if path == root:
                reason = "RUNTIME_ROOT_NOT_SEARCHABLE"
            issues.append(dict(path=relative, mode=oct(stat.S_IMODE(mode)), reason=reason))
        if current_user and not os.access(path, os.X_OK if directory else os.R_OK):
            issues.append(dict(path=relative, reason="RUNTIME_ACCOUNT_DENIED"))
            return False
        return True

    # Check the parent before touching the child, including a symlinked directory.
    directories = {root: inspect(root, True)}
    if directories[root]:
        for name in names:
            rel = PurePosixPath(name)
            if (rel.is_absolute() or ".." in rel.parts or not rel.parts
                    or rel.parts[0] not in ("src", "public") or rel.suffix not in (".php", ".js")):
                continue
            parent = root
            for part in rel.parts[:-1]:
                parent = parent / part
                if parent not in directories:
                    directories[parent] = inspect(parent, True)
                if not directories[parent]:
                    break
            else:
                if inspect(parent / rel.name, False):
                    checked += 1
    if not checked and not issues:
        issues.append(dict(path=".", reason="NO_RUNTIME_SOURCES"))
    return dict(status="FAIL" if issues else "PASS", checked_sources=checked, issues=issues,
                mode_only=not current_user, modifies_permissions=False)


def main():
    try:
        raw = subprocess.check_output(["git", "ls-files", "-z", "--", "src", "public"],
                                      cwd=ROOT, stderr=subprocess.DEVNULL, timeout=30)
        result = check(ROOT, raw.decode().split("\0"), current_user="--current-user" in sys.argv)
    except (OSError, subprocess.SubprocessError, UnicodeError):
        result = dict(status="FAIL", checked_sources=0, mode_only=True, modifies_permissions=False,
                      issues=[dict(path=".", reason="GIT_INVENTORY_UNAVAILABLE")])
    print(json.dumps(result, indent=2))
    return 0 if result["status"] == "PASS" else 1


if __name__ == "__main__":
    raise SystemExit(main())
