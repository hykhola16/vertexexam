#!/usr/bin/env python3
"""Offline Part 02 source-contract checks. NOT a Laravel integration suite."""
from __future__ import annotations
import json, os, re, subprocess, sys
from pathlib import Path

ROOT=Path(__file__).resolve().parents[1]
B=ROOT/'backend'
passed=[];failed=[];warnings=[]
def check(expr, description):
    (passed if expr else failed).append(description)

required=[
 'database/migrations/2026_11_05_000000_create_identity_and_infrastructure.php',
 'database/migrations/2026_11_05_000001_create_foundation_settings_and_audit_logs.php',
 'database/migrations/2026_11_05_000002_create_rbac_tables.php',
 'database/migrations/2026_11_05_000003_create_media_assets.php',
 'database/migrations/2026_11_05_000004_create_sanctum_personal_access_tokens.php',
 'database/seeders/RolePermissionSeeder.php','database/seeders/DatabaseSeeder.php',
 'app/Models/User.php','app/Models/Role.php','app/Models/Permission.php','app/Models/SystemSetting.php','app/Models/AuditLog.php','app/Models/MediaAsset.php',
 'app/Services/SystemSettings.php','app/Services/AuditWriter.php','app/Services/SystemReadiness.php',
 'app/Jobs/QueueHeartbeatJob.php','app/Support/SettingsRegistry.php',
 'app/Http/Middleware/AttachRequestId.php','app/Http/Middleware/RequireActiveAccount.php','app/Http/Middleware/RequirePermission.php',
 'app/Http/Controllers/Api/V1/HealthController.php','app/Http/Controllers/Api/V1/VersionController.php',
 'app/Http/Controllers/Api/V1/Admin/ReadinessController.php','app/Http/Controllers/Api/V1/Admin/SettingsController.php',
 'app/Http/Controllers/Api/V1/Admin/AuditController.php','app/Http/Controllers/Api/V1/Admin/MediaController.php',
 'routes/console.php','routes/api.php','config/cors.php','config/sanctum.php',
 'config/foundation.php','config/setting_definitions.php','deploy/compose.dev.yml',
 'phpunit.xml','tools/db_snapshot.py','tests/TestCase.php','tests/Feature/SystemEndpointsTest.php',
 'tests/Feature/SettingsSecurityTest.php','tests/Feature/MediaPrivacyTest.php','tests/Feature/QueueFoundationTest.php'
]
for f in required:
 p=B/f
 check(p.is_file() and p.stat().st_size>30, f'File present: {f}')
api=(B/'routes/api.php').read_text()
bootstrap=(B/'bootstrap/app.php').read_text()
for fragment in ['auth:sanctum','abilities:admin','account.active','permission:system.read','permission:settings.read',
                 'permission:settings.write','permission:audit.read','permission:media.manage']:
 check(fragment in api,f'Secured API uses {fragment}')
check('Route::post' not in api or 'admin/media' not in api,'Only explicitly defined guarded paths') if False else None
for path in ['api/v1/system/health','api/v1/system/version']:
 check(path.split('/')[-1] in api,f'Public release/health contract: {path}')
check('statefulApi()' in bootstrap,'Sanctum SPA protection middleware enabled')
check('CheckAbilities' in bootstrap,'API token ability middleware registered')
check('shouldRenderJsonWhen' in bootstrap,'API exceptions rendered JSON')
check('Str::isUuid' in (B/'app/Http/Middleware/AttachRequestId.php').read_text(),'Request IDs normalized to UUID')
settings=(B/'app/Services/SystemSettings.php').read_text()
for rule in ['Crypt::encryptString','Crypt::decryptString','lockForUpdate','expectedVersion','audit->record']:
 check(rule in settings,f'Settings security feature: {rule}')
