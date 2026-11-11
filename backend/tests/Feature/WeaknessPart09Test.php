<?php
namespace Tests\Feature;

use App\Domain\Weakness\WeaknessEstimator;
use App\Models\{Exam,ExamSyllabusVersion,Role,User,WeaknessAnalysisRun,WeaknessConceptScore};
use App\Services\Weakness\WeaknessAnalysisService;
use Database\Seeders\{BillingPlanSeeder,RolePermissionSeeder,WeaknessEngineSeeder};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Real Laravel DB/API contract regression: run on the configured MySQL test database.
 * Coverage of actual frozen result ingestion is complemented by Part 08 result tests.
 */
final class WeaknessPart09Test extends TestCase {
    use RefreshDatabase;
    private User $student;private User $other;private User $admin;
    protected function setUp():void {
        parent::setUp();$this->seed(RolePermissionSeeder::class);$this->seed(WeaknessEngineSeeder::class);$this->seed(BillingPlanSeeder::class);
        $this->student=User::create(['name'=>'Weakness Learner','phone_e164'=>'+919888880801',
            'status'=>'active','phone_verified_at'=>now(),'password'=>'TestStrong!234']);
        $this->other=User::create(['name'=>'Other Learner','phone_e164'=>'+919888880802',
            'status'=>'active','phone_verified_at'=>now(),'password'=>'TestStrong!234']);
        $plan=DB::table('billing_plans')->value('id');
        foreach([$this->student,$this->other] as $index=>$user)DB::table('billing_purchases')->insert([
            'user_id'=>$user->id,'billing_plan_id'=>$plan,'provider'=>'test',
            'provider_ref_hash'=>hash('sha256','weakness-part09-premium-'.$index),
            'status'=>'active','expires_at'=>now()->addMonth(),'last_verified_at'=>now(),
            'created_at'=>now(),'updated_at'=>now(),
        ]);
        $this->admin=User::create(['name'=>'Learning Admin','phone_e164'=>'+919888880803',
            'status'=>'active','phone_verified_at'=>now(),'password'=>'TestStrong!234']);
        $this->admin->roles()->attach(Role::where('slug','content_manager')->firstOrFail()->id);
    }
    private function exam(string $slug):Exam {
        $exam=Exam::create(['slug'=>$slug,'name_en'=>$slug,'name_hi'=>'परीक्षा','status'=>'draft']);
        $snapshot=['exam'=>['id'=>$exam->id,'slug'=>$slug],
            'subjects'=>[['id'=>1000+$exam->id,'name_en'=>'Mathematics','name_hi'=>'गणित','weight_bps'=>10000,
                'masters'=>[['id'=>2000+$exam->id,'weight_bps'=>10000,'categories'=>[
                    ['id'=>3000+$exam->id,'weight_bps'=>10000,'concepts'=>[
                        ['id'=>4000+$exam->id,'weight_bps'=>10000,'name_en'=>'Percentage','name_hi'=>'प्रतिशत']]]]]]]],
            'prerequisites'=>[]];
        $json=json_encode($snapshot,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
        $syllabus=ExamSyllabusVersion::create(['exam_id'=>$exam->id,'version'=>1,'state'=>'published',
            'snapshot_json'=>$json,'snapshot_sha256'=>hash('sha256',$json),'published_at'=>now('UTC')]);
        $exam->status='published';$exam->published_syllabus_version_id=$syllabus->id;$exam->save();
        return $exam;
    }
    private function student(User $u):void {
        DB::table('gsm_student_addresses')->insertOrIgnore([
            'user_id'=>$u->id,'area'=>'other','other_state'=>'Delhi','other_district'=>'New Delhi',
            'created_at'=>now(),'updated_at'=>now(),
        ]);
        Sanctum::actingAs($u,['student']);
    }
    private function admin():void {Sanctum::actingAs($this->admin,['admin','student']);}
    public function test_student_receives_unknown_not_a_fake_weakness_when_no_results():void {
        $exam=$this->exam('p9-no-evidence');$this->student($this->student);
        $url='/api/v1/exams/'.$exam->slug.'/weakness';
        $this->getJson($url)->assertStatus(202)->assertJsonPath('data.status','refresh_required');
        $this->getJson($url)->assertOk()->assertJsonPath('data.status','ready')
            ->assertJsonPath('data.data.profiles.0.severity','unknown')
            ->assertJsonPath('data.data.profiles.0.independent_questions',0)
            ->assertJsonPath('data.data.coverage_bps',0);
        $this->assertDatabaseCount('weakness_analysis_runs',1);
        $this->assertDatabaseCount('weakness_concept_scores',1);
        $this->getJson($url.'/concepts/'.(4000+$exam->id))->assertOk();
        $this->getJson($url.'/concepts/999999')->assertNotFound();
        $this->getJson($url.'/priorities')->assertOk();
        $this->getJson($url.'/subjects')->assertOk();
    }
    public function test_cross_student_and_cross_exam_weakness_are_never_merged():void {
        $a=$this->exam('p9-police');$b=$this->exam('p9-groupd');
        $this->student($this->student);
        $this->getJson('/api/v1/exams/'.$a->slug.'/weakness')->assertStatus(202);
        $this->getJson('/api/v1/exams/'.$b->slug.'/weakness')->assertStatus(202);
        $this->student($this->other);
        $this->getJson('/api/v1/exams/'.$a->slug.'/weakness')->assertStatus(202);
        $this->assertDatabaseCount('student_exam_weakness_profiles',3);
        $runs=WeaknessAnalysisRun::orderBy('id')->get();
        $this->assertNotEquals($runs[0]->exam_id,$runs[1]->exam_id);
        $this->assertNotEquals($runs[0]->user_id,$runs[2]->user_id);
        $this->assertDatabaseCount('weakness_concept_scores',3);
    }
    public function test_admin_permissions_and_rules_publish_are_versioned():void {
        $e=$this->exam('p9-rules');$this->student($this->student);
        $this->getJson('/api/v1/exams/'.$e->slug.'/weakness')->assertStatus(202);
        $this->getJson('/api/v1/admin/weakness/rules')->assertForbidden();
        $this->postJson('/api/v1/admin/weakness/recompute',[
            'user_id'=>$this->other->id,'exam_id'=>$e->id])->assertForbidden();
        $this->admin();
        $rules=WeaknessEstimator::DEFAULTS;$rules['minimum_independent_questions']=7;
        $this->postJson('/api/v1/admin/weakness/rules/draft',['rules'=>$rules])
            ->assertCreated()->assertJsonPath('data.version',2);
        $this->postJson('/api/v1/admin/weakness/rules/2/publish',[])
            ->assertOk()->assertJsonPath('data.status','published');
        $this->assertDatabaseHas('weakness_engine_versions',['version'=>1,'status'=>'superseded']);
        $this->admin();$this->postJson('/api/v1/admin/weakness/recompute',[
            'user_id'=>$this->student->id,'exam_id'=>$e->id])->assertOk();
        $this->assertDatabaseCount('weakness_analysis_runs',2);
        $this->assertSame(2,(int)WeaknessConceptScore::count());
        $this->student($this->student);
        $this->getJson('/api/v1/exams/'.$e->slug.'/weakness')->assertOk()
            ->assertJsonPath('data.engine_version',2);
    }
    public function test_same_day_no_evidence_recompute_is_idempotent():void {
        $exam=$this->exam('p9-repeatable');$this->student($this->student);
        $url='/api/v1/exams/'.$exam->slug.'/weakness';
        $this->getJson($url)->assertStatus(202);
        $before=WeaknessAnalysisRun::firstOrFail();
        $this->admin();
        $this->postJson('/api/v1/admin/weakness/recompute',[
            'user_id'=>$this->student->id,'exam_id'=>$exam->id])
            ->assertOk()->assertJsonPath('data.run_id',$before->id);
        $after=WeaknessAnalysisRun::firstOrFail();
        $this->assertSame($before->report_sha256,$after->report_sha256);
        $this->assertDatabaseCount('weakness_analysis_runs',1);
    }
    public function test_stored_report_integrity_failure_blocks_student_read():void {
        $exam=$this->exam('p9-integrity');$this->student($this->student);
        $url='/api/v1/exams/'.$exam->slug.'/weakness';
        $this->getJson($url)->assertStatus(202);
        $this->getJson($url)->assertOk();
        // Simulate a direct database corruption bypassing Eloquent immutability guards.
        \Illuminate\Support\Facades\DB::table('weakness_analysis_runs')->update(['report_json'=>'{}']);
        $this->getJson($url)->assertStatus(422)
            ->assertJsonPath('error','WEAKNESS_REPORT_INTEGRITY_FAILED');
    }
    public function test_invalid_admin_numeric_parameters_are_not_dispatched():void {
        $this->admin();
        $this->getJson('/api/v1/admin/weakness/users/not-a-number/exams/missing')->assertNotFound();
        $this->postJson('/api/v1/admin/weakness/rules/not-a-number/publish',[])->assertNotFound();
    }
    public function test_impossible_versioned_rules_are_rejected_without_a_draft():void {
        $this->admin();
        $rules=WeaknessEstimator::DEFAULTS;
        $rules['minimum_distinct_tests']=$rules['minimum_independent_questions']+1;
        $this->postJson('/api/v1/admin/weakness/rules/draft',['rules'=>$rules])->assertStatus(409)
            ->assertJsonPath('error','WEAKNESS_IMPOSSIBLE_SAMPLE_RULE');
        $this->assertDatabaseCount('weakness_engine_versions',1);
    }
    public function test_corrupted_frozen_weight_is_not_silently_clamped():void {
        $snapshot=['subjects'=>[['id'=>1,'weight_bps'=>10000,
            'masters'=>[['id'=>2,'weight_bps'=>10000,'categories'=>[
                ['id'=>3,'weight_bps'=>10000,'concepts'=>[
                    ['id'=>4,'name_en'=>'Percentage','name_hi'=>'प्रतिशत','weight_bps'=>15000]]]]]]]],
            'prerequisites'=>[]];
        $this->expectException(\DomainException::class);
        WeaknessAnalysisService::flattenSyllabus($snapshot);
    }
    public function test_frozen_prerequisite_tree_rejects_foreign_concept():void {
        $snapshot=['subjects'=>[['id'=>1,'weight_bps'=>10000,
            'masters'=>[['id'=>2,'weight_bps'=>10000,'categories'=>[
                ['id'=>3,'weight_bps'=>10000,'concepts'=>[
                    ['id'=>4,'name_en'=>'Percentage','name_hi'=>'प्रतिशत','weight_bps'=>10000]]]]]]]],
            'prerequisites'=>[[4,9999]]];
        $this->expectException(\DomainException::class);
        WeaknessAnalysisService::flattenSyllabus($snapshot);
    }
}
