#!/usr/bin/env python3
"""Verify the 25 individual original PNG design references without a nested ZIP.

The user asked to omit the redundant 25-screen ZIP from cumulative source.
Reference PNG hashes and dimensions are preserved for auditability.
"""
from pathlib import Path
import json,hashlib,sys,struct
ROOT=Path(__file__).resolve().parents[1]
manifest=json.loads((ROOT/'assets/reference-25-screens/SCREEN_ASSET_MANIFEST.json').read_text())
rows=manifest['screens']
if manifest.get('archive_embedded') or manifest.get('archive_path'):
    sys.exit('FAIL: nested 25-screen ZIP must not be bundled')
if len(rows)!=25 or [x['screen_number'] for x in rows]!=list(range(1,26)):
    sys.exit('FAIL: 25 screen manifest entries required')
for record in rows:
    fp=ROOT/record['file_path']
    if not fp.is_file():sys.exit('FAIL: missing '+str(fp))
    data=fp.read_bytes()
    if hashlib.sha256(data).hexdigest()!=record['sha256']:
        sys.exit('FAIL: image digest mismatch '+str(fp))
    if len(data)!=record['bytes']:
        sys.exit('FAIL: image size mismatch '+str(fp))
    if data[:8]!=b'\x89PNG\r\n\x1a\n' or data[12:16]!=b'IHDR':
        sys.exit('FAIL: image header invalid '+str(fp))
    if struct.unpack('>II',data[16:24])!=(record['width_px'],record['height_px']):
        sys.exit('FAIL: image dimensions mismatch '+str(fp))
if list(ROOT.rglob('Vertex_Exam_25_Screens_PNG.zip')):
    sys.exit('FAIL: excluded 25-screen archive found')
print('PASS: 25/25 standalone original PNG refs, hashes, dimensions; nested ZIP excluded')
