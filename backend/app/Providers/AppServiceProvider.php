<?php
namespace App\Providers;
use App\Domain\Auth\Contracts\OtpDeliveryProvider;
use App\Services\Auth\Msg91WhatsAppProvider;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
final class AppServiceProvider extends ServiceProvider {
    public function register(): void {$this->app->bind(OtpDeliveryProvider::class,Msg91WhatsAppProvider::class);}
    public function boot(): void {
        RateLimiter::for('public-health',fn(Request $r)=>Limit::perMinute(60)->by($r->ip()));
        RateLimiter::for('gsm-public',fn(Request $r)=>Limit::perMinute(120)->by('gsm:'.$r->ip()));
        RateLimiter::for('admin-api',fn(Request $r)=>[
            Limit::perMinute(120)->by('admin:'.($r->user()?->id ?? $r->ip())),
            Limit::perMinute($r->isMethod('GET') ? 120 : 30)->by('action:'.($r->isMethod('GET') ? 'read:' : 'write:').($r->user()?->id ?? $r->ip())),
        ]);
        RateLimiter::for('auth-public',fn(Request $r)=>[
            Limit::perMinute(12)->by('ip:'.$r->ip()),
            Limit::perMinute(5)->by('id:'.hash('sha256',(string)($r->input('phone')??$r->input('identifier')??$r->input('challenge_id')??$r->ip()))),
        ]);
        RateLimiter::for('auth-password',fn(Request $r)=>[
            Limit::perMinute(10)->by('ip:'.$r->ip()),
            Limit::perMinute(5)->by('id:'.hash('sha256',(string)$r->input('identifier'))),
        ]);
        RateLimiter::for('student-api',fn(Request $r)=>Limit::perMinute(120)->by((string)($r->user()?->id??$r->ip())));
    }
}
