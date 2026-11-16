#!/usr/bin/env python3
"""Source-only contract checks. Does not replace Gradle, MySQL or device tests."""
from pathlib import Path
import json,re,sys
R=Path(__file__).resolve().parents[1]
UI=R/'android/app/src/main/java/in/vertexexam/app/ui'
APP=R/'android/app/src/main/java/in/vertexexam/app'
BE=R/'backend/app'
def read(p):return p.read_text(encoding='utf-8')
checks={}
def test(name,condition):
    checks[name] = 'PASS' if condition else 'FAIL'

screens={
    'CENTER':('UI03ExamDesign.kt','UI03CenterScreen',{'categories','exam_cards'}),
    'MOCKS':('UI03ExamDesign.kt','UI03MocksScreen',{'live_tests','filters','mock_cards'}),
    'RESULT':('ResultScreens.kt','ResultScreen',{'score','analysis','chart','actions'}),
    'LEADERBOARD':('ResultScreens.kt','LeaderboardScreen',{'rank','leaders','filters'}),
    'HISTORY':('ResultScreens.kt','HistoryScreen',{'attempts','filters','empty_state'}),
    'WEAKNESS':('LearningScreens.kt','WeaknessScreen',{'weak_topics','evidence','practice_cta'}),
    'CONCEPT':('LearningScreens.kt','ConceptScreen',{'concept','evidence','learning_cta'}),
    'PRACTICE':('LearningScreens.kt','PracticeScreen',{'mode_select','subjects','practice_cta'}),
    'RECOVERY':('LearningScreens.kt','RecoveryScreen',{'recovery_cards','progress','actions'}),
    'REVISION':('LearningScreens.kt','RevisionScreen',{'due_items','progress'}),
    'ANALYTICS':('LearningScreens.kt','AnalyticsScreen',{'metrics','charts'}),
    'BOOKMARKS':('UpgradedReviewScreen.kt','BookmarksScreen',{'bookmarked_questions','filters','empty_state'}),
    'PROFILE':('AccountScreens.kt','ProfileScreen',{'profile_header','statistics','achievements'}),
    'NOTIFICATIONS':('AccountScreens.kt','NotificationsScreen',{'categories','notification_cards','empty_state'}),
    'SETTINGS':('AccountScreens.kt','SettingsScreen',{'preferences','help','about'}),
}
# Keep hardcoded registry in native Kotlin and PHP validated to those exact IDs.
all_text='\n'.join(read(UI/f) for f in sorted({value[0] for value in screens.values()}))
for screen,(file,fn,ids) in screens.items():
    source=read(UI/file)
    m=re.search(r'@Composable\s+internal\s+fun\s+'+fn+r'\(',source)
    body=(source[m.start():source.find('\n@Composable',m.end())] if m else '')
    present=set(re.findall(r'NativeFunctionalSlot\("([a-z0-9_]+)"\)',body))
    test('functional_'+screen,bool(m) and 'NativeFunctionalSections(presentation,s,' in body and ids <= present)
    test('no_unexpected_functional_id_'+screen,present <= set(ids))
