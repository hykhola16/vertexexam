"""Offline static regression checks: useful regression gates, NOT compiled/device proof."""
from pathlib import Path
import unittest
ROOT=Path(__file__).resolve().parents[2]
UI=ROOT/'android/app/src/main/java/in/vertexexam/app/ui'
NET=ROOT/'android/app/src/main/java/in/vertexexam/app/data/Network.kt'
STATE=(UI/'NativeState.kt').read_text()
SCREENS={f.name:f.read_text() for f in UI.glob('*.kt')}
POLICY=SCREENS['SessionWirePolicy.kt']
ROUTES=(ROOT/'backend/routes/api.php').read_text()
class Reaudit(unittest.TestCase):
    def test_route_guard(self):
        for x in ['pageEpoch++','requestEpoch!=pageEpoch','currentPage!=page','pagePayloads','pageJob=']:
            self.assertIn(x,STATE)
    def test_synchronous_concept_identity(self):
        self.assertIn('fun selectConcept(conceptId:Long)',STATE)
        self.assertIn('vm.selectConcept(p.long("id"));go(Page.CONCEPT)',SCREENS['LearningScreens.kt'])
    def test_no_old_user_state_after_logout(self):
        self.assertIn('clearPrivateState();done()',STATE)
        self.assertIn('popUpTo(nav.graph.id){inclusive=true}',SCREENS['NativeScreens.kt'])
    def test_401_clears_account_state(self):
        self.assertIn('if(e.httpStatus==401) {vault.clear();clearPrivateState()}',STATE)
    def test_practice_history_exact_route(self):
        self.assertIn('student/practice/history',STATE)
        self.assertIn('student/practice/history',ROUTES)
        self.assertIn('SessionKind.PRACTICE,row.long("id")',SCREENS['LearningScreens.kt'])
    def test_recovery_active_exact_route(self):
        self.assertIn('recovery/active',STATE)
        self.assertIn('recovery/active',ROUTES)
        self.assertIn('SessionKind.RECOVERY,active.long("id")',SCREENS['LearningScreens.kt'])
    def test_review_media_routes_are_different(self):
        self.assertIn('SessionKind.MOCK -> "${review(kind,id,position)}/media/$mediaId"',POLICY)
        self.assertIn('SessionKind.PRACTICE,SessionKind.RECOVERY -> "${question(kind,id,position)}/media/$mediaId"',POLICY)
        self.assertIn('SessionWirePolicy.reviewMedia',STATE)
    def test_review_media_visible(self):
        self.assertIn('s.reviewImages',SCREENS['ResultScreens.kt'])
    def test_device_encrypted_draft_preservation(self):
        vault=(ROOT/'android/app/src/main/java/in/vertexexam/app/security/ResponseDraftVault.kt').read_text()
        for keyword in ['AndroidKeyStore','AES/GCM/NoPadding','user_id','session_id','position','commit()']:
            self.assertIn(keyword,vault)
        self.assertIn('drafts.restore(',STATE)
        self.assertIn('drafts.save(',STATE)
        self.assertIn('drafts.clear()',STATE)
    def test_prevent_unsaved_loss_via_navigation(self):
        self.assertIn('pendingNavigation=page',SCREENS['NativeScreens.kt'])
        self.assertIn('BackHandler {if(s.dirty)confirmExit=true else',SCREENS['TestPlayerScreen.kt'])
        self.assertIn('sessionWrite.withLock',STATE)
    def test_paginated_results(self):
        for x in ['nextHistoryPage','nextLeaderboardPage','loadMoreHistory','loadMoreLeaderboard']:
            self.assertIn(x,STATE)
    def test_question_pool_modes_guard(self):
        self.assertIn('requires_fresh_weakness', (ROOT/'backend/app/Services/Practice/PracticeSessionService.php').read_text())
        self.assertIn('if(needsEvidence && !fresh)',SCREENS['LearningScreens.kt'])
    def test_adaptive_layout_policy_used(self):
        self.assertIn('VertexAdaptivePolicy.sizeClass(maxWidth.value.toInt())',SCREENS['NativeScreens.kt'])
    def test_heartbeat_on_interval(self):
        self.assertRegex(SCREENS['TestPlayerScreen.kt'],r'delay\(30_000L?\);vm\.heartbeat\(\)')
    def test_otp_countdown_and_validation(self):
        self.assertIn('BasicTextField',SCREENS['AuthScreens.kt'])
        self.assertIn('otpResendAfter',STATE)
        self.assertIn('json.optJSONObject("errors")',NET.read_text())
    def test_backend_otp_cooldown_is_authoritative(self):
        self.assertEqual(STATE.count('optLong("resend_after_seconds",30L)'),3)
        self.assertIn("'resend_after_seconds'",(ROOT/'backend/app/Services/Auth/ChallengeService.php').read_text())
    def test_graphics_not_placeholder_numbers(self):
        self.assertIn('VerifiedScoreRing',SCREENS['ResultScreens.kt'])
        self.assertIn('VerifiedAccuracyTrend',SCREENS['LearningScreens.kt'])
    def test_colors_one_source(self):
        self.assertIn('VertexColors.RoyalBlue',SCREENS['NativeScreens.kt'])
        self.assertIn('VertexColors.Orange',SCREENS['NativeScreens.kt'])
    def test_catalog_refresh_atomic(self):
        self.assertIn('db.withTransaction {db.exams().clear();db.exams().put(items)}',NET.read_text())
    def test_e_role_and_server_authority(self):
        self.assertIn('option.string("role")=="decline_to_attempt"',SCREENS['TestPlayerScreen.kt'])
        self.assertIn('idempotency_key',STATE)
    def test_settings_persisted(self):
        self.assertIn('preferences.saveTheme',STATE)
        self.assertIn('FilterChip(selected=s.themeMode',SCREENS['AccountScreens.kt'])
    def test_launcher_logo(self):
        self.assertIn('android:icon="@drawable/vertex_brand_logo"',(ROOT/'android/app/src/main/AndroidManifest.xml').read_text())
    def test_device_tests_are_sources_only(self):
        self.assertTrue((ROOT/'android/app/src/androidTest/java/in/vertexexam/app/ui/ApprovedScreenSmokeTest.kt').is_file())
        self.assertTrue((ROOT/'.github/workflows/android-part14-release-gates.yml').is_file())
if __name__=='__main__':unittest.main()
