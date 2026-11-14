from pathlib import Path
import re
ROOT=Path(__file__).resolve().parents[1]
def src(path):return (ROOT/path).read_text()
def test_phase8_private_navigation_and_server_routes():
    nav=src('backend/app/Services/Admin/AdminSections.php')
    assert "'id'=>'integrations'" in nav and "'permission'=>'settings.read'" in nav
    assert "'integrations'=>'integrations.manage'" in nav
    r=src('backend/routes/api.php')
    for route in ['integrations/smtp/test','integrations/cashfree/test','integrations/whatsapp/test','integrations/webhook-events/{event}/retry','integrations/settings/{namespace}/{key}']:
        assert route in r
    assert r.count('permission:integrations.manage')>=6
    assert "'integrations-admin'" in src('backend/routes/web.php')
def test_phase8_server_only_secrets_and_versioning():
    defs=src('backend/config/setting_definitions.php')
    for key in ['smtp_password','msg91_auth_key','production_secret','sandbox_secret','production_webhook_secret']:
        assert re.search(r"'%s'=>\['type'=>'string','secret'=>true"%key,defs)
    main=src('backend/app/Services/SystemSettings.php')
    assert 'Crypt::encryptString' in main and 'Crypt::decryptString' in main
    assert "'value'=>$secret ? null" in main and 'expectedVersion' in main
def test_phase8_cashfree_preserves_signatures_and_reconciliation():
    gateway=src('backend/app/Services/Billing/CashfreeGateway.php')
    assert '$this->integration->cashfreeCredentials()' in gateway
    assert 'hash_equals(' in gateway and "hash_hmac('sha256'" in gateway
    receiver=src('backend/app/Services/Billing/BillingEventReceiver.php')
    assert 'insertOrIgnore' in receiver
    ctl=src('backend/app/Http/Controllers/Api/V1/Admin/IntegrationSettingsController.php')
    assert 'lockForUpdate()' in ctl and "['retry','dead_letter']" in ctl
def test_phase8_whatsapp_does_not_claim_delivery_without_report():
    utility=src('backend/app/Services/Integrations/Msg91WhatsAppUtility.php')
    assert 'WHATSAPP_OPT_IN_REQUIRED' in utility
    assert "'delivery_status'=>'unknown'" in utility
    assert 'api/v5/report/logs/wa' in utility
    assert "'accepted'" in utility and "'status'" in utility
    assert 'authkey' in utility
def test_phase8_ui_parity_and_masked_fields():
    for file in ['integrations-admin.html','assets/integrations-admin.js','assets/integrations-admin.css','assets/admin-panel.js']:
        assert (ROOT/'web'/file).read_bytes()==(ROOT/'backend/public'/file).read_bytes(),file
    js=src('web/assets/integrations-admin.js')
    assert "kind==='secret'?'password'" in js
    assert 'credentials:\'omit\'' in js and 'localStorage' not in js and 'sessionStorage' not in js
    assert 'event.origin!==location.origin' in js
