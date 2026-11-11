#!/usr/bin/env python3
"""Import exact user-approved screenshot PNGs from a ZIP archive or source folder.

Supports canonical Screen_NN_...png names and original Library filenames.
Never creates illustrations or substitutes visual references.
"""
import argparse, json, hashlib, io, sys, zipfile
from pathlib import Path
try:
    from PIL import Image
except ImportError:
    Image = None
ROOT=Path(__file__).resolve().parents[1]

def main():
    parser=argparse.ArgumentParser()
    parser.add_argument('source',type=Path,help='Path to the exact 25-screen PNG ZIP or a folder of PNGs')
    args=parser.parse_args()
    source=args.source.expanduser().resolve()
    manifest=json.loads((ROOT/'manifests/screen_registry.json').read_text())
    imported=[]; errors=[]
    if source.is_file():
        with zipfile.ZipFile(source) as arc:
            if arc.testzip():
                raise RuntimeError('ZIP CRC check failed')
            members=set(arc.namelist())
            for screen in manifest['screens']:
                name=screen.get('archive_filename')
                if not name or name not in members:
                    errors.append('Missing ZIP file for screen '+screen['id']);continue
                data=arc.read(name)
                store(screen,name,data,imported,errors)
    elif source.is_dir():
        for screen in manifest['screens']:
            matches=[source/n for n in [screen.get('archive_filename'),screen.get('reference_filename')]
                     if n and (source/n).is_file()]
            if not matches:
                errors.append('Missing PNG for screen '+screen['id']);continue
            store(screen,matches[0].name,matches[0].read_bytes(),imported,errors)
    else:
        raise FileNotFoundError(source)
    (ROOT/'reports').mkdir(exist_ok=True)
    (ROOT/'reports/reference_import.json').write_text(json.dumps({'imported':imported,'errors':errors},indent=2)+'\n')
    print('Imported',len(imported),'/25 references')
    for err in errors:print('ERROR:',err)
    return 0 if not errors and len(imported)==25 else 1

def store(screen,filename,data,imported,errors):
    if data[:8]!=b'\x89PNG\r\n\x1a\n':
        errors.append('Not a PNG: '+filename);return
    if Image:
        with Image.open(io.BytesIO(data)) as p:p.verify()
    expected=screen.get('reference_asset_sha256')
    actual=hashlib.sha256(data).hexdigest()
    if expected and actual!=expected:
        errors.append('Checksum mismatch for '+filename);return
    target=ROOT/screen['expected_repository_path']
    target.parent.mkdir(parents=True,exist_ok=True)
    target.write_bytes(data)
    imported.append({'screen_id':screen['id'],'filename':filename,'path':screen['expected_repository_path'],'sha256':actual})

if __name__=='__main__':sys.exit(main())
