#!/usr/bin/env python3
"""Explicit local/staging MySQL backup, integrity check, and guarded restore.

This is NOT a production backup service: production needs encrypted managed backups,
retention, restore approval, access controls and offsite replication.
Dependencies: mysql and mysqldump client tools, env-exported DB_* settings.
No passwords in CLI arguments, ZIP package, logs or command output.
"""
from __future__ import annotations

import argparse
import gzip
import hashlib
import json
import os
import re
import shutil
import subprocess
import sys
import tempfile
from datetime import datetime, timezone
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
BACKUP_DIR = ROOT / 'storage' / 'app' / 'private' / 'backups'


def get_db():
    env = os.environ
    if env.get('APP_ENV', 'production').lower() not in {'local', 'testing', 'staging'}:
        raise RuntimeError('Refusing local plaintext database snapshots in production. Use encrypted managed backups.')
    db = env.get('DB_DATABASE', '').strip()
    if not re.fullmatch(r'[A-Za-z0-9_]{1,64}', db):
        raise RuntimeError('Set a safe DB_DATABASE identifier with DB_* environment variables.')
    if not env.get('DB_USERNAME') or not env.get('DB_PASSWORD'):
        raise RuntimeError('DB_USERNAME/DB_PASSWORD are required from the environment; never in CLI args.')
    return {
        'host': env.get('DB_HOST', '127.0.0.1'),
        'port': str(env.get('DB_PORT', '3306')),
        'database': db,
        'user': env['DB_USERNAME'],
        'password': env['DB_PASSWORD'],
    }


def cnf_escape(s: str) -> str:
    if '\n' in s or '\r' in s or '\x00' in s:
        raise ValueError('Control characters are not supported in MySQL connection details.')
    return s.replace('\\', '\\\\').replace('"', '\\"')


def temporary_defaults(db):
    td = tempfile.TemporaryDirectory(prefix='vertexexam-mysql-')
    path = Path(td.name) / 'client.cnf'
    text = '[client]\n' + '\n'.join(f'{k}="{cnf_escape(db[k])}"' for k in ('host','port','user','password')) + '\n'
    path.write_text(text)
    path.chmod(0o600)
    return td, path


def ensure_tool(name):
    tool = shutil.which(name)
    if not tool:
        raise RuntimeError(f'Required client binary not found: {name}')
    return tool


def sha256(path):
    h = hashlib.sha256()
    with open(path, 'rb') as src:
        for data in iter(lambda: src.read(256 * 1024), b''):
            h.update(data)
    return h.hexdigest()


def backup(db):
    exe = ensure_tool('mysqldump')
    BACKUP_DIR.mkdir(parents=True, exist_ok=True)
    BACKUP_DIR.chmod(0o700)
    stamp = datetime.now(timezone.utc).strftime('%Y%m%dT%H%M%SZ')
    output = BACKUP_DIR / f'{db["database"]}-{stamp}.sql.gz'
    tmp = BACKUP_DIR / (output.name + '.partial')
    td, cnf = temporary_defaults(db)
    try:
        args = [exe, f'--defaults-extra-file={cnf}', '--single-transaction', '--quick', '--set-charset',
                '--no-tablespaces', '--routines', '--triggers', '--events', '--databases', db['database']]
        with open(tmp, 'wb') as raw:
            os.chmod(tmp, 0o600)
            with gzip.GzipFile(filename='', mode='wb', fileobj=raw, mtime=0) as zipped:
                proc = subprocess.Popen(args, stdout=subprocess.PIPE, stderr=subprocess.PIPE)
                assert proc.stdout
                while buf := proc.stdout.read(262144):
                    zipped.write(buf)
                assert proc.stderr
                stderr = proc.stderr.read().decode('utf-8', 'replace')
                code = proc.wait()
                if code:
                    raise RuntimeError(f'mysqldump failed (exit {code}). Check local DB connectivity. {stderr[:300]}')
        os.replace(tmp, output)
        manifest = {'file': output.name, 'sha256': sha256(output), 'created_utc': stamp,
                    'database': db['database'], 'encrypted': False, 'scope': 'local-staging-only'}
        manifest_path = Path(str(output) + '.json')
        manifest_path.write_text(json.dumps(manifest, indent=2) + '\n')
        manifest_path.chmod(0o600)
        return output
    finally:
        tmp.unlink(missing_ok=True)
        td.cleanup()


def verify(path):
    manifest_file = Path(str(path) + '.json')
    manifest = json.loads(manifest_file.read_text())
    if Path(manifest.get('file','')).name != path.name or manifest['sha256'] != sha256(path):
        raise RuntimeError('Backup checksum/name mismatch.')
    with gzip.open(path, 'rb') as zipped:
        while zipped.read(262144):
            pass
    return manifest


def restore(db, path, confirm):
    if confirm != f'RESTORE {db["database"]}':
        raise RuntimeError(f'Explicit confirmation required: --confirm "RESTORE {db["database"]}"')
    manifest = verify(path)
    if manifest['database'] != db['database']:
        raise RuntimeError('Backup database does not match target database.')
    exe = ensure_tool('mysql')
    td, cnf = temporary_defaults(db)
    try:
        proc = subprocess.Popen([exe, f'--defaults-extra-file={cnf}'], stdin=subprocess.PIPE, stderr=subprocess.PIPE)
        assert proc.stdin
        try:
            with gzip.open(path, 'rb') as zipped:
                while chunk := zipped.read(262144):
                    proc.stdin.write(chunk)
        finally:
            proc.stdin.close()
        assert proc.stderr
        stderr = proc.stderr.read().decode('utf-8', 'replace')
        code = proc.wait()
        if code:
            raise RuntimeError(f'MySQL restore failed (exit {code}). {stderr[:300]}')
    finally:
        td.cleanup()


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('action', choices=['backup', 'verify', 'restore'])
    parser.add_argument('--file', type=Path)
    parser.add_argument('--confirm', default='')
    args = parser.parse_args()
    try:
        if args.action == 'verify':
            if not args.file:
                parser.error('--file is required for verify')
            print('Verified:', verify(args.file)['file'])
            return
        db = get_db()
        if args.action == 'backup':
            print('Created local/staging backup:', backup(db))
        else:
            if not args.file:
                parser.error('--file is required for restore')
            restore(db, args.file, args.confirm)
            print('Restore completed. Check application data and migration state.')
    except (ValueError, OSError, RuntimeError, KeyError) as exc:
        print('ERROR:', exc, file=sys.stderr)
        sys.exit(1)

if __name__ == '__main__':
    main()
