<?php
namespace Tests\Feature;
use App\Domain\Recovery\RecoveryRules;
use App\Models\{RecoveryRuleVersion,Role,User};
use Database\Seeders\{RecoveryRuleSeeder,RolePermissionSeeder};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
/** Must be run with real Laravel/MySQL; NOT claimed to pass in source-only environment. */
final class RecoveryPart11Test extends TestCase {
    use RefreshDatabase;
    private User $student;private User $admin;
    protected function setUp():void {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->seed(RecoveryRuleSeeder::class);
        $this->student=User::create(['name'=>'Recovery Learner','phone_e164'=>'+919988889111',
            'status'=>'active','phone_verified_at'=>now(),'password'=>'TestStrong!234']);
        DB::table('gsm_student_addresses')->insert([
            'user_id'=>$this->student->id,'area'=>'other','other_state'=>'Delhi','other_district'=>'New Delhi',
            'created_at'=>now(),'updated_at'=>now(),
        ]);
        $this->admin=User::create(['name'=>'Recovery Manager','phone_e164'=>'+919988889112',
            'status'=>'active','phone_verified_at'=>now(),'password'=>'TestStrong!234']);
        $this->admin->roles()->attach(Role::where('slug','content_manager')->firstOrFail()->id);
    }
    public function test_unauthenticated_student_recovery_routes_are_protected():void {
        $this->getJson('/api/v1/exams/unknown/recovery')->assertUnauthorized();
        $this->postJson('/api/v1/exams/unknown/recovery/sessions',['concept_id'=>1,'mode'=>'recovery'])
            ->assertUnauthorized();
        $this->getJson('/api/v1/student/recovery/sessions/1/result')->assertUnauthorized();
        $this->getJson('/api/v1/student/recovery/sessions/1/review/1')->assertUnauthorized();
    }
    public function test_student_cannot_access_admin_recovery_operations():void {
        Sanctum::actingAs($this->student,['student']);
        $this->getJson('/api/v1/admin/recovery/rules')->assertForbidden();
        $this->postJson('/api/v1/admin/recovery/rules/draft',['rules'=>RecoveryRules::DEFAULTS])
            ->assertForbidden();
        $this->getJson('/api/v1/student/recovery/sessions/999/result')->assertNotFound();
    }
    public function test_admin_versioned_rules_and_read_perms():void {
        Sanctum::actingAs($this->admin,['admin']);
        $this->getJson('/api/v1/admin/recovery/overview')->assertOk();
        $this->getJson('/api/v1/admin/recovery/rules')->assertOk();
        $rules=RecoveryRules::DEFAULTS;$rules['verification_pass_bps']=8500;
        $this->postJson('/api/v1/admin/recovery/rules/draft',['rules'=>$rules])
            ->assertCreated()->assertJsonPath('data.version',2);
        $this->postJson('/api/v1/admin/recovery/rules/2/publish',[])->assertOk()
            ->assertJsonPath('data.status','published');
        $this->assertDatabaseHas('recovery_rule_versions',['version'=>1,'status'=>'superseded']);
        $this->assertSame(8500,RecoveryRuleVersion::where('status','published')->firstOrFail()->rules_json['verification_pass_bps']);
    }
    public function test_recovery_requires_valid_exam_and_pattern():void {
        Sanctum::actingAs($this->student,['student']);
        $this->postJson('/api/v1/exams/unknown/recovery/sessions',[
            'concept_id'=>1,'mode'=>'recovery'])->assertNotFound();
        $this->postJson('/api/v1/exams/unknown/recovery/sessions',[
            'concept_id'=>1,'mode'=>'test'])->assertNotFound();
    }
}