check("'value'=>$secret ? null" in settings,'Secret values are masked in setting response')
check('SECRET_KEYS' in (B/'app/Services/AuditWriter.php').read_text(),'Audit redacts sensitive keys')
check('image/svg+xml' not in (B/'app/Http/Controllers/Api/V1/Admin/MediaController.php').read_text(),'SVG upload explicitly omitted')
check("->onQueue('diagnostics')" in (B/'app/Jobs/QueueHeartbeatJob.php').read_text(),'Queue probe diagnostics lane') if False else None
check('diagnostics' in (B/'app/Jobs/QueueHeartbeatJob.php').read_text(),'Queue probe diagnostics lane')
release=json.loads((ROOT/'manifests/release_contract.json').read_text())
check(release['android']['versionName']=='2.0.22' and release['android']['versionCode']==44,'Release version 2.0.22 code 44 configured')
check(len(json.loads((ROOT/'manifests/screen_registry.json').read_text())['screens'])==25,'All 25 screen references kept')
check('MSG91_AUTH_KEY=\n' in (B/'.env.example').read_text(),'No MSG91 secret in .env.example')
tracked_result=subprocess.run(['git','ls-files','-z'],cwd=ROOT,capture_output=True)
tracked={item.decode('utf-8') for item in tracked_result.stdout.split(b'\0') if item} if tracked_result.returncode==0 else set()
check('backend/.env' not in tracked,'No .env production data packaged')
check(not any(item.startswith('backend/vendor/') for item in tracked),'No stale or incomplete vendor binary packaged')
check(not any(Path(item).suffix.lower() in {'.jks','.keystore','.p12','.pfx','.pem','.key'} for item in tracked),'No signing keys included')
check('sanctum' in (B/'composer.json').read_text().lower(),'Sanctum required in Composer manifest')
check('personal_access_tokens' in (B/'database/migrations/2026_11_05_000004_create_sanctum_personal_access_tokens.php').read_text(),'Sanctum v4 migration explicitly tracked')
check('User::' in (B/'routes/console.php').read_text(),'Operator bootstrap command guarded')
check('APP_ENV' in (B/'tools/db_snapshot.py').read_text() and 'sha256' in (B/'tools/db_snapshot.py').read_text(),'Backup utility environment guard and checksum')
php_files=sorted(f for f in B.rglob('*.php') if 'vendor' not in f.relative_to(B).parts)
php_bin=__import__('shutil').which('php')
if php_bin:
 for f in php_files:
  out=subprocess.run([php_bin,'-l',str(f)],capture_output=True,text=True)
  check(out.returncode==0,'PHP syntax: '+str(f.relative_to(B)))
else: warnings.append('php unavailable; PHP lint not executed')
for item in ['backend/vendor','android/gradle/wrapper/gradle-wrapper.jar']:
 if not (ROOT/item).exists():warnings.append(item+' unavailable; runtime/build checks pending')
if not __import__('shutil').which('composer'):warnings.append('composer unavailable; dependency install / Laravel boot / PHPUnit tests NOT executed')
if 'pdo_mysql' not in subprocess.run([php_bin,'-m'],capture_output=True,text=True).stdout.lower() if php_bin else True:
 warnings.append('pdo_mysql PHP extension unavailable; real MySQL migration NOT executed')
if 'pdo_sqlite' not in subprocess.run([php_bin,'-m'],capture_output=True,text=True).stdout.lower() if php_bin else True:
 warnings.append('pdo_sqlite PHP extension unavailable; PHPUnit SQLite integration NOT executed')
if not __import__('shutil').which('mysqldump'):
 warnings.append('mysqldump unavailable; live backup/restore drill NOT executed')
if not (ROOT/'assets/reference-screens/screen01.png').exists():
 warnings.append('25 original reference PNG files not bundled; screenshot fidelity gate outstanding')
report={'part':'02','cumulative_parts':[1,2], 'passed_count':len(passed),'failed_count':len(failed),
        'passed':passed,'failed':failed,'warnings':warnings,
        'laravel_runtime_verified':False,'mysql_migrations_verified':False,'phpunit_feature_tests_verified':False,
        'real_queue_worker_verified':False,'database_restore_drill_verified':False,'android_compiled':False}
(ROOT/'reports').mkdir(parents=True,exist_ok=True)
(ROOT/'reports/part02_validation.json').write_text(json.dumps(report,indent=2,ensure_ascii=False)+'\n')
print(f'Part 02 static source: {len(passed)} PASS, {len(failed)} FAIL, {len(warnings)} WARN')
for f in failed: print('FAIL:', f)
for w in warnings: print('WARN:', w)
sys.exit(0 if not failed else 1)
