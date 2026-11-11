"""Part 17 portable regression tests. These are NOT MySQL/payment/device E2E tests."""
import json, subprocess, sys, unittest
from pathlib import Path
R=Path(__file__).resolve().parent.parent

def text(path): return (R/path).read_text(encoding='utf-8')

class Part17MergedReleaseTests(unittest.TestCase):
    def test_verified_lgd_data_and_legal_merged(self):
        assert (R/'backend/database/seed-data/gsm/lgd_haryana_2026_11_08/haryana_verified_directory_import.csv').is_file()
        assert (R/'backend/app/Console/Commands/GsmImportLGDReference.php').exists()
        assert (R/'backend/config/legal.php').exists()
        assert (R/'backend/database/migrations/2026_11_08_000101_add_legal_consent_evidence.php').exists()
        assert "Route::get('lgd-review'" in text('backend/routes/api.php')
        assert 'terms_accepted_at' in text('backend/app/Http/Controllers/Api/V1/Gsm/GsmPublicController.php')
    def test_campaign_approval_cannot_reactivate_expired_payment(self):
        admin=text('backend/app/Http/Controllers/Api/V1/Gsm/GsmAdminController.php')
        assert "coverage->status!=='pending_campaign'" in admin
        assert "where('id',$coverage->funding_contribution_id)" in admin
        assert "where('status','paid')->where('kind','annual_service')" in admin
        assert "where('v.active',true)" in admin
        assert "'skipped'=>$skipped" in admin

    def test_expired_sponsorship_does_not_auto_count_as_paid(self):
        policy=text('backend/app/Services/Gsm/GsmPolicy.php')
        public=text('backend/app/Http/Controllers/Api/V1/Gsm/GsmPublicController.php')
        assert 'coverageFunded(int $groupId)' in policy
        assert "where('x.expires_at','>',now())" in policy
        assert 'GsmPolicy::coverageFunded($group)' in public
        assert 'GsmPolicy::coverageFunded($groupId)' in public
        assert "where('status','paid')->exists();\n        $settings" not in public
    def test_renewal_does_not_reuse_expired_paid_contribution(self):
        payment=text('backend/app/Services/Gsm/GsmPayment.php')
        assert "where('paid_at','>=',$current->expires_at)" in payment
        assert "where('kind','annual_service')" in payment
        assert 'GSM_PARTIAL_REFUND_REQUIRES_ADMIN_RECONCILIATION' in payment
        assert 'GROUP_ALREADY_SPONSORED_REGISTER_ADDITIONAL_SUPPORT' in payment
        assert 'gsm.duplicate_annual_paid_review' in payment
        assert 'if($refundAmount>=(int)$row->amount_paise)' in payment
    def test_students_cannot_select_village_group_with_no_active_villages(self):
        for f in ['backend/app/Http/Controllers/Api/V1/Gsm/StudentAddressController.php','backend/app/Services/Gsm/GsmPolicy.php']:
            assert "from('gsm_villages as v')" in text(f)
            assert "where('v.active',true)" in text(f)
    def test_stale_dropdown_responses_are_ignored(self):
        js=text('web/gsm/assets/gsm-register.js')
        assert 'blockRequest=0,villageRequest=0,statusRequest=0' in js
        assert 'ticket!==blockRequest' in js
        assert 'ticket!==villageRequest' in js
        assert 'ticket!==statusRequest' in js
    def test_public_footer_links_resolve_to_real_local_pages(self):
        result=subprocess.run([sys.executable,str(R/'scripts/part17_public_links.py')],text=True,capture_output=True)
        self.assertEqual(result.returncode,0,result.stderr+'\n'+result.stdout)
        data=json.loads(result.stdout)
        self.assertEqual(data['missing_targets'],[])
        self.assertGreaterEqual(data['internal_links_checked'],600)

    def test_release_preflight_source_pass(self):
        result=subprocess.run([sys.executable,str(R/'scripts/part17_release_preflight.py'),'--mode','source'],text=True,capture_output=True)
        self.assertEqual(result.returncode,0,result.stderr+'\n'+result.stdout)
        data=json.loads(result.stdout)
        self.assertEqual(data['result'],'SOURCE_CHECKS_PASS')
        self.assertEqual(data['source_checks']['lgd_counts_unique_codes']['verified'],6124)
    def test_release_preflight_production_fails_closed_without_external_evidence(self):
        result=subprocess.run([sys.executable,str(R/'scripts/part17_release_preflight.py'),'--mode','production'],text=True,capture_output=True)
        self.assertEqual(result.returncode,2)
        data=json.loads(result.stdout)
        self.assertEqual(data['result'],'NO_GO')
        self.assertEqual(data['production_evidence']['cashfree_sandbox'],'NO VERIFIED EVIDENCE')
        self.assertEqual(data['production_evidence']['android_build_device'],'NO VERIFIED EVIDENCE')
if __name__=='__main__': unittest.main()
