<?php

namespace App\Services;

use App\Models\SystemSetting;
use App\Support\SettingsRegistry;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class SystemSettings
{
    public function __construct(private readonly AuditWriter $audit) {}

    public function catalogue(): array
    {
        $existing = SystemSetting::query()->get()->keyBy(fn ($record) => $record->namespace.':'.$record->key);
        $out = [];
        foreach (SettingsRegistry::all() as $namespace => $entries) {
            foreach ($entries as $key => $definition) {
                $out[] = $this->present($namespace, $key, $definition, $existing->get($namespace.':'.$key));
            }
        }
        return $out;
    }

    public function readForServer(string $namespace, string $key): ?string
    {
        $definition = SettingsRegistry::definition($namespace, $key);
        $record = SystemSetting::query()->where('namespace',$namespace)->where('key',$key)->first();
        if (!$record || !is_array($record->value)) return null;
        $stored = $record->value;
        if ($definition['secret']) {
            return isset($stored['ciphertext']) ? Crypt::decryptString($stored['ciphertext']) : null;
        }
        return isset($stored['text']) ? (string) $stored['text'] : null;
    }

    public function write(string $namespace, string $key, string $value, int $expectedVersion, int $actorId, string $requestId): array
    {
        $definition = SettingsRegistry::definition($namespace, $key);
        $validated = SettingsRegistry::assertValue($definition, $value);
        if ($namespace === 'cashfree' && $key === 'environment' && $validated === 'production') {
            // Never silently reuse sandbox credentials in production.
            if (!$this->readForServer('cashfree', 'production_app_id') || !$this->readForServer('cashfree', 'production_secret') || !$this->readForServer('cashfree', 'production_webhook_secret')) {
                throw ValidationException::withMessages(['value'=>'Configure Production Client ID, Secret and Webhook Signature Secret before switching Live.']);
            }
        }
        if($namespace==='auth'&&$key==='msg91_enabled'&&$validated==='true'){
            $required=[
                'msg91_auth_key'=>'auth_key','msg91_sender_number'=>'integrated_number',
                'msg91_template_namespace'=>'template_namespace','registration_template'=>'registration_template',
                'login_template'=>'login_template','password_reset_template'=>'password_reset_template',
                'gsm_template'=>'gsm_template',
            ];$missing=[];
            foreach($required as $settingKey=>$configKey){
                if(!($this->readForServer('auth',$settingKey)?:config('services.msg91.'.$configKey)))$missing[]=$settingKey;
            }
            if($missing)throw ValidationException::withMessages(['value'=>
                'Complete MSG91 sender, namespace, auth key and all four OTP templates before enabling: '.implode(', ',$missing)]);
        }
        // Seed a version-zero row atomically; unique(namespace,key) prevents duplicate first writes.
        DB::table('system_settings')->insertOrIgnore([
            'namespace'=>$namespace,'key'=>$key,'value'=>null,
            'is_secret'=>(bool)$definition['secret'],'version'=>0,
            'created_at'=>now(),'updated_at'=>now(),
        ]);
        return DB::transaction(function () use ($namespace,$key,$validated,$definition,$expectedVersion,$actorId,$requestId): array {
            $record = SystemSetting::query()->where('namespace',$namespace)->where('key',$key)->lockForUpdate()->firstOrFail();
            if ((int)$record->version !== $expectedVersion) {
                throw ValidationException::withMessages(['expected_version'=>'Setting changed; refresh before saving.']);
            }
            $record->value = $definition['secret']
                ? ['ciphertext'=>Crypt::encryptString($validated)]
                : ['text'=>$validated];
            $record->version = $expectedVersion + 1;
            $record->is_secret = (bool)$definition['secret'];
            $record->save();
            $this->audit->record($actorId,'settings.updated','system_setting',"$namespace.$key",[
                'namespace'=>$namespace,'key'=>$key,'version'=>$record->version,
                'was_secret'=>(bool)$definition['secret'],
            ],$requestId);
            return $this->present($namespace,$key,$definition,$record);
        });
    }

    private function present(string $namespace,string $key,array $definition,?SystemSetting $record): array
    {
        $secret = (bool)$definition['secret'];
        $hasValue = $record && is_array($record->value) && $record->version > 0;
        return [
            'namespace'=>$namespace,'key'=>$key,'type'=>$definition['type'],
            'is_secret'=>$secret,'configured'=>(bool)$hasValue,
            'version'=>$record?->version ?? 0,
            'value'=>$secret ? null : ($record?->value['text'] ?? null),
        ];
    }
}
