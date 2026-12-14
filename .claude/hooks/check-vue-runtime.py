#!/usr/bin/env python3
"""PostToolUse (Edit|Write): enforce decision D7 — no runtime-compiled Vue components.

D7 forbids `template: '...'` (string templates) in JS objects; `<template>`
in standard .vue SFCs is allowed. See .claude/rules/decisions/001-core.md.

Ported in 2026-12 from the Windows-only jarvis hook (jarvis commit 44569e3),
with two fixes: the edited file is read from disk, so Edit is checked too
(the original only saw Write's `content`), and the message goes to stderr,
the only stream Claude receives on exit 2.
"""
import json
import os
import re
import sys

try:
    data = json.load(sys.stdin)
except Exception:
    sys.exit(0)

path = (data.get("tool_input") or {}).get("file_path") or ""
if not re.search(r"\.(vue|js|ts)$", path, re.IGNORECASE) or not os.path.isfile(path):
    sys.exit(0)
if re.search(r"[/\\](node_modules|vendor|public[/\\]build)[/\\]", path):
    sys.exit(0)

with open(path, encoding="utf-8", errors="replace") as fh:
    lines = fh.read().split("\n")

violations = [f"  riga {i}: {line.strip()}"
              for i, line in enumerate(lines, 1)
              if re.search(r"(?<!<)\btemplate\s*:\s*['\"`]", line)]

if violations:
    print(f"Violazione D7 in {path}: 'template:' come stringa compilata a runtime.\n"
          "Converti in componente .vue SFC standard importato dal parent.\n"
          + "\n".join(violations), file=sys.stderr)
    sys.exit(2)
sys.exit(0)
