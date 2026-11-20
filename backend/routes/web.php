<?php
use Illuminate\Support\Facades\Route;
use App\Services\WebsiteBrandingHtml;

// Part 13: public SEO website and private student SPA, served on the SAME origin as /api/v1.
// Static assets live in backend/public/assets and are synced from /web by scripts/sync_part13_web.py.
// No student identity or result data is server-rendered to anonymous visitors.
Route::get('/', fn() => app(WebsiteBrandingHtml::class)->render(public_path('index.html'), true));
Route::redirect('/index', '/', 301);
// Stable Google Play policy URLs. Keep the old legal pages as the canonical
// source while exposing explicit, human-readable deletion endpoints.
Route::redirect('/privacy-policy', '/privacy', 301);
Route::redirect('/delete-account', '/account-deletion', 301);
Route::redirect('/delete-data', '/data-deletion', 301);
// Only separately published, sanitized informational pages are routable.
Route::get('/pages/{slug}', \App\Http\Controllers\Api\V1\PublicCmsPageController::class)
    ->where('slug','[a-z][a-z0-9-]{2,59}');
Route::get('/student', function () {
    return response()->file(public_path('student.html'), [
        'Content-Type'=>'text/html; charset=UTF-8',
        'Cache-Control'=>'no-store, private',
        'X-Robots-Tag'=>'noindex, nofollow',
        'X-Content-Type-Options'=>'nosniff',
    ]);
});

// GSM is a public website module. Android does not contain these landing/checkout screens.
Route::get('/gsm',fn()=>app(WebsiteBrandingHtml::class)->render(public_path('gsm/index.html')));
Route::redirect('/gsm/index', '/gsm', 301);
Route::get('/gsm/register',fn()=>response()->file(public_path('gsm/register.html'),['Content-Type'=>'text/html; charset=UTF-8','Cache-Control'=>'no-store, private','X-Content-Type-Options'=>'nosniff']));
Route::get('/gsm/dashboard',fn()=>response()->file(public_path('gsm/register.html'),['Content-Type'=>'text/html; charset=UTF-8','Cache-Control'=>'no-store, private','X-Robots-Tag'=>'noindex, nofollow','X-Content-Type-Options'=>'nosniff']));

// Extensionless routes for every top-level static page. Direct *.html requests
// are permanently redirected by public/.htaccess before reaching Laravel.
Route::get('/{page}', function (string $page) {
    $pages = [
        'about', 'admin', 'app-builder-admin', 'attempt-player-dev', 'cancellation', 'contact',
        'account-deletion', 'data-deletion', 'data-rights', 'delivery', 'exam-syllabus-admin', 'exams', 'features',
        'foundation-preview', 'grievance', 'gsm-admin', 'help',
        'integrations-admin', 'mock-builder-admin', 'practice-admin', 'practice-center-dev', 'pricing',
        'privacy', 'question-bank-admin', 'recovery-admin', 'recovery-revision',
        'refunds', 'result-analytics-admin', 'terms', 'weakness-admin', 'website-branding-admin', 'website-content-admin', 'student-management-admin',
    ];

    abort_unless(in_array($page, $pages, true), 404);

    $private = $page === 'admin' || str_ends_with($page, '-admin') || str_contains($page, '-dev');

    if (!$private) return app(WebsiteBrandingHtml::class)->render(public_path($page.'.html'));

    return response()->file(public_path($page.'.html'), [
        'Content-Type'=>'text/html; charset=UTF-8',
        'Cache-Control'=>$private ? 'no-store, private' : 'public, max-age=300',
        'X-Robots-Tag'=>$private ? 'noindex, nofollow' : 'index, follow',
        'X-Content-Type-Options'=>'nosniff',
    ]);
})->where('page', '[a-z0-9-]+');
