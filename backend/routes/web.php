<?php
use Illuminate\Support\Facades\Route;

// Part 13: public SEO website and private student SPA, served on the SAME origin as /api/v1.
// Static assets live in backend/public/assets and are synced from /web by scripts/sync_part13_web.py.
// No student identity or result data is server-rendered to anonymous visitors.
Route::get('/', function () {
    return response()->file(public_path('index.html'), [
        'Content-Type'=>'text/html; charset=UTF-8',
        'Cache-Control'=>'public, max-age=300',
        'X-Content-Type-Options'=>'nosniff',
    ]);
});
Route::redirect('/index', '/', 301);
Route::get('/student', function () {
    return response()->file(public_path('student.html'), [
        'Content-Type'=>'text/html; charset=UTF-8',
        'Cache-Control'=>'no-store, private',
        'X-Robots-Tag'=>'noindex, nofollow',
        'X-Content-Type-Options'=>'nosniff',
    ]);
});

// GSM is a public website module. Android does not contain these landing/checkout screens.
Route::get('/gsm',fn()=>response()->file(public_path('gsm/index.html'),['Content-Type'=>'text/html; charset=UTF-8','Cache-Control'=>'public, max-age=300','X-Content-Type-Options'=>'nosniff']));
Route::redirect('/gsm/index', '/gsm', 301);
Route::get('/gsm/register',fn()=>response()->file(public_path('gsm/register.html'),['Content-Type'=>'text/html; charset=UTF-8','Cache-Control'=>'no-store, private','X-Content-Type-Options'=>'nosniff']));
Route::get('/gsm/dashboard',fn()=>response()->file(public_path('gsm/register.html'),['Content-Type'=>'text/html; charset=UTF-8','Cache-Control'=>'no-store, private','X-Robots-Tag'=>'noindex, nofollow','X-Content-Type-Options'=>'nosniff']));

// Extensionless routes for every top-level static page. Direct *.html requests
// are permanently redirected by public/.htaccess before reaching Laravel.
Route::get('/{page}', function (string $page) {
    $pages = [
        'about', 'admin', 'attempt-player-dev', 'cancellation', 'contact',
        'data-rights', 'delivery', 'exam-syllabus-admin', 'exams', 'features',
        'foundation-preview', 'grievance', 'gsm-admin', 'help',
        'mock-builder-admin', 'practice-admin', 'practice-center-dev', 'pricing',
        'privacy', 'question-bank-admin', 'recovery-admin', 'recovery-revision',
        'refunds', 'result-analytics-admin', 'terms', 'weakness-admin',
    ];

    abort_unless(in_array($page, $pages, true), 404);

    $private = $page === 'admin' || str_ends_with($page, '-admin') || str_contains($page, '-dev');

    return response()->file(public_path($page.'.html'), [
        'Content-Type'=>'text/html; charset=UTF-8',
        'Cache-Control'=>$private ? 'no-store, private' : 'public, max-age=300',
        'X-Robots-Tag'=>$private ? 'noindex, nofollow' : 'index, follow',
        'X-Content-Type-Options'=>'nosniff',
    ]);
})->where('page', '[a-z0-9-]+');
