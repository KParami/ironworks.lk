"""Turn `flutter analyze` and `flutter test --machine` output into GitHub annotations.

Claude cannot read CI logs, only annotations, so every analyzer issue and failed test is
re-emitted as a ::error line (file/line when known). Exit code is unchanged by this script.

Usage: python3 flutter_annotate.py analyze analyze.txt
       python3 flutter_annotate.py test test.jsonl
"""
import json
import re
import sys

MAX = 40


def esc(s: str) -> str:
    return s.replace('%', '%25').replace('\r', '').replace('\n', '%0A')[:900]


def analyze(path: str) -> None:
    n = 0
    for line in open(path, encoding='utf-8', errors='replace'):
        m = re.match(r'\s*(error|warning|info)\s+•\s+(.*?)\s+•\s+(\S+?):(\d+):(\d+)\s+•\s+(\S+)', line)
        if m and n < MAX:
            level = 'error' if m.group(1) == 'error' else 'warning'
            print(f'::{level} file=mobile/{m.group(3)},line={m.group(4)},col={m.group(5)}::{esc(m.group(6) + ": " + m.group(2))}')
            n += 1
    if n == 0:
        tail = open(path, encoding='utf-8', errors='replace').read()[-1500:]
        if 'No issues found' not in tail and ('issues found' in tail or 'Error' in tail or 'error' in tail):
            print(f'::error::{esc("flutter analyze output tail: " + tail)}')


def tests(path: str) -> None:
    names, errors, n = {}, {}, 0
    for line in open(path, encoding='utf-8', errors='replace'):
        line = line.strip()
        if not line.startswith('{'):
            if line and n < MAX and ('Error' in line or 'error' in line):
                print(f'::error::{esc("flutter test: " + line)}')
                n += 1
            continue
        try:
            e = json.loads(line)
        except json.JSONDecodeError:
            continue
        if e.get('type') == 'testStart':
            t = e['test']
            names[t['id']] = (t.get('name', ''), t.get('root_url') or t.get('url'), t.get('root_line') or t.get('line'))
        elif e.get('type') == 'print' and 'EXCEPTION CAUGHT' in e.get('message', ''):
            errors.setdefault(e.get('testID'), []).append(e['message'][:700])
        elif e.get('type') == 'error':
            errors.setdefault(e['testID'], []).append(e.get('error', '') + '\n' + e.get('stackTrace', '')[:400])
        elif e.get('type') == 'testDone' and e.get('result') != 'success' and not e.get('hidden') and n < MAX:
            name, url, line_no = names.get(e['testID'], ('?', None, None))
            file = (url or '').split('/mobile/')[-1] if url else ''
            loc = f' file=mobile/{file},line={line_no}' if file and line_no else ''
            print(f'::error{loc}::{esc("FAILED " + name + ": " + " | ".join(errors.get(e["testID"], [])))}')
            n += 1


if __name__ == '__main__':
    {'analyze': analyze, 'test': tests}[sys.argv[1]](sys.argv[2])
