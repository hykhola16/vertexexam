#!/usr/bin/env python3
"""Local install/upgrade only; backup all changed files; never git push, migrate or deploy."""
from pathlib import Path
import argparse, shutil, datetime, sys
p=argparse.ArgumentParser();p.add_argument('repo',type=Path);p.add_argument('--apply',action='store_true');p.add_argument('--upgrade',action='store_true');a=p.parse_args();root=a.repo.resolve();src=Path(__file__).resolve().parent/'backend';b=root/'backend';routes=b/'routes/api.php';console=b/'routes/console.php'
if not all(x.exists() for x in [b/'composer.json',routes,console]):raise SystemExit('Not expected VertexExam repository')
files={'config.php':b/'config/vertex_connect.php','migration.php':b/'database/migrations/2026_11_24_235901_create_vertex_connect_tables.php','routes.php':b/'routes/vertex-connect.php','admin.html':b/'routes/vertex-connect-admin.html','sync.php':b/'routes/vertex-connect-sync.php','sync_migration.php':b/'database/migrations/2026_11_25_000001_expand_vertex_connect_settings.php','reliability.php':b/'routes/vertex-connect-reliability.php','reliability_migration.php':b/'database/migrations/2026_11_25_000002_vertex_connect_reliability.php','console.php':b/'routes/vertex-connect-console.php','operators_migration.php':b/'database/migrations/2026_11_25_000003_vertex_connect_operators.php'}
files.update({'notifications.php':b/'routes/vertex-connect-notifications.php','notifications_migration.php':b/'database/migrations/2026_11_25_000004_vertex_connect_notifications.php'})
changes={};
for name,dest in files.items():
 data=(src/name).read_bytes()
 if dest.exists() and dest.read_bytes()!=data:
  if 'migration' in name:raise SystemExit(f'Existing migration differs; refusing to overwrite: {dest}')
  if not a.upgrade:raise SystemExit(f'Conflict: {dest}; review and use --upgrade')
 if not dest.exists() or dest.read_bytes()!=data:changes[dest]=data
for target,entry in [(routes,"require __DIR__.'/vertex-connect.php';"),(console,"require __DIR__.'/vertex-connect-console.php';")]:
 old=target.read_text(encoding='utf8')
 if entry not in old:
  if old.rstrip().endswith('?>'):raise SystemExit('Manual include required; file ends with PHP closing tag')
  changes[target]=(old+'\n// Vertex Connect isolated module\n'+entry+'\n').encode()
for dest in changes:print(dest.relative_to(root))
if not a.apply:raise SystemExit('Dry run only. Add --apply after review.')
backup=root.parent/('vertex-connect-backup-'+datetime.datetime.now().strftime('%Y%m%d-%H%M%S-%f'))
for dest in changes:
 if dest.exists():
  saved=backup/dest.relative_to(root);saved.parent.mkdir(parents=True,exist_ok=True);shutil.copy2(dest,saved)
for dest,data in changes.items():
 dest.parent.mkdir(parents=True,exist_ok=True);tmp=dest.with_name(dest.name+'.vc-tmp');tmp.write_bytes(data);tmp.replace(dest)
print('Local installation complete. Backups (if changed):',backup)
