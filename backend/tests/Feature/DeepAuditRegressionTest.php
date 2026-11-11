<?php
namespace Tests\Feature;
use App\Domain\Auth\OTPHasher;
use App\Models\Exam;
use App\Models\ExamSyllabusVersion;
use App\Models\OtpChallenge;
use App\Models\User;
use App\Models\Role;
use App\Services\Taxonomy\ExamTreeBuilder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class DeepAuditRegressionTest extends TestCase {
    use RefreshDatabase;
    protected function setUp():void {parent::setUp();Queue::fake();}

    public function test_queued_or_failed_whatsapp_otp_cannot_authenticate():void {
        $p=$this->postJson('/api/v1/auth/register/start',[
            'name'=>'Test User','phone'=>'9876543222','password'=>'very-strong-password',
            'password_confirmation'=>'very-strong-password','accepted_terms'=>true
        ])->assertStatus(202)->json('data');
        $c=OtpChallenge::findOrFail($p['challenge_id']);
        $c->code_digest=app(OTPHasher::class)->digest($c->id,1,'123456');$c->save();
        $this->postJson('/api/v1/auth/register/verify',['challenge_id'=>$c->id,'otp'=>'123456'])->assertStatus(422);
        $c->state='failed';$c->save();
        $this->postJson('/api/v1/auth/register/verify',['challenge_id'=>$c->id,'otp'=>'123456'])->assertStatus(422);
        $c->state='accepted';$c->save();
        $this->postJson('/api/v1/auth/register/verify',['challenge_id'=>$c->id,'otp'=>'123456'])->assertOk();
    }
    public function test_resend_counts_towards_daily_budget():void {
        config(['auth_flows.otp_daily_send_limit'=>1]);
        $p=$this->postJson('/api/v1/auth/register/start',[
            'name'=>'Test User','phone'=>'9876543223','password'=>'very-strong-password',
            'password_confirmation'=>'very-strong-password','accepted_terms'=>true
        ])->assertStatus(202)->json('data');
        $this->travel(35)->seconds();
        $this->postJson('/api/v1/auth/otp/resend',['challenge_id'=>$p['challenge_id']])->assertStatus(422);
    }
    public function test_syllabus_revision_prevents_accidental_concurrent_publish():void {
        $this->seed(RolePermissionSeeder::class);
        $u=User::create(['name'=>'Administrator','phone_e164'=>'+919876543224','status'=>'active','phone_verified_at'=>now()]);
        $u->roles()->attach(Role::where('slug','content_manager')->firstOrFail());
        Sanctum::actingAs($u,['admin','student']);
        $this->postJson('/api/v1/admin/exams',['slug'=>'concurrency-test','name_en'=>'Concurrency Test',
            'name_hi'=>'परीक्षा'])->assertCreated();
        $before=$this->getJson('/api/v1/admin/exams/concurrency-test')->assertOk()->json('data.revision');
        $this->postJson('/api/v1/admin/exams/concurrency-test/taxonomy/subjects',[
            'code'=>'maths','name_en'=>'Mathematics','name_hi'=>'गणित','weight_bps'=>10000,
            'easy_pct'=>30,'medium_pct'=>50,'hard_pct'=>20
        ])->assertCreated();
        $after=$this->getJson('/api/v1/admin/exams/concurrency-test')->assertOk()->json('data.revision');
        $this->assertGreaterThan($before,$after);
        $this->postJson('/api/v1/admin/exams/concurrency-test/publish',['expected_revision'=>$before])->assertStatus(409);
    }
    public function test_exam_tree_builder_has_bounded_database_query_count():void {
        $this->seed(\Database\Seeders\DemoExamIsolationSeeder::class);
        $exam=Exam::where('slug','demo-haryana-police')->firstOrFail();
        DB::flushQueryLog();DB::enableQueryLog();
        try{$tree=app(ExamTreeBuilder::class)->working($exam);$queries=DB::getQueryLog();}
        finally{DB::disableQueryLog();DB::flushQueryLog();}
        $this->assertNotEmpty($tree['subjects']);
        $this->assertLessThanOrEqual(6,count($queries),'Tree builder must not issue N+1 queries.');
    }
    public function test_historical_syllabus_model_rejects_content_rewrite():void {
        $this->seed(RolePermissionSeeder::class);
        $u=User::create(['name'=>'Administrator','phone_e164'=>'+919876543225','status'=>'active','phone_verified_at'=>now()]);
        $u->roles()->attach(Role::where('slug','content_manager')->firstOrFail());
        Sanctum::actingAs($u,['admin','student']);
        $this->seed(\Database\Seeders\DemoExamIsolationSeeder::class);
        $exam=Exam::where('slug','demo-haryana-police')->firstOrFail();
        $this->postJson('/api/v1/admin/exams/'.$exam->slug.'/publish',['expected_revision'=>$exam->revision])->assertOk();
        $version=ExamSyllabusVersion::where('exam_id',$exam->id)->firstOrFail();
        $version->snapshot_json='{}';
        $this->expectException(\DomainException::class);
        $version->save();
    }
}
