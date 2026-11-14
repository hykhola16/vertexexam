<?php
namespace App\Services\Integrations;
use App\Services\SystemSettings;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
final class RuntimeIntegrationConfig {
    public function __construct(private readonly SystemSettings $settings) {}
    public function value(string $namespace, string $key, mixed $fallback = null): ?string {
        $val=$this->settings->readForServer($namespace,$key);
        return $val ?? ($fallback === null ? null : (string)$fallback);
    }
    public function mailReady(): bool {
        $on=$this->value('mail','smtp_enabled');
        if ($on !== null && $on !== 'true') return false;
        $host=$this->value('mail','smtp_host',config('mail.mailers.smtp.host'));
        $user=$this->value('mail','smtp_username',config('mail.mailers.smtp.username'));
        $pass=$this->value('mail','smtp_password',config('mail.mailers.smtp.password'));
        $from=$this->value('mail','sender_address',config('mail.from.address'));
        // An explicit admin toggle is required, even when .env contains mail defaults.
        return $on==='true' && (bool)($host && $user && $pass && filter_var($from,FILTER_VALIDATE_EMAIL));
    }
    /** Apply to this execution context; queue workers must call before every send. */
    public function configureForDelivery(): void {
        $enabled=$this->value('mail','smtp_enabled');
        if ($enabled===null) return; // Preserve existing .env-based mailer until Admin opts in.
        if ($enabled!=='true') throw new RuntimeException('SMTP_DISABLED');
        $this->configureMail();
    }
    public function configureMail(): void {
        if (!$this->mailReady()) throw new RuntimeException('SMTP_NOT_CONFIGURED');
        $port=(int)$this->value('mail','smtp_port',config('mail.mailers.smtp.port',587));
        if ($port<1 || $port>65535) throw new RuntimeException('SMTP_INVALID_PORT');
        $scheme=$this->value('mail','smtp_scheme','smtp');
        if (!in_array($scheme,['smtp','smtps'],true)) throw new RuntimeException('SMTP_INVALID_SCHEME');
        config([
            'mail.default'=>'smtp',
            'mail.mailers.smtp.host'=>$this->value('mail','smtp_host',config('mail.mailers.smtp.host')),
            'mail.mailers.smtp.port'=>$port,
            'mail.mailers.smtp.scheme'=>$scheme,
            'mail.mailers.smtp.url'=>null, // prevent MAIL_URL taking precedence
            'mail.mailers.smtp.username'=>$this->value('mail','smtp_username',config('mail.mailers.smtp.username')),
            'mail.mailers.smtp.password'=>$this->value('mail','smtp_password',config('mail.mailers.smtp.password')),
            'mail.from.address'=>$this->value('mail','sender_address',config('mail.from.address')),
            'mail.from.name'=>$this->value('mail','sender_name',config('mail.from.name')),
        ]);
        Mail::purge('smtp');
    }
    public function cashfreeEnvironment(): string {
        $environment=$this->value('cashfree','environment',config('billing.cashfree.environment','sandbox'));
        return $environment==='production'?'production':'sandbox';
    }
    public function cashfreeCredentials(): array {
        $env=$this->cashfreeEnvironment();
        // Legacy env credentials are only valid in their originally configured environment.
        $legacyEnv=(string)config('billing.cashfree.environment','sandbox');
        $legacy=$legacyEnv===$env;
        return [
            'environment'=>$env,
            'app_id'=>$this->value('cashfree',$env.'_app_id',$legacy?config('billing.cashfree.app_id'):null),
            'secret'=>$this->value('cashfree',$env.'_secret',$legacy?config('billing.cashfree.secret'):null),
            'webhook_secret'=>$this->value('cashfree',$env.'_webhook_secret',$legacy?config('billing.cashfree.webhook_secret'):null),
        ];
    }
}
