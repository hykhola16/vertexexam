#!/usr/bin/env python3
"""SDUI-07 invariant checks against actual source. No Android build / DB claims."""
from pathlib import Path
import json,re,subprocess,sys
r=Path(__file__).resolve().parents[1]
a=r/'android/app/src/main/java/in/vertexexam/app'
b=r/'backend/app'
def content(path): return path.read_text(encoding='utf-8')
checks={}
def verify(name,valid):checks[name]=bool(valid)
schema=content(r/'android/core/sdui/src/main/java/in/vertexexam/core/sdui/ScreenPresentationSchema.kt')
server=content(b/'Services/DynamicApp/PresentationBundleSchema.php')
release=content(b/'Http/Controllers/Api/V2/DynamicAppPresentationsController.php')
repo=content(a/'data/VdaeScreenPresentationRepository.kt')
vm=content(a/'ui/VdaeScreenPresentationViewModel.kt')
shell=content(a/'ui/SduiScreenShell.kt')
media=content(a/'data/VdaePublishedMedia.kt')
bundle=content(b/'Services/DynamicApp/PresentationBundleReleases.php')
preview=content(b/'Http/Controllers/Api/V1/Admin/DynamicAppPreviewIssueController.php')
build=content(r/'android/app/build.gradle.kts')
verify('version_compatibility','versionCode = 39' in build and 'MIN_ANDROID_VERSION = 37' in schema and 'MIN_NATIVE_VERSION = 37' in server)
verify('capability_parity','screen_widgets.v3' in schema and 'screen_widgets.v3' in server)
verify('feature_default_opt_in','val remoteScreens = (project.findProperty("vertexSduiScreenShells") as? String) == "true"' in build)
verify('legacy_bundle_blocked','release_incompatible' in release and "($document['schemaVersion']??null)!==PresentationBundleSchema::SCHEMA" in release)
verify('empty_release_blocked','count($screens)<1' in server)
verify('media_bounds_parity',"$media['width']>4096" in server and "$media['height']>4096" in server and 'w in 1..4096' in schema)
verify('admin_validation_error','ValidationException::withMessages' in bundle and "['source_version'=>$e->getMessage()]" in bundle)
verify('preview_issue_validation','catch (\\InvalidArgumentException $e)' in preview and 'ValidationException::withMessages' in preview)
verify('present_previous_good_cache','vdae_presentation_previous.json' in repo and 'readCache(cache) ?: readCache(previous)' in repo and 'persist(previous,local)' in repo)
verify('cache_conditional_header_integrity','readCache(cache)?.doc?.version==local.doc.version' in repo)
verify('cache_rejects_bad_digest','VdaeRemoteRepository.sha256(raw.toByteArray(Charsets.UTF_8)) == sha' in repo)
verify('no_remote_action_execution','AllowedAction' not in repo and 'eval(' not in repo and 'DexClassLoader' not in repo)
verify('image_cache_bounded','if(out.size()+n>LIMIT) return@use null' in media)
verify('image_integrity','VdaeRemoteRepository.sha256(data)!=asset.sha256' in media)
verify('preview_cancel_race','previewGeneration' in vm and 'previewJob?.cancel()' in vm and 'ensureActive()' in vm)
verify('no_unloaded_metrics','val pageLoaded=data.length()>0' in shell and 'if(!pageLoaded) null else when(page)' in shell)
verify('preview_user_action_barrier','clearAndSetSemantics{}' in shell and 'awaitPointerEvent()' in shell)
verify('protected_player_native','SduiProtectedTheme' in shell and 'vm.startMock(' not in shell)
verify('release_rollbacks_immutable','return $this->create($liveVersion+1,$screens,\'ROLLBACK\'' in bundle)
verify('qa_release_code_39','versionCode = 39' in build and 'versionName = "2.0.17"' in build)
verify('staging_ps1_exists',(r/'tools/Run_VertexExam_SDUI07_Staging_QA.ps1').exists())
verify('standalone_smoke_exists',(r/'backend/tests/vdae07_recovery_contract_smoke.php').exists())
failed=[k for k,v in checks.items() if not v]
result={'status':'PASS' if not failed else 'FAIL','checks':len(checks),'passed':len(checks)-len(failed),'failed':failed,'note':'Source-only; Gradle, MySQL, and physical-device acceptance are separate required gates.'}
print(json.dumps(result,indent=2,ensure_ascii=False))
sys.exit(1 if failed else 0)
