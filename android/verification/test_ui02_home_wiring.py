#!/usr/bin/env python3
"""Static UI-02 checks: DOM-free, executable, non-runtime wiring verification.
Run the UI-01 contract too; Android compilation/device screenshot parity are separate gates.
"""
from pathlib import Path
import hashlib
import re
root=Path(__file__).resolve().parents[1]
ui=root/'app/src/main/java/in/vertexexam/app/ui'
home=(ui/'UI02Dashboard.kt').read_text()
data=(ui/'UI02HomeData.kt').read_text()
chrome=(ui/'UI02Chrome.kt').read_text()
nav=(ui/'NativeScreens.kt').read_text()
host=(ui/'SduiHomeHost.kt').read_text()
catalog=(ui/'TestCatalogScreens.kt').read_text()
state=(ui/'NativeState.kt').read_text()
checks={
'HOME uses approved native dashboard': 'UI02HomeDashboard(s,vm,go)' in catalog,
'HOME initial ExamPicker callback remains chooseExam': 'vm.chooseExam(exam)' in home,
'Exam selection remains persisted in existing VM': 'auth/exam-preferences' in state,
'Active mock refresh preserved': 'vm.refreshActiveMocks()' in home,
'Resume uses existing native method': 'vm.resume(SessionKind.MOCK,attemptId){go(Page.PLAYER)}' in home,
'Only valid resume attempt offered': 'if(attemptId>0)' in home,
'Live mocks use existing read endpoint': 'exams/$examSlug/mocks?type=live' in data,
'Live CTA uses existing mock type': 'vm.requestCenterLive();go(Page.CENTER)' in home,
'Progress uses actual verified endpoint': 'student/analytics/progress' in data,
'Weakness uses existing read endpoint': 'exams/$examSlug/weakness' in data,
'Recent attempts uses existing read endpoint': 'get("attempts")' in data,
'Recent result via safe VM fetch': 'vm.openFinishedAttempt(id) {go(Page.RESULT)}' in home,
'No hardcoded demo accuracy': '78%' not in home and '2,430' not in home and '82 / 100' not in home,
'No invented streak': '7 Days' not in home,
'No fabricated live countdown': 'Starts in' not in home,
'Clear read-only snapshot on account change': 'dashboardVm.invalidate()' in home and 'studentKey' in data,
'New home network requests read-only': not re.search(r'\bapi\.(post|put|patch|delete)\(',data),
'All eight UI02 sections': all(x in home for x in ['UI02Greeting','UI02ExamSelector','UI02ContinueCard','UI02LiveCard','UI02QuickActions','UI02Progress','UI02WeakConcepts','UI02RecentPerformance']),
'Bottom nav retains exact destinations': 'val items=listOf(Page.HOME,Page.CENTER,Page.WEAKNESS,Page.HISTORY,Page.PROFILE)' in chrome,
'Bottom nav routed through existing go': 'UI02BottomNavigation(current,state.locale,::go)' in nav,
'All auth navigation gates untouched': 'guardedStudentDestination(state.signedIn,state.addressComplete,page)' in nav,
'UI01 welcome and auth navigation unchanged': 'Page.WELCOME -> Welcome(locale=s.locale,onLocaleChange=vm::setLocale,go=go)' in nav,
'HOME SDUI host still available': 'Page.HOME -> SduiHomeHost(s,vm,go)' in nav,
'HOME SDUI native fallback still available': 'HomeScreen(s, vm, go)' in host,
'Native SDUI screen renderer retained': 'NativeSduiScreen(screen,' in host,
'DEBUG toolbar hidden by default': 'var showDeveloperTools by remember { mutableStateOf(false) }' in nav,
'DEBUG toolbox available through settings': 'page==Page.SETTINGS' in chrome and 'openDevPanel' in chrome,
'Both debug toolbars gated': 'if (vdaeDeveloperToolsEnabled() && LocalUI02DeveloperTools.current)' in host and 'vdaeDeveloperToolsEnabled() && showDeveloperTools' in nav and bool(re.search(r'fun vdaeDeveloperToolsEnabled\(\): Boolean =\s*BuildConfig.DEBUG && \(BuildConfig.VDAE_HOME_PILOT \|\| BuildConfig.VDAE_SCREEN_PRESENTATIONS\)',nav)),
'No direct navigation in preview': 'if (draft == null)' in host,
'Original mock and practice APIs unchanged': 'fun startMock' in state and 'fun resume(' in state,
}
for label,passed in checks.items():print(('PASS' if passed else 'FAIL'),label)
print(f'UI02_WIRING_CHECKS={sum(checks.values())}/{len(checks)}')
assert all(checks.values()),'UI-02 wiring contract failed'
