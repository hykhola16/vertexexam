<?php
// Independent portable input/security contract: php tests/portable_phase8_integration_registry.php
function config(string $key, mixed $default=null): mixed {
    if($key==='setting_definitions')return require __DIR__.'/../backend/config/setting_definitions.php';
    return $default;
}
require __DIR__.'/../backend/app/Support/SettingsRegistry.php';
use App\Support\SettingsRegistry;
$checks=0;
function expect(bool $pass):void {global $checks;$checks++;if(!$pass)throw new RuntimeException('Assertion '.$checks.' failed');}
function invalid(callable $fn):bool {try{$fn();return false;}catch(InvalidArgumentException){return true;}}
expect(SettingsRegistry::assertValue(SettingsRegistry::definition('mail','smtp_port'),'587')==='587');
expect(invalid(fn()=>SettingsRegistry::assertValue(SettingsRegistry::definition('mail','smtp_port'),'70000')));
expect(invalid(fn()=>SettingsRegistry::assertValue(SettingsRegistry::definition('mail','smtp_host'),'https://example.com')));
expect(SettingsRegistry::assertValue(SettingsRegistry::definition('cashfree','environment'),'production')==='production');
expect(invalid(fn()=>SettingsRegistry::assertValue(SettingsRegistry::definition('cashfree','environment'),'invalid')));
expect(SettingsRegistry::definition('cashfree','production_secret')['secret']===true);
expect(SettingsRegistry::definition('mail','smtp_password')['secret']===true);
expect(SettingsRegistry::definition('auth','msg91_auth_key')['secret']===true);
expect(SettingsRegistry::assertValue(SettingsRegistry::definition('auth','msg91_sender_number'),'+919999999999')==='+919999999999');
expect(invalid(fn()=>SettingsRegistry::assertValue(SettingsRegistry::definition('auth','msg91_sender_number'),'ABCDE')));
expect(SettingsRegistry::assertValue(SettingsRegistry::definition('auth','otp_expiry_seconds'),'600')==='600');
expect(invalid(fn()=>SettingsRegistry::assertValue(SettingsRegistry::definition('auth','otp_expiry_seconds'),'45')));
expect(invalid(fn()=>SettingsRegistry::assertValue(SettingsRegistry::definition('auth','msg91_otp_component'),'header_1')));
expect(SettingsRegistry::assertValue(SettingsRegistry::definition('auth','msg91_otp_component'),'body_1')==='body_1');
expect(invalid(fn()=>SettingsRegistry::assertValue(SettingsRegistry::definition('auth','msg91_otp_button_component'),'body_1')));
expect(SettingsRegistry::assertValue(SettingsRegistry::definition('auth','msg91_otp_button_component'),'button_1')==='button_1');
expect(SettingsRegistry::assertValue(SettingsRegistry::definition('auth','msg91_template_namespace'),'c1f83359_90b2_4dec_b135_5a597b7b6f34')==='c1f83359_90b2_4dec_b135_5a597b7b6f34');
expect(invalid(fn()=>SettingsRegistry::definition('cashfree','unknown_secret')));
expect(invalid(fn()=>SettingsRegistry::assertValue(SettingsRegistry::definition('auth','msg91_utility_template'),'../../etc/passwd')));
expect(invalid(fn()=>SettingsRegistry::assertValue(SettingsRegistry::definition('mail','smtp_enabled'),'maybe')));
expect(SettingsRegistry::assertValue(SettingsRegistry::definition('mail','smtp_enabled'),'TRUE')==='true');
echo "Phase 8 portable registry: {$checks} assertions PASS\n";