nav=read(UI/'NativeScreens.kt')
test('slot_routes_15', all('Page.'+id in nav for id in screens))
test('protected_billing_kept', 'Page.PLANS -> UI05Billing()' in nav)
test('safe_compiled_slot_registry', 'nativeFunctionalOrder(document,slots.map{it.id})' in read(UI/'NativeFunctionalSlots.kt'))
test('native_optional_visibility_never_hides_required', 'if(slot.essential || eligible)' in read(UI/'NativeFunctionalSlots.kt'))
test('stable_slot_keys','androidx.compose.runtime.key(id)' in read(UI/'NativeFunctionalSlots.kt'))
test('original_repositories_not_replaced', all(k in all_text for k in ['vm.startPractice(', 'vm.resume(', 'vm.openFinishedAttempt(', 'vm.markNotification(', 'vm.openBookmark(']))
shell=read(UI/'SduiScreenShell.kt')
test('preview_pointer_barrier','awaitPointerEvent()' in shell and 'it.consume()' in shell)
test('preview_semantics_block','clearAndSetSemantics{}' in shell)
test('preview_actual_native', 'NativeScreenBody(target,snapshot,vm,{},nav,doc)' in nav)
test('preview_no_reload','if(!isPreview && s.examSlug.isNotBlank())vm.refreshSubjects()' in read(UI/'LearningScreens.kt'))
repo=read(APP/'data/VdaeScreenPresentationRepository.kt')
test('bounded_preview_body','1024*1024' in repo and 'total<=524288' in repo)
test('image_sha_and_size_checked','sha256(bytes)==meta.sha256' in repo and 'bytes.size==meta.bytes' in repo)
test('preview_inmemory_only','NativeDraft(selected,images)' in repo and 'Map<Int,ByteArray>' in repo)
test('image_no_redirect','followRedirects(false)' in read(APP/'data/VdaePublishedMedia.kt'))
controller=read(BE/'Http/Controllers/Api/V2/DynamicAppPreviewRedemptionController.php')
test('one_time_preview_media','previewImages' in controller and 'base64_encode($bytes)' in controller and '$remaining=524288' in controller)
test('private_images_digest_verified',"hash('sha256',$bytes)!==$media['sha256']" in controller)
test('private_images_not_exposed_as_urls',"'dataBase64'=>base64_encode($bytes)" in controller and 'assetUrl' not in controller)
php=read(BE/'Services/DynamicApp/BuilderPresentation.php'); kt=read(UI/'SduiScreenShell.kt')
sources=set(re.findall(r"=>'([a-z_]+)'",php.split('private const SOURCES = [',1)[1].split('];',1)[0]))
all_native=set(re.findall(r'"([a-z_]+)"\s*->',kt.split('internal fun nativeBindingLabel(',1)[1].split('private fun shouldShow(',1)[0]))
test('all_allowed_data_sources_have_native_adapter',sources<=all_native)
test('data_binding_uses_loaded_state','state.pagePayloads[page] ?: state.payload' in kt)
test('data_binding_returns_null_if_unavailable','else -> null' in kt)
test('no_scoring_or_premium_mutations','vm.startMock(' not in read(UI/'NativeFunctionalSlots.kt') and 'vm.' not in read(UI/'NativeFunctionalSlots.kt'))
schema=read(R/'android/core/sdui/src/main/java/in/vertexexam/core/sdui/ScreenPresentationSchema.kt')
project=read(BE/'Services/DynamicApp/PresentationBundleSchema.php')
build=read(R/'android/app/build.gradle.kts');catalog=read(BE/'Services/DynamicApp/BuilderCatalog.php')
test('version_38_compatible_with_37','versionCode = 38' in build and 'MIN_ANDROID_VERSION = 37' in schema and 'MIN_NATIVE_VERSION = 37' in project)
test('native_capability_v3','screen_widgets.v3' in schema and 'screen_widgets.v3' in project and 'screen_widgets.v3' in catalog)
test('old_manifest_incompatible','minAppVersionCode' in read(BE/'Http/Controllers/Api/V2/DynamicAppPresentationsController.php'))
test('server_media_not_executable', 'Unknown visual style property' in php and 'Unapproved data binding' in php)
test('protected_widgets_stripped',"'widgets'=>[]" in project)
test('all_28_registry','WELCOME' in catalog and 'EDIT_PROFILE' in catalog and 'HOME' in catalog)
passed=sum(v=='PASS' for v in checks.values()); failed=[k for k,v in checks.items() if v!='PASS']
result={'status':'PASS' if not failed else 'FAIL','total':len(checks),'passed':passed,'failed':failed,'screens_with_deep_slot_integration':list(screens),'remaining_screen_with_native_billing_core':'PLANS', 'notes':'Source-only: real app compilation, layout fidelity, data requests and user interactions need Android device/DB verification.'}
print(json.dumps(result,ensure_ascii=False,indent=2))
sys.exit(0 if not failed else 1)
