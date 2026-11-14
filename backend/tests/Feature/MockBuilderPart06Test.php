<?php
namespace Tests\Feature;
use App\Models\{Role,User,MockTest,MockTestQuestion,MockTestVersion,QuestionExamAssignment};
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
final class MockBuilderPart06Test extends TestCase {
    use RefreshDatabase;
    private User $editor;private User $reviewer;
    protected function setUp():void {
        parent::setUp();$this->seed(RolePermissionSeeder::class);
        $this->editor=User::create(['name'=>'Content Editor','phone_e164'=>'+919900004011',
            'status'=>'active','phone_verified_at'=>now(),'password'=>'TestStrong!234']);
        $this->reviewer=User::create(['name'=>'Reviewer','phone_e164'=>'+919900004012',
            'status'=>'active','phone_verified_at'=>now(),'password'=>'TestStrong!234']);
        $this->editor->roles()->attach(Role::where('slug','content_manager')->firstOrFail()->id);
        $this->reviewer->roles()->attach(Role::where('slug','question_reviewer')->firstOrFail()->id);
        $this->asEditor();
    }
    private function asEditor():void {Sanctum::actingAs($this->editor,['admin','student']);}
    private function asReviewer():void {Sanctum::actingAs($this->reviewer,['admin','student']);}
    private function exam(string $slug):array {
        $id=$this->postJson('/api/v1/admin/exams',['slug'=>$slug,'name_en'=>$slug,'name_hi'=>'परीक्षा '.$slug])->assertCreated()->json('data.id');
        $subject=$this->postJson("/api/v1/admin/exams/$slug/taxonomy/subjects",[
            'code'=>'math','name_en'=>'Mathematics','name_hi'=>'गणित','weight_bps'=>10000,
            'easy_pct'=>20,'medium_pct'=>50,'hard_pct'=>30])->assertCreated()->json('data.id');
        $master=$this->postJson("/api/v1/admin/exams/$slug/taxonomy/masters",[
            'code'=>'arit','name_en'=>'Arithmetic','name_hi'=>'अंकगणित','weight_bps'=>10000,'parent_id'=>$subject])->assertCreated()->json('data.id');
        $category=$this->postJson("/api/v1/admin/exams/$slug/taxonomy/categories",[
            'code'=>'pct','name_en'=>'Percentage','name_hi'=>'प्रतिशत','weight_bps'=>10000,'parent_id'=>$master])->assertCreated()->json('data.id');
        $concept=$this->postJson("/api/v1/admin/exams/$slug/taxonomy/concepts",[
            'code'=>'pct1','name_en'=>'Basic Percentage','name_hi'=>'मूल प्रतिशत','weight_bps'=>10000,'parent_id'=>$category])->assertCreated()->json('data.id');
        $revision=$this->getJson("/api/v1/admin/exams/$slug")->assertOk()->json('data.revision');
        $this->postJson("/api/v1/admin/exams/$slug/publish",['expected_revision'=>$revision])->assertOk();
        $pattern=$this->postJson("/api/v1/admin/exams/$slug/question-patterns",[
            'fifth_option_mode'=>'decline','answer_choice_count'=>4,'correct_marks'=>1,
            'wrong_marks'=>0,'explicit_skip_marks'=>0,'blank_marks'=>-0.97,
            'source_reference'=>'Fixture notice'])->assertCreated()->json('data.version');
        $this->asReviewer();$this->postJson("/api/v1/admin/exams/$slug/question-patterns/$pattern/publish",[])->assertOk();$this->asEditor();
        return compact('id','subject','concept');
    }
    private function question(string $slug,int $subject,int $concept,int $i):int {
        $id=$this->postJson("/api/v1/admin/exams/$slug/questions",[
            'exam_subject_id'=>$subject,'exam_micro_concept_id'=>$concept,
            'stem_hi'=>"{$i} का प्रतिशत कितना?",'correct_label'=>'A','explanation_hi'=>'उत्तर की गणना करें।',
            'options'=>[['label'=>'A','text_hi'=>'पाँच'],['label'=>'B','text_hi'=>'दस'],
                ['label'=>'C','text_hi'=>'बीस'],['label'=>'D','text_hi'=>'तीस']],
            'effective_difficulty'=>'medium'])->assertCreated()->json('data.id');
        $this->postJson("/api/v1/admin/exams/$slug/questions/$id/submit",[])->assertOk();
        $this->asReviewer();$this->postJson("/api/v1/admin/exams/$slug/questions/$id/review",[
            'action'=>'approve'])->assertOk();$this->asEditor();
        return (int)$id;
    }
    private function createMockTest(string $slug,string $type='full'):int {
        return (int)$this->postJson("/api/v1/admin/exams/$slug/mocks",[
            'slug'=>'m-'.bin2hex(random_bytes(4)),'name_en'=>'Mock Test','test_type'=>$type])
            ->assertCreated()->json('data.id');
    }
    private function configure(string $slug,int $id,int $subject,int $concept,int $n=1,array $manual=[]):void {
        $this->putJson("/api/v1/admin/exams/$slug/mocks/$id/blueprint",[
            'expected_revision'=>1,'blueprint'=>['question_count'=>$n,'duration_seconds'=>600,
                'selection_mode'=>$manual?'manual':'auto','question_order_mode'=>'fixed','is_free'=>true,
                'access_rules'=>['cooldown_mocks'=>0,'cooldown_days'=>0]],
            'allocations'=>[['exam_subject_id'=>$subject,'exam_micro_concept_id'=>$concept,
                'difficulty'=>'medium','question_count'=>$n]],'manual_assignment_ids'=>$manual])->assertOk();
    }
    public function test_exam_isolation_and_shortages_are_blocking():void {
        $p=$this->exam('mock-police');$g=$this->exam('mock-cet');
        $this->question('mock-police',$p['subject'],$p['concept'],1);
        $id=$this->createMockTest('mock-cet');$this->configure('mock-cet',$id,$g['subject'],$g['concept']);
        $this->postJson("/api/v1/admin/exams/mock-cet/mocks/$id/validate",[])->assertUnprocessable()
            ->assertJsonPath('error','INSUFFICIENT_APPROVED_QUESTION_POOL');
        $this->postJson("/api/v1/admin/exams/mock-cet/mocks/$id/publish",['expected_revision'=>2])
            ->assertUnprocessable()->assertJsonPath('error','INSUFFICIENT_APPROVED_QUESTION_POOL');
        $this->assertDatabaseCount('mock_test_versions',0);
    }
    public function test_frozen_question_answer_and_policy_are_never_in_student_catalog():void {
        $p=$this->exam('mock-e');$qid=$this->question('mock-e',$p['subject'],$p['concept'],7);
        $id=$this->createMockTest('mock-e');$this->configure('mock-e',$id,$p['subject'],$p['concept'],1,[$qid]);
        $this->postJson("/api/v1/admin/exams/mock-e/mocks/$id/validate",[])->assertOk()->assertJsonPath('data.count',1);
        $version=$this->postJson("/api/v1/admin/exams/mock-e/mocks/$id/publish",['expected_revision'=>2])
            ->assertCreated()->json('data.id');
        $row=MockTestQuestion::where('mock_test_version_id',$version)->firstOrFail();
        $this->assertSame('A',$row->question_snapshot['correct_label']);
        $this->assertDatabaseHas('mock_test_versions',['id'=>$version,'exam_id'=>$p['id']]);
        $this->assertEquals(-0.97,(float)MockTestVersion::find($version)->pattern_snapshot['blank_marks']);
        $this->getJson('/api/v1/exams/mock-e/mocks')->assertOk()->assertDontSee('correct_label');
        $this->getJson("/api/v1/exams/mock-e/mocks/$id/instructions")->assertOk()->assertDontSee('correct_label');
        $this->postJson("/api/v1/admin/exams/mock-e/questions/$qid/archive",[])->assertForbidden();
        $this->asReviewer();$this->postJson("/api/v1/admin/exams/mock-e/questions/$qid/archive",[])->assertOk();
        $this->assertSame('A',MockTestQuestion::find($row->id)->question_snapshot['correct_label']);
    }
    public function test_stale_admin_revision_and_cross_exam_mock_are_rejected():void {
        $p=$this->exam('mock-pp');$this->exam('mock-gg');
        $id=$this->createMockTest('mock-pp');$this->configure('mock-pp',$id,$p['subject'],$p['concept']);
        $this->putJson("/api/v1/admin/exams/mock-pp/mocks/$id/blueprint",[
            'expected_revision'=>1,'blueprint'=>['question_count'=>1,'duration_seconds'=>600,
                'selection_mode'=>'auto','question_order_mode'=>'fixed'],
            'allocations'=>[['exam_subject_id'=>$p['subject'],'exam_micro_concept_id'=>$p['concept'],
                'difficulty'=>'medium','question_count'=>1]]])->assertStatus(409);
        $this->getJson("/api/v1/admin/exams/mock-gg/mocks/$id")->assertNotFound();
        $this->assertDatabaseCount('mock_test_versions',0);
    }
    public function test_student_cannot_use_mock_admin_and_live_requires_paper():void {
        $p=$this->exam('mock-live');$id=$this->createMockTest('mock-live','live');
        $student=User::create(['name'=>'Student','phone_e164'=>'+919900004013',
            'status'=>'active','phone_verified_at'=>now(),'password'=>'TestStrong!234']);
        Sanctum::actingAs($student,['student']);
        $this->getJson('/api/v1/admin/exams/mock-live/mocks')->assertForbidden();
        $this->asEditor();
        $this->postJson("/api/v1/admin/exams/mock-live/mocks/$id/schedule",[
            'expected_revision'=>1,'starts_at'=>'2027-01-15T10:00:00+05:30',
            'join_closes_at'=>'2027-01-15T10:10:00+05:30','ends_at'=>'2027-01-15T12:00:00+05:30'])
            ->assertUnprocessable()->assertJsonPath('error','PUBLISHED_LIVE_PAPER_REQUIRED');
    }

