#!/usr/bin/env python3
"""Sync Part 13 static website and existing Part 12 admin into Laravel public root.
Run after modifying web/. Leaves Laravel index.php untouched, overwrites only known site assets.
"""
from pathlib import Path
from shutil import copy2
root=Path(__file__).resolve().parents[1];src=root/'web';dst=root/'backend/public'
allowed={'.html','.xml','.txt','.webmanifest'}
files=[p for p in src.rglob('*') if p.is_file() and (p.suffix in allowed or p.relative_to(src).parts[0] in {'assets','gsm'} or p.name=='config.js')]
for p in files:
    target=dst/p.relative_to(src);target.parent.mkdir(parents=True,exist_ok=True);copy2(p,target)
print(f'Synced {len(files)} static site files to {dst}')
