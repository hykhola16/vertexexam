<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

final class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        $permissions = [
            'dashboard.read' => 'Read authorized admin dashboard aggregates',
            'staff.manage' => 'Provision and manage non-superadmin staff roles',
            'support.read' => 'Read support queue and ticket detail',
            'support.manage' => 'Create and resolve support tickets',
            'content.read' => 'Read website content drafts',
            'content.manage' => 'Draft and publish website content',
            'dynamic_app.read' => 'Preview Android app design drafts and release history',
            'dynamic_app.manage' => 'Edit and validate Android app layout drafts (cannot publish)',
            'dynamic_app.publish' => 'Publish or rollback Android app layouts after review',
            'communications.read' => 'View internal admin notices',
            'communications.manage' => 'Create internal admin notices',
            'system.read' => 'Read internal system readiness',
            'settings.read' => 'Read masked platform configuration',
            'settings.write' => 'Update allowed platform configuration',
            'integrations.manage' => 'Manage provider credentials and send controlled integration tests',
            'audit.read' => 'Read security audit history',
            'media.manage' => 'Upload and download private media',
            'users.read' => 'Read student account details (Part 03 onward)',
            'users.contact.read' => 'View full student phone and email in authorized admin screens; audited access',
            'users.manage' => 'Manage student accounts (Part 03 onward)',
            'users.premium.manage' => 'Grant or revoke audited complimentary student premium access',
            'users.notes.read' => 'Read internal student support notes',
            'users.notes.manage' => 'Create audited private student support notes',
            'users.privacy.review' => 'Review student privacy and deletion requests without deleting data',
            'users.export' => 'Export a bounded, masked student directory with mandatory audit reason',
            'exams.read' => 'View exam and syllabus management',
            'exams.manage' => 'Manage exam-scoped taxonomy and publish syllabi',
            'questions.manage' => 'Create and edit exam-scoped questions',
            'questions.read' => 'View question bank and patterns',
            'questions.review' => 'Approve and reject questions and publish marking patterns',
            'questions.import' => 'Stage and commit validated question imports',
            'questions.batch_publish' => 'Publish structurally valid imported questions in bulk (not independently verified)',
            'tests.manage' => 'Create and publish exam-scoped mock tests and live schedules',
            'tests.read' => 'Read mock versions and validated paper previews',
            'results.read' => 'Read finalized scores and result analytics',
            'results.release' => 'Set result and leaderboard release policies',
            'results.correct' => 'Audited answer key correction and dispute handling',
            'learning.read' => 'Inspect per-exam weakness analysis and engine status',
            'learning.manage' => 'Configure and recompute versioned weakness intelligence',
            'billing.read' => 'View billing reports and reconciliation',
            'billing.manage' => 'Manage audited website and Google Play billing plan mappings',
            'gsm.manage' => 'Manage Gram Shiksha Mission (Part 16 onward)',
        ];
        foreach ($permissions as $slug => $description) {
            Permission::query()->updateOrCreate(['slug'=>$slug],['description'=>$description]);
        }
        $roleGrants = [
            'super_admin' => [], // User::hasPermission explicitly bypasses for active super admin.
            'content_manager' => ['dashboard.read','content.read','content.manage','dynamic_app.read','dynamic_app.manage','exams.read','exams.manage','questions.manage','questions.read','questions.import','tests.manage','tests.read','results.read','learning.read','learning.manage','media.manage'],
            'test_manager' => ['dashboard.read','tests.manage','tests.read','questions.read','exams.read','results.read','results.release','learning.read'],
            'question_reviewer' => ['dashboard.read','exams.read','questions.read','questions.review','tests.read','results.read','results.correct'],
            'support' => ['dashboard.read','users.read','users.contact.read','users.notes.read','users.notes.manage','support.read','support.manage','results.read','learning.read'],
            'finance' => ['dashboard.read','users.read','billing.read'],
            'gsm_manager' => ['dashboard.read','users.read','gsm.manage'],
            'system_operator' => ['dashboard.read','dynamic_app.read','communications.read','communications.manage','exams.read','system.read','settings.read','audit.read','media.manage'],
        ];
        foreach ($roleGrants as $slug => $grants) {
            $role = Role::query()->firstOrCreate(['slug'=>$slug],['name'=>str_replace('_',' ',ucwords($slug,'_'))]);
            $ids = Permission::query()->whereIn('slug',$grants)->pluck('id')->all();
            $role->permissions()->sync($ids);
        }
    }
}
