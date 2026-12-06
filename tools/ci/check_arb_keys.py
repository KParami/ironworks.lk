"""Fail CI when en/si/ta ARB files do not contain the same message keys (LOC-01, TR5-01).

Usage: python3 tools/ci/check_arb_keys.py mobile/lib/l10n
Exit code 0 = all locales complete, 1 = missing or empty keys (listed), 2 = files missing.
"""
import json
import sys
from pathlib import Path

LOCALES = ("en", "si", "ta")


def load(path: Path) -> dict:
    with path.open(encoding="utf-8") as f:
        data = json.load(f)
    # Keys starting with "@" are metadata, not messages.
    return {k: v for k, v in data.items() if not k.startswith("@")}


def main(folder: str) -> int:
    base = Path(folder)
    files = {loc: base / f"app_{loc}.arb" for loc in LOCALES}
    missing_files = [str(p) for p in files.values() if not p.is_file()]
    if missing_files:
        print("Missing ARB files:", ", ".join(missing_files))
        return 2
    messages = {loc: load(p) for loc, p in files.items()}
    reference = set(messages["en"])
    problems = []
    for loc in LOCALES:
        keys = set(messages[loc])
        for k in sorted(reference - keys):
            problems.append(f"{loc}: missing key '{k}'")
        for k in sorted(keys - reference):
            problems.append(f"{loc}: key '{k}' not in en (remove or add to en)")
        for k in sorted(keys & reference):
            if not str(messages[loc][k]).strip():
                problems.append(f"{loc}: empty translation for '{k}'")
    if problems:
        print("\n".join(problems))
        return 1
    print(f"OK: {len(reference)} keys present in {', '.join(LOCALES)}")
    return 0


if __name__ == "__main__":
    sys.exit(main(sys.argv[1] if len(sys.argv) > 1 else "mobile/lib/l10n"))
