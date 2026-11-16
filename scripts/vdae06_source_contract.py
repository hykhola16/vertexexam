#!/usr/bin/env python3
"""SDUI-06B V4 cross-layer static checks. Not an Android compile or live backend test."""
import re,json,sys
from pathlib import Path
root=Path(__file__).resolve().parents[1]
kt=(root/'android/core/sdui/src/main/java/in/vertexexam/core/sdui/ScreenPresentationSchema.kt').read_text()
impl=(root/'android/app/src/main/java/in/vertexexam/app/ui/SduiScreenShell.kt').read_text()
native=(root/'android/app/src/main/java/in/vertexexam/app/ui/NativeScreens.kt').read_text()
api=(root/'backend/routes/api.php').read_text()
projector=(root/'backend/app/Services/DynamicApp/PresentationBundleSchema.php').read_text()
repository=(root/'android/app/src/main/java/in/vertexexam/app/data/VdaeScreenPresentationRepository.kt').read_text()
media=(root/'android/app/src/main/java/in/vertexexam/app/data/VdaePublishedMedia.kt').read_text()
public=(root/'backend/app/Http/Controllers/Api/V2/DynamicAppPresentationsController.php').read_text()
issue=(root/'backend/app/Http/Controllers/Api/V1/Admin/DynamicAppPreviewIssueController.php').read_text()
result=[]
def check(label,good):result.append({'check':label,'pass':bool(good)})
registry=json.loads((root/'docs/vdae/sdui06_route_fixture.json').read_text())
full={x['id']:set(x['widgets']) for x in registry if x['id']!='HOME' and x['mode']!='native' and x['id']!='INSTRUCTIONS'}
protected={x['id'] for x in registry if x['id']!='HOME' and x['id'] not in full}
parsed={name:set(re.findall(r'"([a-z_]+)"',raw)) for name,raw in re.findall(r'^\s*"([A-Z_]+)" to setOf\(([^\n]*)\)',kt,re.M)}
check('28_screen_registry',len(registry)==28)
check('16_native_widget_schemas',len(full)==16 and parsed==full)
check('11_protected_native_schemas',len(protected)==11 and all('"'+x+'"' in kt for x in protected))
check('v4_php_schema',"public const SCHEMA = 4" in projector and 'MIN_NATIVE_VERSION = 37' in projector)
check('v4_kotlin_schema','MIN_ANDROID_VERSION = 37' in kt and 'screen_widgets.v3' in kt)
check('v4_gradle_code','versionCode = 38' in (root/'android/app/build.gradle.kts').read_text())
check('homescreen_kept','Page.HOME -> SduiHomeHost(s,vm,go)' in native)
check('native_content_preserved','NativeScreenBody(page,s,vm,go,nav)' in native and 'content()' in impl)
check('protected_theme_safe','SduiProtectedTheme' in impl and 'mode!="protected"' in impl)
check('saved_order_used','cards.forEach { w ->' in impl)
check('responsive_mode','maxWidth>=600.dp' in impl)
check('real_native_binding','nativeBindingLabel(' in impl and 'premiumAccess' in impl)
check('no_remote_data_source_urls','sources[wid]' in kt and 'private const SOURCES' in (root/'backend/app/Services/DynamicApp/BuilderPresentation.php').read_text())
check('bounded_asset_sha','MAX_BYTES' in kt and 'shaRegex' in kt and 'VdaeRemoteRepository.sha256(data)' in media)
check('asset_server_published_only','referenced' in public and 'app_builder_media' in public and 'hash_file' in public)
check('media_asset_route','presentations/assets/{asset}/{sha}' in api)
check('no_user_token_in_assets','Authorization' not in media)
check('immutable_bundle_sync','AtomicFile' in repository and 'local.doc.version>version' in repository)
check('nonhome_draft_preview_saved_only','save_screen_draft_first' in issue and 'PresentationBundleSchema::project' in issue)
check('one_time_code_still_consumed','consumed_at' in (root/'backend/app/Http/Controllers/Api/V2/DynamicAppPreviewRedemptionController.php').read_text())
check('preview_debug_only','BuildConfig.DEBUG' in (root/'android/app/src/main/java/in/vertexexam/app/ui/NativeScreens.kt').read_text())
check('builder_public_assets_match',(root/'web/assets/app-builder-admin.js').read_bytes()==(root/'backend/public/assets/app-builder-admin.js').read_bytes())
check('public_endpoint_no_draft','app_builder_drafts' not in public)
check('sha_and_version_manifest','sha256' in public and 'releaseVersion' in public)
check('deny_arbitrary_actions','onClick' not in projector and 'eval(' not in impl)
summary={'status':'PASS' if all(x['pass'] for x in result) else 'FAIL','checks':len(result),
    'passed':sum(x['pass'] for x in result),'failed':[x['check'] for x in result if not x['pass']]}
print(json.dumps(summary,indent=2));sys.exit(0 if summary['status']=='PASS' else 1)