    public function test_manual_question_from_another_exam_is_rejected_before_save():void {
        $p=$this->exam('manual-police');$g=$this->exam('manual-cet');
        $foreign=$this->question('manual-police',$p['subject'],$p['concept'],19);
        $id=$this->createMockTest('manual-cet');
        $this->putJson("/api/v1/admin/exams/manual-cet/mocks/$id/blueprint",[
            'expected_revision'=>1,'blueprint'=>['question_count'=>1,'duration_seconds'=>600,
                'selection_mode'=>'manual','question_order_mode'=>'fixed'],
            'allocations'=>[['exam_subject_id'=>$g['subject'],'exam_micro_concept_id'=>$g['concept'],
                'difficulty'=>'medium','question_count'=>1]],
            'manual_assignment_ids'=>[$foreign]
        ])->assertUnprocessable()->assertJsonPath('error','CROSS_EXAM_MANUAL_QUESTION');
    }
    public function test_live_schedule_is_future_timezone_aware_and_cancelled_in_audited_revisions():void {
        $p=$this->exam('live-schedule');
        $this->question('live-schedule',$p['subject'],$p['concept'],21);
        $id=$this->createMockTest('live-schedule','live');$this->configure('live-schedule',$id,$p['subject'],$p['concept']);
        $this->postJson("/api/v1/admin/exams/live-schedule/mocks/$id/publish",['expected_revision'=>2])->assertCreated();
        $this->getJson('/api/v1/exams/live-schedule/mocks')->assertOk()->assertJsonCount(0,'data.data');
        $start=now()->addDays(3)->setTimezone('Asia/Kolkata')->startOfMinute();
        $body=['expected_revision'=>3,'starts_at'=>$start->format('Y-m-d\TH:i:sP'),
            'join_closes_at'=>$start->copy()->addMinutes(10)->format('Y-m-d\TH:i:sP'),
            'ends_at'=>$start->copy()->addMinutes(35)->format('Y-m-d\TH:i:sP')];
        $bad=$body;$bad['starts_at']=$start->format('Y-m-d H:i:s');
        $this->postJson("/api/v1/admin/exams/live-schedule/mocks/$id/schedule",$bad)
            ->assertUnprocessable()->assertJsonPath('error','LIVE_DATE_REQUIRES_TIMEZONE');
        $this->postJson("/api/v1/admin/exams/live-schedule/mocks/$id/schedule",$body)->assertCreated();
        $this->getJson('/api/v1/exams/live-schedule/mocks')->assertOk()->assertJsonCount(1,'data.data');
        $body['expected_revision']=4;$body['ends_at']=$start->copy()->addMinutes(40)->format('Y-m-d\TH:i:sP');
        $this->putJson("/api/v1/admin/exams/live-schedule/mocks/$id/reschedule",$body)->assertOk();
        $scheduled=\App\Models\MockTestSchedule::where('mock_test_id',$id)->firstOrFail();
        $this->assertTrue($scheduled->starts_at->isFuture(),json_encode([
            'cast'=>$scheduled->starts_at->toIso8601String(),'raw'=>$scheduled->getRawOriginal('starts_at'),
            'now'=>now()->toIso8601String(),'request_start'=>$body['starts_at']],JSON_THROW_ON_ERROR));
        $cancel=$this->postJson("/api/v1/admin/exams/live-schedule/mocks/$id/cancel",[
            'expected_revision'=>(int)MockTest::findOrFail($id)->revision,
            'reason'=>'Test cancelled before start']);
        $this->assertSame(200,$cancel->status(),$cancel->getContent());
        $cancel->assertJsonPath('data.status','cancelled');
        $this->getJson('/api/v1/exams/live-schedule/mocks')->assertOk()->assertJsonCount(0,'data.data');
        $this->assertDatabaseHas('mock_test_events',['mock_test_id'=>$id,'event'=>'schedule_cancelled']);
    }
    public function test_clone_is_new_draft_without_reusing_original_schedule_or_paper():void {
        $p=$this->exam('clone-police');$this->question('clone-police',$p['subject'],$p['concept'],25);
        $id=$this->createMockTest('clone-police');$this->configure('clone-police',$id,$p['subject'],$p['concept']);
        $this->postJson("/api/v1/admin/exams/clone-police/mocks/$id/publish",['expected_revision'=>2])->assertCreated();
        $clone=$this->postJson("/api/v1/admin/exams/clone-police/mocks/$id/clone",[
            'slug'=>'clone-01','name_en'=>'Cloned Paper'])->assertCreated();
        $id2=$clone->json('data.id');
        $this->assertDatabaseHas('mock_tests',['id'=>$id2,'status'=>'draft','active_version_id'=>null]);
        $this->assertDatabaseHas('mock_blueprints',['mock_test_id'=>$id2,'question_count'=>1]);
        $this->assertDatabaseCount('mock_test_versions',1);
    }

