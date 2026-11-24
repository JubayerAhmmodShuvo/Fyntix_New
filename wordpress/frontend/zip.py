# Portable zipper (no `zip` binary needed): python3 frontend/zip.py
import os, zipfile
here = os.path.dirname(os.path.abspath(__file__)); root = os.path.dirname(here)
os.makedirs(os.path.join(root, 'release'), exist_ok=True)
for name in ('fyntix-theme', 'fyntix-blocks'):
    out = os.path.join(root, 'release', name + '.zip')
    with zipfile.ZipFile(out, 'w', zipfile.ZIP_DEFLATED) as z:
        for d, _, files in os.walk(os.path.join(root, name)):
            for f in sorted(files):
                if f == '.DS_Store': continue
                p = os.path.join(d, f); z.write(p, os.path.relpath(p, root))
    print(out, os.path.getsize(out))
