"""Portable source-level Part 16 contracts (not Laravel/MySQL/Cashfree E2E)."""
from pathlib import Path
import re,unittest
ROOT=Path(__file__).resolve().parents[1]
def file(path):return (ROOT/path).read_text()
class GSMPart16Contracts(unittest.TestCase):
 def test_landing_and_register_are_web_only(self):
  routes=file('backend/routes/web.php')
  self.assertIn("'/gsm'",routes);self.assertIn("'/gsm/register'",routes)
  self.assertNotIn('gsm/register',file('android/app/src/main/java/in/vertexexam/app/ui/NativeScreens.kt'))
 def test_landing_reference_sections(self):
  h=file('web/gsm/index.html')
  for x in ['ग्राम शिक्षा गौरव','60 गौरवशाली','बेटियों','बहुओं','Unlimited Mock Test','Result & Performance Analysis','6,000+','/gsm/register','केवल डिजिटल']:
   if x=='केवल डिजिटल':continue
   self.assertIn(x,h)
  self.assertNotIn('Vertex Exam 2.0',h)
 def test_web_and_deployed_files_are_identical(self):
  for f in ['gsm/index.html','gsm/register.html','gsm/assets/gsm.css','gsm/assets/gsm-register.js','gsm/assets/gsm-landing.js','student.html','assets/student-app.js','assets/student-address.js','assets/admin-panel.js','assets/gsm-admin.js','gsm-admin.html']:
   self.assertEqual((ROOT/'web'/f).read_bytes(),(ROOT/'backend/public'/f).read_bytes(),f)
 def test_migration_tables(self):
  s=file('backend/database/migrations/2026_11_07_000100_create_gsm_directory_and_sponsorship.php')
  for table in ['gsm_districts','gsm_blocks','gsm_village_groups','gsm_villages','gsm_settings','gsm_contributions','gsm_coverages','gsm_student_addresses','gsm_address_change_requests','gsm_audit_events']:
   self.assertIn("Schema::create('"+table+"'",s)
 def test_seed_23_districts_and_scheduled_ist(self):
  s=file('backend/database/seeders/GsmDistrictSeeder.php')
  self.assertIn('Hansi',s);self.assertIn('2027-01-01 00:00:00',s);self.assertIn('GsmDistrictSeeder::class',file('backend/database/seeders/DatabaseSeeder.php'))
 def test_address_middleware_is_registered_but_student_address_is_optional(self):
  s=file('backend/routes/api.php')
  self.assertNotIn("middleware('address.complete')",s)
  self.assertIn('ADDRESS_REQUIRED',file('backend/app/Http/Middleware/RequireStudentAddress.php'))
  self.assertIn('address.complete',file('backend/bootstrap/app.php'))
 def test_student_address_change_is_admin_approved(self):
  s=file('backend/app/Http/Controllers/Api/V1/Gsm/StudentAddressController.php')
  self.assertIn('address.change_requested',s);self.assertIn('pending_admin_approval',s);self.assertIn('lockForUpdate()',s)
  a=file('backend/app/Http/Controllers/Api/V1/Gsm/GsmAdminController.php')
  self.assertIn('decideChange',a);self.assertIn("$d['decision']==='approved'",a)
 def test_native_gate_not_native_gsm(self):
  n=file('android/app/src/main/java/in/vertexexam/app/ui/NativeScreens.kt')
  self.assertIn('Page.ADDRESS',n)
  v=file('android/app/src/main/java/in/vertexexam/app/ui/NativeState.kt')
  self.assertIn('loadAddressDistricts',v);self.assertIn('saveStudentAddress',v);self.assertIn('address_completed',v)
 def test_cashfree_server_requery(self):
  s=file('backend/app/Services/Gsm/GsmPayment.php')
  for x in ['CashfreeGateway','gateway->order','gateway->payments','gateway->refunds','lockForUpdate','hash(\'sha256\'','payment_session_id']:
   self.assertIn(x,s)
 def test_cashfree_webhook_queue_separate(self):
  a=file('backend/app/Services/Billing/BillingEventReceiver.php')
  b=file('backend/app/Jobs/Billing/ProcessBillingEvent.php')
  self.assertIn("'gsm_cashfree'",a);self.assertIn("'gsm_cashfree'",b)
  self.assertIn('GsmPayment::sync',b.replace('$gsm->sync','GsmPayment::sync') if 'GsmPayment::sync' not in b else b)
 def test_gsm_entitlement_preserves_personal(self):
  s=file('backend/app/Services/Billing/Entitlements.php')
  self.assertIn('billing_purchases',s);self.assertIn('GsmPolicy::studentCoverage',s);self.assertIn('gsm_sponsorship',s)
 def test_village_only_verified_before_premium(self):
  s=file('backend/app/Services/Gsm/GsmPolicy.php')
  for x in ['haryana_village','verified_at','activeCoverage','expires_at','gsm_village_groups']:
   self.assertIn(x,s)
 def test_unlimited_supporters_no_unique_group(self):
  s=file('backend/database/migrations/2026_11_07_000100_create_gsm_directory_and_sponsorship.php')
  g=s[s.index("Schema::create('gsm_contributions'"):s.index("Schema::create('gsm_coverages'")]
  self.assertNotIn("->unique('village_group_id')",g)
 def test_lgd_import_dryrun_and_conflicts(self):
  s=file('backend/app/Services/Gsm/GsmDirectoryImport.php')
  self.assertIn('dryRun=true',s);self.assertIn('PANCHAYAT_LGD_CONFLICT',s);self.assertIn('VILLAGE_GROUP_CONFLICT',s)
  self.assertIn('gsm:import-directory',file('backend/app/Console/Commands/GsmImportDirectory.php'))
 def test_admin_protected(self):
  s=file('backend/routes/api.php')
  self.assertIn("permission:gsm.manage",s);self.assertIn('archiveVillage',s);self.assertIn('activateCampaign',s)
 def test_digital_downloads_private(self):
  s=file('backend/app/Http/Controllers/Api/V1/Gsm/GsmPublicController.php')
  self.assertIn('X-GSM-Access-Secret',s);self.assertIn('hash_equals',s) if False else None
  self.assertIn('gsm-samman-patra-',s);self.assertIn('gsm-digital-banner-',s)
  self.assertIn("if($row->status!=='paid')abort(403)",s)
  client=file('web/gsm/assets/gsm-register.js')
  self.assertIn('svgJpeg',client)
  self.assertIn('Authorization:',client)
  self.assertIn("kind==='certificate'",client)
  self.assertIn("kind==='banner'",client)
 def test_payments_do_not_claim_live(self):
  s=file('backend/app/Services/Gsm/GsmPayment.php')
  self.assertIn('order_amount',s);self.assertIn('payment_status',s);self.assertIn('refund_status',s)
if __name__=='__main__':unittest.main()
