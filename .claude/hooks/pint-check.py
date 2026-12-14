#!/usr/bin/env python3
"""PostToolUse (Edit|Write): Pint check on the edited PHP file. Changes nothing.

The codebase is not Pint-formatted yet (no baseline commit decided), so the
check only reports *regressions*: a file that was Pint-clean at HEAD, or is
new, and is no longer clean after the edit. Files already non-conforming at
HEAD are ignored, so the agent never reformats untouched code.

Exit 2 sends the message to Claude, which should fix only the style it
introduced.
"""
import json
import os
import subprocess
import sys
import tempfile

try:
    data = json.load(sys.stdin)
except Exception:
    sys.exit(0)

project = os.environ.get("CLAUDE_PROJECT_DIR") or data.get("cwd") or os.getcwd()
path = os.path.realpath((data.get("tool_input") or {}).get("file_path") or "")

if not path.endswith(".php") or not os.path.isfile(path):
    sys.exit(0)
if not path.startswith(project + os.sep):
    sys.exit(0)
rel = os.path.relpath(path, project)
if rel.startswith(("vendor" + os.sep, "storage" + os.sep, "bootstrap" + os.sep + "cache")):
    sys.exit(0)

pint = os.path.join(project, "vendor", "bin", "pint")
if not os.path.exists(pint):
    sys.exit(0)


def clean(target):
    return subprocess.run([pint, "--test", target], cwd=project,
                          capture_output=True, text=True).returncode == 0


if clean(rel):
    sys.exit(0)

head = subprocess.run(["git", "-C", project, "show", f"HEAD:{rel}"],
                      capture_output=True)
if head.returncode == 0:
    with tempfile.TemporaryDirectory() as tmp:
        copy = os.path.join(tmp, os.path.basename(rel))
        with open(copy, "wb") as fh:
            fh.write(head.stdout)
        if not clean(copy):
            sys.exit(0)  # already non-conforming at HEAD: not a regression

diff = subprocess.run([pint, "--test", "-v", rel], cwd=project,
                      capture_output=True, text=True)
print(f"{rel} era conforme a Pint (o è nuovo) e ora non lo è più. "
      "Correggi solo lo stile che hai introdotto; non riformattare il resto del file.\n"
      f"{(diff.stdout + diff.stderr).strip()[-2500:]}", file=sys.stderr)
sys.exit(2)