    public function test_frozen_paper_integrity_and_snapshot_tampering_are_detected():void {
        $p=$this->exam('integrity-police');$this->question('integrity-police',$p['subject'],$p['concept'],51);
        $id=$this->createMockTest('integrity-police');$this->configure('integrity-police',$id,$p['subject'],$p['concept']);
        $version=(int)$this->postJson("/api/v1/admin/exams/integrity-police/mocks/$id/publish",[
            'expected_revision'=>2])->assertCreated()->json('data.id');
        $published=MockTestVersion::findOrFail($version);
        $this->assertSame(64,strlen($published->publication_sha256));
        $this->getJson("/api/v1/admin/exams/integrity-police/mocks/$id/versions/$version/integrity")
            ->assertOk()->assertJsonPath('data.questions',1);
        $this->getJson("/api/v1/exams/integrity-police/mocks/$id/instructions")
            ->assertOk()->assertDontSee('correct_label')->assertDontSee('publication_sha256');
        // Simulate database corruption via raw SQL; model guards are intentionally bypassed.
        $row=MockTestQuestion::where('mock_test_version_id',$version)->firstOrFail();
        \Illuminate\Support\Facades\DB::table('mock_test_questions')->where('id',$row->id)
            ->update(['question_snapshot'=>json_encode(['stem_hi'=>'CORRUPTED'],JSON_THROW_ON_ERROR)]);
        $this->getJson("/api/v1/admin/exams/integrity-police/mocks/$id/versions/$version/integrity")
            ->assertStatus(422)->assertJsonPath('error','FROZEN_PAPER_HASH_MISMATCH');
        $this->getJson("/api/v1/admin/exams/integrity-police/mocks/$id/versions/$version/paper")
            ->assertStatus(422)->assertJsonPath('error','FROZEN_PAPER_HASH_MISMATCH');
    }

