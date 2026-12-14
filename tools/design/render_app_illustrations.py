"""Render the illustrated category icons to PNG assets for the Flutter app (IW-110a).

Usage (from the repository root, needs `rsvg-convert` from librsvg):
    python3 tools/design/render_app_illustrations.py
Writes mobile/assets/ill/<name>.png (48 px), 2.0x/ (96 px) and 3.0x/ (144 px). Re-run after changing illustrations.py.
(The website uses its own line icons since IW-050s.)
"""
import os
import subprocess
import sys
import tempfile

sys.path.insert(0, os.path.dirname(__file__))
import illustrations as art  # noqa: E402

OUT = os.path.join(os.path.dirname(__file__), '..', '..', 'mobile', 'assets', 'ill')

for scale, folder in ((1, ''), (2, '2.0x'), (3, '3.0x')):
    os.makedirs(os.path.join(OUT, folder), exist_ok=True)
    for name, body in sorted(art.ILL.items()):
        px = 48 * scale
        svg = f'<svg xmlns="http://www.w3.org/2000/svg" width="{px}" height="{px}" viewBox="0 0 48 48" fill="none">{body}</svg>'
        with tempfile.NamedTemporaryFile('w', suffix='.svg', delete=False) as f:
            f.write(svg)
        subprocess.run(['rsvg-convert', '-w', str(px), '-h', str(px), '-o', os.path.join(OUT, folder, f'{name}.png'), f.name], check=True)
        os.unlink(f.name)
print('rendered', len(art.ILL), 'illustrations x 3 scales into', os.path.normpath(OUT))
