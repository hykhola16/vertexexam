#!/usr/bin/env python3
"""No third-party dependencies; validates Part 01 manifest/source contract.
Missing reference screen PNGs are explicit warnings/release blockers, not fabricated.
"""
from __future__ import annotations
from pathlib import Path
import json,re,hashlib,sys
ROOT=Path(__file__).resolve().parents[1]
errors=[];warnings=[];passed=[]
def check(ok:bool,description:str):
 (passed if ok else errors).append(description)
contract=json.loads((ROOT/'manifests/release_contract.json').read_text())
screens=json.loads((ROOT/'manifests/screen_registry.json').read_text())
check(contract['parts']==16 and contract['screens']==25,'16 parts / 25 screens locked')
check(len(screens['screens'])==25 and [s['id'] for s in screens['screens']]==[f'{i:02d}' for i in range(1,26)],'25 unique ordered screen references')
app=(ROOT/'android/app/build.gradle.kts').read_text()
check('versionCode = 38' in app and 'versionName = "2.0.16"' in app,'Native Android versionName 2.0.16 / versionCode 38')
check('applicationId = "in.vertexexam.app"' in app and 'namespace = "in.vertexexam.app"' in app,'Existing package identity maintained')
settings=(ROOT/'android/settings.gradle.kts').read_text()
check(all(module in settings for module in ('":app"','":core:designsystem"','":core:adaptive"','":core:sdui"')), 'Compose modular foundation wired')
for path in ['android/core/designsystem/src/main/java/in/vertexexam/core/designsystem/VertexTheme.kt','android/core/adaptive/src/main/java/in/vertexexam/core/adaptive/VertexAdaptive.kt','android/app/src/main/java/in/vertexexam/app/MainActivity.kt','web/index.html','web/assets/styles.css','web/assets/app.js','backend/bootstrap/app.php','backend/routes/api.php','backend/composer.json']:
 check((ROOT/path).is_file() and (ROOT/path).stat().st_size>80,f'File present: {path}')
for name in ['community','jobs','vini_chat','referrals','partners','youtube_video_v1']:
 check(name in contract['excluded_v1'],f'Excluded from V1: {name}')
for name in ['docs/MASTER_PROJECT_SPEC.md','docs/UI_DESIGN_SYSTEM.md','docs/SCREEN_REFERENCE_MATRIX.md','docs/AUTH_MSG91_SPEC.md','docs/API_CONTRACTS.md','docs/DATABASE_SCHEMA.md','docs/LEARNING_ENGINE_RULES.md','docs/PARTS_01_TO_16.md','docs/ADMIN_MODULE_MATRIX.md','docs/TEST_ACCEPTANCE_MATRIX.md','docs/PROJECT_STATUS.md','docs/SECURITY_AND_DEPLOYMENT.md','docs/MIGRATION_PLAN.md','docs/ANDROID_BUILD_GUIDE.md']:
 check((ROOT/name).is_file(),f'Document: {name}')
check('id("org.jetbrains.kotlin.plugin.compose")' in app,'Compose compiler plugin used')
check('MSG91_AUTH_KEY=' in (ROOT/'backend/.env.example').read_text(),'MSG91 server-side example secret slot')
check('MSG91_AUTH_KEY=\n' in (ROOT/'backend/.env.example').read_text(),'MSG91 sample key is blank')
check('WhatsApp' in (ROOT/'docs/AUTH_MSG91_SPEC.md').read_text(),'WhatsApp OTP specification included')
try:
 info=json.loads((ROOT/'backend/composer.json').read_text())
 check(info['require'].get('laravel/framework')=='^12.0','Laravel 12 dependency declaration parses')
except (ValueError,KeyError) as exc: errors.append('Composer json invalid: '+str(exc))
try:
 from PIL import Image
 for name in ['assets/branding/vertexexam-logo-192.png','assets/branding/vertexexam-logo-512.png','android/app/src/main/res/drawable-nodpi/vertex_brand_logo.jpg','android/app/src/main/res/drawable-nodpi/vertex_brand_symbol.png','web/assets/vertexexam-logo.png']:
  with Image.open(ROOT/name) as i: ok=i.width>=192 and i.height>=192
  check(ok,f'Real legacy brand asset: {name}')
except ImportError:
 warnings.append('Pillow unavailable; PNG dimensions not checked')
missing=[s['expected_repository_path'] for s in screens['screens'] if not (ROOT/s['expected_repository_path']).is_file()]
if missing: warnings.append(f'{len(missing)}/25 original approved Library PNGs NOT in ZIP; populate assets/reference-screens/screenNN.png for visual acceptance')
if not (ROOT/'android/gradle/wrapper/gradle-wrapper.jar').exists():warnings.append('Official Gradle wrapper jar unavailable; Android compilation NOT verified')
if not (ROOT/'backend/vendor').exists():warnings.append('Composer vendor absent; Laravel runtime NOT verified')
report={'part':'01','passed_count':len(passed),'error_count':len(errors),'warnings':warnings,'checks':passed,'errors':errors,'source_pngs_present':25-len(missing),'android_compiled':False,'laravel_boot_verified':False}
(ROOT/'reports').mkdir(exist_ok=True)
(ROOT/'reports/part01_validation.json').write_text(json.dumps(report,indent=2,ensure_ascii=False)+'\n')
print(f'VertexExam Part 01: {len(passed)} PASS; {len(errors)} FAIL; {len(warnings)} WARN')
for x in errors: print('FAIL:',x)
for x in warnings:print('WARN:',x)
sys.exit(1 if errors else 0)
