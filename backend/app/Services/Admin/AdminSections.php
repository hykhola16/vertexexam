<?php
namespace App\Services\Admin;

use App\Models\User;

/** Central access manifest. Navigation is informative; API authorization remains authoritative. */
final class AdminSections
{
    private const SECTIONS = [
        ['id'=>'dashboard','title'=>'Dashboard','icon'=>'layout-dashboard','permission'=>'dashboard.read','kind'=>'native','status'=>'active'],
        ['id'=>'appbuilder','title'=>'App Builder Pro','icon'=>'panels-top-left','permission'=>'dynamic_app.read','kind'=>'editor','page'=>'app-builder-admin','status'=>'active'],
        ['id'=>'students','title'=>'Students Management','icon'=>'users','permission'=>'users.read','kind'=>'editor','page'=>'student-management-admin','status'=>'active'],
        ['id'=>'exams','title'=>'Exams & Syllabus','icon'=>'book-open','permission'=>'exams.read','kind'=>'editor','page'=>'exam-syllabus-admin','status'=>'active'],
        ['id'=>'questions','title'=>'Question Bank','icon'=>'file-question','permission'=>'questions.read','kind'=>'editor','page'=>'question-bank-admin','status'=>'active'],
        ['id'=>'mocks','title'=>'Mock & Live Tests','icon'=>'clipboard-list','permission'=>'tests.read','kind'=>'editor','page'=>'mock-builder-admin','status'=>'active'],
        ['id'=>'weakness','title'=>'Weakness Intelligence','icon'=>'target','permission'=>'learning.read','kind'=>'editor','page'=>'weakness-admin','status'=>'active'],
        ['id'=>'practice','title'=>'Smart Practice','icon'=>'brain-circuit','permission'=>'learning.read','kind'=>'editor','page'=>'practice-admin','status'=>'active'],
        ['id'=>'recovery','title'=>'Recovery & Revision','icon'=>'calendar-clock','permission'=>'learning.read','kind'=>'editor','page'=>'recovery-admin','status'=>'active'],
        ['id'=>'results','title'=>'Results & Analytics','icon'=>'chart-no-axes-column','permission'=>'results.read','kind'=>'editor','page'=>'result-analytics-admin','status'=>'active'],
        ['id'=>'billing','title'=>'Plans & Billing','icon'=>'credit-card','permission'=>'billing.read','kind'=>'api','status'=>'active'],
        ['id'=>'gsm','title'=>'GSM Villages','icon'=>'map-pin','permission'=>'gsm.manage','kind'=>'editor','page'=>'gsm-admin','status'=>'active'],
        ['id'=>'communications','title'=>'Communications','icon'=>'bell','permission'=>'communications.read','kind'=>'native','status'=>'internal_only'],
        ['id'=>'integrations','title'=>'Integration Settings','icon'=>'plug','permission'=>'settings.read','kind'=>'editor','page'=>'integrations-admin','status'=>'active'],
        ['id'=>'branding','title'=>'Website Branding','icon'=>'palette','permission'=>'settings.read','kind'=>'editor','page'=>'website-branding-admin','status'=>'active'],
        ['id'=>'content','title'=>'Website Content Manager','icon'=>'files','permission'=>'content.read','kind'=>'editor','page'=>'website-content-admin','status'=>'active'],
        ['id'=>'support','title'=>'Support & Security','icon'=>'shield-check','permission'=>'support.read','kind'=>'native','status'=>'active'],
        ['id'=>'operations','title'=>'System Operations','icon'=>'server','permission'=>'system.read','kind'=>'native','status'=>'active'],
    ];

    public static function visible(User $user): array
    {
        return array_values(array_map(static function(array $section) use($user):array {
            $managePermission = match ($section['id']) {
                'students'=>'users.manage','exams'=>'exams.manage','questions'=>'questions.manage',
                'mocks'=>'tests.manage','weakness','practice','recovery'=>'learning.manage',
                'results'=>'results.correct','content'=>'content.manage','support'=>'support.manage',
                'communications'=>'communications.manage','operations'=>null,
                'appbuilder'=>'dynamic_app.manage','billing'=>'billing.manage','gsm'=>'gsm.manage','integrations'=>'integrations.manage','branding'=>'settings.write',default=>null
            };
            $section['can_manage'] = $managePermission !== null && $user->hasPermission($managePermission);
            return $section;
        }, array_filter(self::SECTIONS, static fn(array $section):bool=>
            $user->hasPermission($section['permission']) || ($section['id']==='support' && (
                $user->hasPermission('staff.manage') || $user->hasPermission('audit.read')
            )))));
    }

    public static function labels(): array { return array_column(self::SECTIONS,'title','id'); }
}
