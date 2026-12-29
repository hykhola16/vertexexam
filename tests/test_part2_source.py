import importlib.util
import json
import os
from pathlib import Path
import tempfile
import unittest
from unittest.mock import patch
import gzip
import hashlib

ROOT=Path(__file__).resolve().parents[1]
SPEC=importlib.util.spec_from_file_location('db_snapshot',ROOT/'backend/tools/db_snapshot.py')
db=importlib.util.module_from_spec(SPEC)
SPEC.loader.exec_module(db)

class Part02SourceTests(unittest.TestCase):
    def test_personal_access_tokens_migration(self):
        s=(ROOT/'backend/database/migrations/2026_11_05_000004_create_sanctum_personal_access_tokens.php').read_text()
        self.assertIn("Schema::create('personal_access_tokens'", s)
        self.assertIn("$table->morphs('tokenable')", s)
        self.assertIn("$table->string('token', 64)->unique()", s)
    def test_live_otp_route_not_faked(self):
        s=(ROOT/'backend/routes/api.php').read_text()
        self.assertNotIn("'auth/register'",s)
        self.assertIn("'auth:sanctum'",s)
        self.assertIn("'abilities:admin'",s)
    def test_backup_refuses_production(self):
        with patch.dict(os.environ,{'APP_ENV':'production','DB_DATABASE':'vertexexam_v2','DB_USERNAME':'u','DB_PASSWORD':'p'}):
            with self.assertRaisesRegex(RuntimeError,'production'):
                db.get_db()
    def test_backup_client_file_escapes_quotes_and_backslashes(self):
        self.assertEqual(db.cnf_escape('a"b\\c'), 'a\\"b\\\\c')
        with self.assertRaises(ValueError):
            db.cnf_escape('bad\nvalue')
    def test_backup_manifest_and_integrity(self):
        with tempfile.TemporaryDirectory() as folder:
            p=Path(folder)/'demo.sql.gz'
            with gzip.open(p,'wb') as out:out.write(b'CREATE TABLE test (id int);')
            manifest={'file':p.name,'database':'test','sha256':hashlib.sha256(p.read_bytes()).hexdigest()}
            Path(str(p)+'.json').write_text(json.dumps(manifest))
            self.assertEqual(db.verify(p)['database'],'test')
            p.write_bytes(p.read_bytes()+b'changed')
            with self.assertRaisesRegex(RuntimeError,'checksum'):
                db.verify(p)
    def test_release_and_screens_unchanged(self):
        c=json.loads((ROOT/'manifests/release_contract.json').read_text())
        self.assertEqual(c['android']['versionName'],'2.0.22')
        self.assertEqual(c['android']['versionCode'],44)
        self.assertEqual(len(json.loads((ROOT/'manifests/screen_registry.json').read_text(encoding='utf-8'))['screens']),25)

if __name__=='__main__': unittest.main()
