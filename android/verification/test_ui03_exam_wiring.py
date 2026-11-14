#!/usr/bin/env python3
"""UI-03 structural/wiring verification; this is NOT an Android compile or device test."""
from pathlib import Path
import hashlib,json,re
from PIL import Image
root=Path(__file__).resolve().parents[1]
ui=root/'app/src/main/java/in/vertexexam/app/ui'
cat=(ui/'TestCatalogScreens.kt').read_text()
d=(ui/'UI03ExamDesign.kt').read_text()
nav=(ui/'NativeScreens.kt').read_text()
chrome=(ui/'UI02Chrome.kt').read_text()
vm=(ui/'NativeState.kt').read_text()
checks={
    'UI-01 home preserved': 'UI02HomeDashboard(s,vm,go)' in cat,
    'Center wrapper delegates to UI03': 'UI03CenterScreen(s,vm,go,presentation)' in cat,
    'Mocks wrapper delegates to UI03': 'UI03MocksScreen(s,vm,go,presentation)' in cat,
    'Instructions wrapper delegates to UI03': 'UI03InstructionsScreen(s,vm,go)' in cat,
    'Center catalog uses real published s.exams': 's.exams.filter' in d,
    'Exam selection still calls VM': 'vm.chooseExam(exam)' in d,
    'Chosen exam navigation requires server-confirmed slug': 's.examSlug==selectedExam' in d,
    'Center type selection still calls VM': 'vm.chooseMockType(kind);go(Page.MOCKS)' in d,
    'Mock list uses current API data': 'val items=s.payload.list()' in d,
    'Mock API filter reloaded': 'vm.chooseMockType(kind);vm.load(Page.MOCKS)' in d,
    'Mock selection delegates to current VM': 'vm.openMock(mock)' in d,
    'Mock selection navigates to instructions': 'go(Page.INSTRUCTIONS)' in d,
    'Premium gating preserved': '!s.premiumAccess && (expert || !mock.optBoolean("is_free",false))' in d,
    'Premium action safe': 'go(Page.PLANS)' in d,
    'Consent required for start': 'consent && !s.busy && mock.long("id")>0' in d,
    'Start still uses existing VM': 'vm.startMock{go(Page.PLAYER)}' in d,
    'Official instructions used': 'instructions.optHuman("instructions_hi","instructions_en")' in d,
    'Actual mark policies read': all(x in d for x in ['correct_marks','wrong_marks','explicit_skip_marks','blank_marks']),
    'No fabricated counts': not any(x in d for x in ['125+','12,500','72%','100 Questions', '90 Minutes']),
    'No direct networking in design': not re.search(r'\b(?:api\.(?:get|post|put|delete)|Retrofit|OkHttp)\b',d),
    'Only approved three screens alter header': 'page in setOf(Page.CENTER,Page.MOCKS,Page.INSTRUCTIONS)' in chrome,
    'Original UI02 bottom nav for other screens': 'UI02BottomNavigation(current,::go)' in nav,
    'Player original navigation route retained': 'Page.PLAYER -> PlayerScreen(s,vm,go)' in nav,
    'Review original navigation route retained': 'Page.REVIEW -> UpgradedReviewScreen(s,vm)' in nav,
    'Practice original navigation route retained': 'Page.PRACTICE -> PracticeScreen(s,vm,go,presentation)' in nav,
    'Result original navigation route retained': 'Page.RESULT -> ResultScreen(s,vm,go,presentation)' in nav,
    'Instructions original route retained': 'Page.INSTRUCTIONS -> InstructionsScreen(s,vm,go)' in nav,
    'SDUI functional ordering retained': 'NativeFunctionalSections(presentation,s,listOf(' in d,
    'Required existing slot IDs retained': all('NativeFunctionalSlot("'+x+'")' in d for x in ['categories','exam_cards','filters','live_tests','mock_cards']),
    'Existing mock endpoints preserved': 'exams/$slug/mocks' in vm,
    'Existing instructions endpoint preserved': '/instructions"' in vm,
    'Original timeout/session path remains unchanged': 'fun startMock' in vm,
}
manifest=json.loads((root/'verification/UI03_Protected_Baseline_Hashes.json').read_text())
for path,expected in manifest.items():
    got=hashlib.sha256((root/path).read_bytes()).hexdigest()
    checks['protected original file SHA256 unchanged: '+Path(path).name]=got==expected
assets=['ui03_exam_hero_07.png','ui03_exam_hero_08.png','ui03_exam_hero_09.png']+[f'ui03_exam_logo_{i}.png' for i in range(1,6)]
for filename in assets:
    file=root/'app/src/main/res/drawable-nodpi'/filename
    try:
        with Image.open(file) as img:img.verify()
        checks['asset valid '+filename]=True
    except Exception:checks['asset valid '+filename]=False
for name,ok in checks.items():print(('PASS' if ok else 'FAIL'),name)
print('UI03_WIRING_CHECKS=%d/%d'%(sum(checks.values()),len(checks)))
if not all(checks.values()):raise SystemExit(1)