    public function test_published_policy_tampering_is_detected():void {
        $p=$this->exam('policy-hash');$this->question('policy-hash',$p['subject'],$p['concept'],52);
        $id=$this->createMockTest('policy-hash');$this->configure('policy-hash',$id,$p['subject'],$p['concept']);
        $version=(int)$this->postJson("/api/v1/admin/exams/policy-hash/mocks/$id/publish",[
            'expected_revision'=>2])->assertCreated()->json('data.id');
        \Illuminate\Support\Facades\DB::table('mock_test_versions')->where('id',$version)
            ->update(['pattern_snapshot'=>json_encode(['blank_marks'=>0],JSON_THROW_ON_ERROR)]);
        $this->getJson("/api/v1/admin/exams/policy-hash/mocks/$id/versions/$version/integrity")
            ->assertStatus(422)->assertJsonPath('error','FROZEN_PUBLICATION_HASH_MISMATCH');
    }

    public function test_full_mock_rejects_incorrect_subject_difficulty_mix():void {
        $p=$this->exam('full-diff');$id=$this->createMockTest('full-diff');
        $this->putJson("/api/v1/admin/exams/full-diff/mocks/$id/blueprint",[
            'expected_revision'=>1,'blueprint'=>['question_count'=>4,'duration_seconds'=>600,
                'selection_mode'=>'auto','question_order_mode'=>'fixed'],
            'allocations'=>[['exam_subject_id'=>$p['subject'],'exam_micro_concept_id'=>$p['concept'],
                'difficulty'=>'easy','question_count'=>4]]])->assertUnprocessable()
                ->assertJsonPath('error','FULL_MOCK_DIFFICULTY_PROFILE_MISMATCH');
    }

