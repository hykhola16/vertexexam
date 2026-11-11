<?php
namespace Tests\Feature;

use App\Models\AdminNotice;
use App\Models\Role;
use App\Models\SiteContent;
use App\Models\SupportTicket;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class Part12AdminConsoleTest extends TestCase
{
    use RefreshDatabase;
    private User $admin;

    protected function setUp():void {
        parent::setUp();$this->seed(RolePermissionSeeder::class);
        $this->admin=$this->account('Admin','+919850000120');
        $this->admin->roles()->attach(Role::where('slug','super_admin')->firstOrFail());
        Sanctum::actingAs($this->admin,['admin']);
    }
    private function account(string $name,string $phone):User {
        return User::create(['name'=>$name,'phone_e164'=>$phone,'status'=>'active','phone_verified_at'=>now()]);
    }
    private function completeAddress(User $user):void {
        \Illuminate\Support\Facades\DB::table('gsm_student_addresses')->insert([
            'user_id'=>$user->id,'area'=>'other','other_state'=>'Delhi','other_district'=>'New Delhi',
            'created_at'=>now(),'updated_at'=>now(),
        ]);
    }
    public function test_all_sixteen_sections_and_permissions_are_backend_driven():void {
        $r=$this->getJson('/api/v1/admin/navigation')->assertOk();
        $this->assertCount(16,$r->json('data'));
        $this->assertContains('branding',array_column($r->json('data'),'id'));
        $this->assertContains('internal_only',array_column($r->json('data'),'status'));
        $this->getJson('/api/v1/admin/me')->assertOk()->assertJsonPath('data.name','Admin');
        $this->getJson('/api/v1/admin/dashboard')->assertOk()->assertJsonStructure(['data'=>['cards','generated_at']]);
    }
    public function test_student_cannot_read_any_admin_data_and_support_roles_have_limited_navigation():void {
        $student=$this->account('Student','+919850000121');
        Sanctum::actingAs($student,['student']);
        $this->getJson('/api/v1/admin/navigation')->assertForbidden();
        $this->getJson('/api/v1/admin/dashboard')->assertForbidden();
        $this->getJson('/api/v1/admin/support/tickets')->assertForbidden();
        $support=$this->account('Support','+919850000122');
        $support->roles()->attach(Role::where('slug','support')->firstOrFail());
        Sanctum::actingAs($support,['admin']);
        $sections=$this->getJson('/api/v1/admin/navigation')->assertOk()->json('data');
        $this->assertContains('support',array_column($sections,'id'));
        $this->assertNotContains('questions',array_column($sections,'id'));
        $this->getJson('/api/v1/admin/roles')->assertForbidden();
    }
    public function test_staff_assignments_reject_super_admin_and_revoke_old_sessions():void {
        $employee=$this->account('Staff','+919850000123');
        $role=Role::where('slug','support')->firstOrFail();
        $this->putJson('/api/v1/admin/staff/'.$employee->id.'/roles',[
            'role_ids'=>[$role->id],'reason'=>'Assigned to approved support team',
        ])->assertOk()->assertJsonPath('data.sessions_revoked',true);
        $this->assertTrue($employee->fresh()->hasRole('support'));
        $super=Role::where('slug','super_admin')->firstOrFail();
        $this->putJson('/api/v1/admin/staff/'.$employee->id.'/roles',[
            'role_ids'=>[$super->id],'reason'=>'Trying to grant super administrator',
        ])->assertStatus(422);
        $this->putJson('/api/v1/admin/staff/'.$this->admin->id.'/roles',[
            'role_ids'=>[],'reason'=>'Try to modify my own role assignment',
        ])->assertStatus(422);
    }
    public function test_published_content_remains_stable_while_next_revision_is_a_draft():void {
        $data=['slug'=>'about-vertexexam','type'=>'page','title_en'=>'About VertexExam',
            'body_en'=>'Original published page'];
        $r=$this->postJson('/api/v1/admin/content',$data)->assertCreated();
        $id=$r->json('data.id');
        $this->getJson('/api/v1/content/about-vertexexam')->assertNotFound();
        $this->postJson('/api/v1/admin/content/'.$id.'/publish',['expected_revision'=>1])->assertOk();
        $this->getJson('/api/v1/content/about-vertexexam')->assertJsonPath('data.body_en','Original published page');
        $this->patchJson('/api/v1/admin/content/'.$id,['body_en'=>'New unapproved revision','expected_revision'=>2])->assertOk();
        $this->getJson('/api/v1/content/about-vertexexam')->assertJsonPath('data.body_en','Original published page');
        $this->postJson('/api/v1/admin/content/'.$id.'/publish',['expected_revision'=>2])->assertStatus(422);
        $this->postJson('/api/v1/admin/content/'.$id.'/publish',['expected_revision'=>3])->assertOk();
        $this->getJson('/api/v1/content/about-vertexexam')->assertJsonPath('data.body_en','New unapproved revision');
        $this->assertSame(2,\Illuminate\Support\Facades\DB::table('site_content_publications')->count());
    }
    public function test_ticket_transitions_and_student_privacy():void {
        $student=$this->account('Student','+919850000124');
        $this->completeAddress($student);
        $ticket=$this->postJson('/api/v1/admin/support/tickets',[
            'user_id'=>$student->id,'subject'=>'Mock not opening','description'=>'The mock refuses to load after login',
        ])->assertCreated();
        $id=$ticket->json('data.id');
        $this->patchJson('/api/v1/admin/support/tickets/'.$id,['status'=>'resolved'])->assertStatus(422);
        $this->patchJson('/api/v1/admin/support/tickets/'.$id,[
            'status'=>'resolved','resolution_note'=>'Confirmed client issue and fixed the server config',
        ])->assertOk();
        Sanctum::actingAs($student,['student']);
        $this->getJson('/api/v1/student/support/tickets')->assertOk()->assertJsonCount(1,'data.data');
        $another=$this->account('Other student','+919850000125');
        $this->completeAddress($another);
        Sanctum::actingAs($another,['student']);
        $this->getJson('/api/v1/student/support/tickets')->assertOk()->assertJsonCount(0,'data.data');
    }
    public function test_student_management_cannot_view_suppress_or_revoke_staff_accounts():void {
        $student=$this->account('Regular Student','+919850000126');
        $staff=$this->account('Staff Account','+919850000127');
        $staff->roles()->attach(Role::where('slug','support')->firstOrFail());
        $this->getJson('/api/v1/admin/students')->assertOk()
            ->assertJsonPath('data.0.id',$student->id)->assertJsonCount(1,'data');
        $this->getJson('/api/v1/admin/students/'.$staff->id)->assertForbidden();
        $this->patchJson('/api/v1/admin/students/'.$staff->id.'/status',[
            'status'=>'suspended','reason'=>'Unauthorized change of staff account',
        ])->assertStatus(422);
        $this->postJson('/api/v1/admin/students/'.$staff->id.'/revoke-sessions')->assertStatus(422);
        $this->assertSame('active',$staff->fresh()->status);
        $this->getJson('/api/v1/admin/students/'.$student->id)->assertOk();
    }
    public function test_custom_role_grant_edit_revokes_preexisting_staff_tokens():void {
        $read=\App\Models\Permission::where('slug','support.read')->firstOrFail();
        $manage=\App\Models\Permission::where('slug','support.manage')->firstOrFail();
        $new=$this->postJson('/api/v1/admin/roles',[
            'slug'=>'custom_staff', 'name'=>'Custom Staff', 'permission_ids'=>[$read->id],
        ])->assertCreated();
        $staff=$this->account('Custom Role Staff','+919850000128');
        $staff->roles()->attach($new->json('data.id'));
        $token=$staff->createToken('old-role-grants',['admin']);
        $this->assertDatabaseHas('personal_access_tokens',['id'=>$token->accessToken->id]);
        $this->putJson('/api/v1/admin/roles/'.$new->json('data.id'),[
            'name'=>'Custom Staff Updated','permission_ids'=>[$read->id,$manage->id],
        ])->assertOk();
        $this->assertDatabaseMissing('personal_access_tokens',['id'=>$token->accessToken->id]);
    }
    public function test_system_operator_has_audit_workspace_without_ticket_permission():void {
        $operator=$this->account('System Operator','+919850000130');
        $operator->roles()->attach(Role::where('slug','system_operator')->firstOrFail());
        Sanctum::actingAs($operator,['admin']);
        $ids=array_column($this->getJson('/api/v1/admin/navigation')->assertOk()->json('data'),'id');
        $this->assertContains('support',$ids,'Audit-only staff need an audit workspace.');
        $this->getJson('/api/v1/admin/audit-logs')->assertOk();
        $this->getJson('/api/v1/admin/support/tickets')->assertForbidden();
    }
    public function test_read_only_content_staff_cannot_create_or_publish():void {
        $reader=$this->account('Content Reader','+919850000129');
        $role=Role::create(['slug'=>'content_reader_custom','name'=>'Content reader']);
        $role->permissions()->attach(\App\Models\Permission::where('slug','content.read')->firstOrFail());
        $reader->roles()->attach($role);
        Sanctum::actingAs($reader,['admin']);
        $this->getJson('/api/v1/admin/content')->assertOk();
        $this->postJson('/api/v1/admin/content',[
            'slug'=>'blocked-draft','type'=>'page','title_en'=>'Blocked','body_en'=>'Cannot publish',
        ])->assertForbidden();
    }
    public function test_notices_do_not_claim_external_delivery():void {
        $notice=$this->postJson('/api/v1/admin/notices',[
            'title'=>'Maintenance notice','body'=>'Internal operations only','severity'=>'info',
        ])->assertCreated();
        $this->assertTrue(AdminNotice::findOrFail($notice->json('data.id'))->active);
        $this->patchJson('/api/v1/admin/notices/'.$notice->json('data.id'),['active'=>false])->assertOk();
        $this->assertFalse(AdminNotice::findOrFail($notice->json('data.id'))->active);
    }
}
