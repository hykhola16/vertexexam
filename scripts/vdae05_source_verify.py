#!/usr/bin/env python3
"""Source-only SDUI-05 contract check; NEVER substitutes for Android builds, PHPUnit or devices."""
from pathlib import Path
import json,re,sys
R=Path(__file__).resolve().parents[1]
checks={}
def chk(name, truth):checks[name]='PASS' if bool(truth) else 'FAIL'
def text(path):return (R/path).read_text(encoding='utf-8')
repo=text('android/app/src/main/java/in/vertexexam/app/data/VdaeRemoteRepository.kt')
contract=text('android/app/src/main/java/in/vertexexam/app/data/VdaeReleaseContract.kt')
host=text('android/app/src/main/java/in/vertexexam/app/ui/SduiHomeHost.kt')
worker=text('android/app/src/main/java/in/vertexexam/app/data/VdaeRefreshWorker.kt')
application=text('android/app/src/main/java/in/vertexexam/app/VertexApplication.kt')
gradle=text('android/app/build.gradle.kts')
admin=text('backend/public/assets/app-builder-admin.js')
html=text('backend/public/app-builder-admin.html')
api=text('backend/routes/api.php')
preview=text('backend/app/Http/Controllers/Api/V2/DynamicAppPreviewRedemptionController.php')
issue=text('backend/app/Http/Controllers/Api/V1/Admin/DynamicAppPreviewIssueController.php')
chk('source_exists',all((R/path).is_file() for path in [
 'android/app/src/main/java/in/vertexexam/app/data/VdaeRemoteRepository.kt',
 'android/app/src/main/java/in/vertexexam/app/data/VdaeReleaseContract.kt',
 'android/app/src/main/java/in/vertexexam/app/ui/VdaeHomeViewModel.kt',
 'backend/app/Http/Controllers/Api/V1/Admin/DynamicAppPreviewIssueController.php',
 'backend/app/Http/Controllers/Api/V2/DynamicAppPreviewRedemptionController.php']))
chk('release_opt_in_off_by_default','(project.findProperty("vertexSduiRemoteHome") as? String) == "true"' in gradle)
chk('release_build_config_flag','buildConfigField("boolean", "VDAE_REMOTE_HOME"' in gradle)
chk('bundle_fallback','HomeScreen(s, vm, go)' in host)
chk('home_only_native','SduiSchema.parse(raw, "HOME"' in repo and '"screenId") == "HOME"' in contract)
chk('hostname_fixed','BuildConfig.API_BASE_URL.toHttpUrl()' in repo and '.encodedPath("/api/v2/app/")' in repo)
chk('no_external_server_url_follow','followRedirects(false)' in repo and 'followSslRedirects(false)' in repo)
chk('no_student_bearer_header_in_sync','Bearer' not in repo and 'Authorization' not in repo)
chk('backend_approved_path','/api/v2/app/screens/HOME?release=$version' in contract)
chk('manifest_sha_checks','sha256(raw) == offer.sha' in contract or 'sha256(raw) == offer.sha' in contract)
chk('manifest_document_revision_match','parsed.revision == offer.version' in contract)
chk('capability_compatibility','supported.containsAll(caps)' in contract)
chk('app_version_compatibility','min in 1..appCode' in contract)
chk('immutable_same_revision_sha','local.version == version && local.sha != digest' in repo)
chk('cache_uses_atomic_file','AtomicFile(' in repo and 'file.finishWrite(stream)' in repo)
chk('offline_previous_snapshot','read(current) ?: read(previous)' in repo)
chk('offline_server_disable_gate','server_disabled' in repo)
chk('network_payload_size_limits','limitedBytes(response, MAX_MANIFEST_BYTES)' in repo and 'MAX_SCREEN_BYTES' in repo)
chk('foreground_resume_sync','Event.ON_RESUME' in host and 'host.onResume()' in host)
chk('background_workmanager_enabled','PeriodicWorkRequestBuilder<VdaeRefreshWorker>' in application)
chk('background_off_cancels','cancelUniqueWork("vdae_public_home_sync")' in application)
chk('preview_debug_only','check(BuildConfig.DEBUG)' in repo and 'if (BuildConfig.DEBUG && showPreviewDialog)' in host)
chk('preview_single_use_transaction','lockForUpdate()' in preview and "'consumed_at' => now()" in preview)
chk('preview_secure_entropy','bin2hex(random_bytes(16))' in issue)
chk('preview_10minute_ttl','addMinutes(10)' in issue)
chk('preview_only_saved_approved_screens','save_home_draft_first' in issue and 'save_screen_draft_first' in issue and 'PresentationBundleSchema::publishable($screen)' in issue)
chk('preview_no_cache','private, no-store' in preview and 'private, no-store' in issue)
chk('preview_admin_permission',"'preview/issue'" in api and "permission:dynamic_app.manage" in api)
chk('preview_code_post_only',"Route::post('preview/redeem'" in api and 'post(json.toString()' in repo)
chk('preview_native_actions_inert','if (draft == null)' in host and 'preview only' in host)
chk('preview_form_admin','id="preview-code-dialog"' in html and "api('preview/issue','POST'" in admin)
chk('admin_diagnostics',"Route::get('diagnostics'" in api and 'clientTelemetry' in text('backend/app/Http/Controllers/Api/V1/Admin/DynamicAppController.php'))
chk('preview_migration',(R/'backend/database/migrations/2026_11_12_000007_create_dynamic_app_preview_tickets.php').is_file())
chk('tests_added',(R/'backend/tests/Feature/DynamicAppPart05PreviewTest.php').exists() and
 (R/'android/app/src/test/java/in/vertexexam/app/data/VdaeReleaseContractTest.kt').exists())
result={'status':'PASS' if all(v=='PASS' for v in checks.values()) else 'FAIL',
        'total':len(checks),'passed':list(checks.values()).count('PASS'),'failed':[k for k,v in checks.items() if v!='PASS'],
        'checks':checks,'testing_scope':'Source contract ONLY. No claim of Gradle, Laravel PHPUnit, MySQL or Android device execution.'}
print(json.dumps(result,indent=2,ensure_ascii=False))
sys.exit(0 if result['status']=='PASS' else 1)