    public function test_catalog_never_exposes_live_schedule_pinned_to_stale_paper_version():void {
        $p=$this->exam('live-paper-pin');$this->question('live-paper-pin',$p['subject'],$p['concept'],61);
        $id=$this->createMockTest('live-paper-pin','live');$this->configure('live-paper-pin',$id,$p['subject'],$p['concept']);
        $first=(int)$this->postJson("/api/v1/admin/exams/live-paper-pin/mocks/$id/publish",[
            'expected_revision'=>2])->assertCreated()->json('data.id');
        $this->putJson("/api/v1/admin/exams/live-paper-pin/mocks/$id/blueprint",[
            'expected_revision'=>3,'blueprint'=>['question_count'=>1,'duration_seconds'=>600,
                'selection_mode'=>'auto','question_order_mode'=>'fixed'],
            'allocations'=>[['exam_subject_id'=>$p['subject'],'exam_micro_concept_id'=>$p['concept'],
                'difficulty'=>'medium','question_count'=>1]]])->assertOk();
        $current=(int)$this->postJson("/api/v1/admin/exams/live-paper-pin/mocks/$id/publish",[
            'expected_revision'=>4])->assertCreated()->json('data.id');
        $this->assertNotSame($first,$current);
        $start=now()->addDays(4)->setTimezone('Asia/Kolkata')->startOfMinute();
        $this->postJson("/api/v1/admin/exams/live-paper-pin/mocks/$id/schedule",[
            'expected_revision'=>5,
            'starts_at'=>$start->format('Y-m-d\TH:i:sP'),
            'join_closes_at'=>$start->copy()->addMinutes(5)->format('Y-m-d\TH:i:sP'),
            'ends_at'=>$start->copy()->addMinutes(25)->format('Y-m-d\TH:i:sP')])->assertCreated();
        $this->getJson('/api/v1/exams/live-paper-pin/mocks')->assertOk()->assertJsonCount(1,'data.data');
        // Simulate stale reference inserted by a faulty external migration; version FK stays valid for same mock.
        \Illuminate\Support\Facades\DB::table('mock_test_schedules')->where('mock_test_id',$id)
            ->update(['mock_test_version_id'=>$first]);
        $this->getJson('/api/v1/exams/live-paper-pin/mocks')->assertOk()->assertJsonCount(0,'data.data');
        $this->getJson("/api/v1/exams/live-paper-pin/mocks/$id")->assertNotFound();
        $this->getJson("/api/v1/exams/live-paper-pin/mocks/$id/instructions")->assertNotFound();
    }

