#!/usr/bin/env python3
"""Source-only checks. This is NOT a substitute for Laravel/MySQL/Android E2E."""
from __future__ import annotations
import hashlib, json, re, sys
from pathlib import Path

root = Path(__file__).resolve().parent.parent
backend = root / 'backend'
read = lambda path: (root / path).read_text(encoding='utf-8')
checks = {}
def test(name, predicate):
    try:
        assert predicate(), name
        checks[name] = 'PASS'
    except Exception as error:
        checks[name] = 'FAIL: ' + str(error)

def contains(files):
    return all((root / filename).is_file() for filename in files)

def framework_guards():
    src = read('backend/routes/api.php')
    start = src.index("Route::prefix('admin')")
    return "'auth:sanctum','abilities:admin','account.active','throttle:admin-api'" in src[start:start+150]

fixture = (backend / 'resources/vdae/home_default.json').read_bytes()
android = (root / 'android/app/src/main/assets/vdae/home_pilot.json').read_bytes()
test('default_home_matches_native_pilot', lambda: fixture == android)
test('backend_module_files', lambda: contains([
    'backend/app/Services/DynamicApp/ScreenSchema.php',
    'backend/app/Services/DynamicApp/ReleaseManager.php',
    'backend/app/Http/Controllers/Api/V1/Admin/DynamicAppController.php',
    'backend/app/Http/Controllers/Api/V2/DynamicAppPublicController.php',
    'backend/tests/Feature/DynamicAppPart03Test.php',
    'backend/database/migrations/2026_11_12_000003_create_dynamic_app_releases.php',
    'backend/tools/vdae_schema_smoke.php',
    'docs/vdae/SDUI03_LARAVEL_BACKEND_API_CONTRACT.md',
]))
test('admin_auth_and_token_scope', framework_guards)
test('admin_permissions', lambda: all(value in read('backend/routes/api.php') for value in [
    "permission:dynamic_app.read", "permission:dynamic_app.manage", "permission:dynamic_app.publish",]))
test('roles_support_distinct_publish_permission', lambda: all(value in read('backend/database/seeders/RolePermissionSeeder.php') for value in [
    "'dynamic_app.read'", "'dynamic_app.manage'", "'dynamic_app.publish'",]))
test('public_v2_routes', lambda: all(value in read('backend/routes/api.php') for value in [
    "Route::prefix('v2/app')", "Route::get('bootstrap'", "Route::get('manifest'", "Route::get('screens/{screen}'",]))
test('no_release_app_sync_enabled_early', lambda: all(value in read('android/app/src/main/java/in/vertexexam/app/ui/SduiHomeHost.kt') for value in [
    'BuildConfig.DEBUG', 'home_pilot.json',]))
test('checksum_and_immediate_active_version_checks', lambda: all(value in read('backend/app/Http/Controllers/Api/V2/DynamicAppPublicController.php') for value in [
    "hash('sha256'", "'release_changed'", "'incompatible_renderer'", "'X-VDAE-SHA256'",]))
test('db_lock_and_new_rollback_snapshot', lambda: all(value in read('backend/app/Services/DynamicApp/ReleaseManager.php') for value in [
    'lockForUpdate()', "'restored_from_release_id'", '$expectedLiveVersion + 1',]))
test('no_dynamic_executables', lambda: all(value in read('backend/app/Services/DynamicApp/ScreenSchema.php') for value in [
    "case 'exam_card':", "'navigate'", 'self::ROUTES', "case 'native_slot':",]))
test('native_required_slots', lambda: all(value in read('backend/app/Services/DynamicApp/ScreenSchema.php') for value in [
    "'home_exam_picker'", "'home_active_mocks'",]))
test('positive_and_negative_feature_tests_present', lambda: len(re.findall(r'public function test_', read('backend/tests/Feature/DynamicAppPart03Test.php'))) >= 5)
results = {'status': 'STATIC_PASS' if all(value=='PASS' for value in checks.values()) else 'STATIC_FAIL',
           'checks':checks, 'android_fixture_sha256':hashlib.sha256(android).hexdigest(),
           'limits':'Source-only; Laravel PHPUnit and DB migrations require vendor + staging DB.'}
print(json.dumps(results, indent=2, ensure_ascii=False))
sys.exit(0 if results['status']=='STATIC_PASS' else 1)