    public function test_frozen_paper_contains_verified_media_and_fails_if_source_file_is_lost():void {
        $p=$this->exam('media-police');
        \Illuminate\Support\Facades\Storage::fake('local');
        $bytes='PNG-PART06-TEST-FIXTURE';$path='uploads/mock-test-sample.png';
        \Illuminate\Support\Facades\Storage::disk('local')->put($path,$bytes);
        $asset=\App\Models\MediaAsset::create([
            'uploaded_by'=>$this->editor->id,'disk'=>'local','path'=>$path,
            'original_name'=>'mock-test-sample.png','mime_type'=>'image/png',
            'size_bytes'=>strlen($bytes),'sha256'=>hash('sha256',$bytes),'visibility'=>'private'
        ]);
        $qid=(int)$this->postJson('/api/v1/admin/exams/media-police/questions',[
            'exam_subject_id'=>$p['subject'],'exam_micro_concept_id'=>$p['concept'],
            'stem_hi'=>'प्रश्न में चित्र देखें','explanation_hi'=>'उत्तर A सही है।',
            'correct_label'=>'A','effective_difficulty'=>'medium',
            'metadata'=>['stem_media_asset_id'=>$asset->id],
            'options'=>[['label'=>'A','text_hi'=>'सही','media_asset_id'=>$asset->id],
                ['label'=>'B','text_hi'=>'गलत 1'],['label'=>'C','text_hi'=>'गलत 2'],
                ['label'=>'D','text_hi'=>'गलत 3']]
        ])->assertCreated()->json('data.id');
        $this->postJson("/api/v1/admin/exams/media-police/questions/$qid/submit",[])->assertOk();
        $this->asReviewer();
        $this->postJson("/api/v1/admin/exams/media-police/questions/$qid/review",['action'=>'approve'])->assertOk();
        $this->asEditor();
        $id=$this->createMockTest('media-police');$this->configure('media-police',$id,$p['subject'],$p['concept'],1,[$qid]);
        $version=(int)$this->postJson("/api/v1/admin/exams/media-police/mocks/$id/publish",[
            'expected_revision'=>2])->assertCreated()->json('data.id');
        $frozen=MockTestQuestion::where('mock_test_version_id',$version)->firstOrFail()->question_snapshot;
        $this->assertSame(hash('sha256',$bytes),$frozen['media'][0]['sha256']);
        $this->assertSame(hash('sha256',$bytes),$frozen['options'][0]['media_sha256']);
        $this->getJson("/api/v1/admin/exams/media-police/mocks/$id/versions/$version/integrity")
            ->assertOk();
        // No new paper may publish if the referenced immutable media blob has disappeared.
        \Illuminate\Support\Facades\Storage::disk('local')->delete($path);
        $id2=$this->createMockTest('media-police');$this->configure('media-police',$id2,$p['subject'],$p['concept'],1,[$qid]);
        $this->postJson("/api/v1/admin/exams/media-police/mocks/$id2/publish",[
            'expected_revision'=>2])->assertStatus(422)->assertJsonPath('error','PAPER_MEDIA_BLOB_MISSING');
        $this->assertDatabaseCount('mock_test_versions',1);
    }

}
