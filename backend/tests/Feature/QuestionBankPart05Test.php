<?php
namespace Tests\Feature;
use App\Models\Exam;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\{PracticeRuleSeeder,RolePermissionSeeder};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
final class QuestionBankPart05Test extends TestCase {
    use RefreshDatabase;
    private User $editor;private User $reviewer;
    protected function setUp():void {
        parent::setUp();$this->seed(RolePermissionSeeder::class);$this->seed(PracticeRuleSeeder::class);
        $this->editor=User::create(['name'=>'Question Editor','phone_e164'=>'+919900001111','status'=>'active',
            'phone_verified_at'=>now(),'password'=>'TestStrong!234']);
        $this->reviewer=User::create(['name'=>'Question Reviewer','phone_e164'=>'+919900001112','status'=>'active',
            'phone_verified_at'=>now(),'password'=>'TestStrong!234']);
        $this->editor->roles()->attach(Role::where('slug','content_manager')->firstOrFail()->id);
        $this->reviewer->roles()->attach(Role::where('slug','question_reviewer')->firstOrFail()->id);
        $this->asEditor();
    }
    private function asEditor():void { Sanctum::actingAs($this->editor,['admin','student']); }
    private function asReviewer():void { Sanctum::actingAs($this->reviewer,['admin','student']); }
    private function createExam(string $slug,array $mix=[20,50,30]):array {
        $exam=$this->postJson('/api/v1/admin/exams',['slug'=>$slug,'name_en'=>$slug,'name_hi'=>'परीक्षा '.$slug])->assertCreated()->json('data.id');
        $subject=$this->postJson("/api/v1/admin/exams/$slug/taxonomy/subjects",[
            'code'=>'maths','name'=>'Mathematics','weight_bps'=>10000,
            'easy_pct'=>$mix[0],'medium_pct'=>$mix[1],'hard_pct'=>$mix[2]])->assertCreated()->json('data.id');
        $master=$this->postJson("/api/v1/admin/exams/$slug/taxonomy/masters",[
            'code'=>'arithmetic','name'=>'Arithmetic','weight_bps'=>10000,'parent_id'=>$subject])->assertCreated()->json('data.id');
        $category=$this->postJson("/api/v1/admin/exams/$slug/taxonomy/categories",[
            'code'=>'percentage','name'=>'Percentage','weight_bps'=>10000,'parent_id'=>$master])->assertCreated()->json('data.id');
        $concept=$this->postJson("/api/v1/admin/exams/$slug/taxonomy/concepts",[
            'code'=>'basic_percent','name'=>'Basic Percentage','weight_bps'=>10000,'parent_id'=>$category])->assertCreated()->json('data.id');
        $rev=(int)$this->getJson("/api/v1/admin/exams/$slug")->assertOk()->json('data.revision');
        $this->postJson("/api/v1/admin/exams/$slug/publish",['expected_revision'=>$rev])->assertOk();
        return compact('exam','subject','concept');
    }
    private function pattern(string $slug,string $mode='decline',float $blank=-1.0):int {
        $p=$this->postJson("/api/v1/admin/exams/$slug/question-patterns",[
            'fifth_option_mode'=>$mode,'answer_choice_count'=>$mode==='answer'?5:4,
            'correct_marks'=>1,'wrong_marks'=>0,'explicit_skip_marks'=>0,'blank_marks'=>$blank,
            'source_reference'=>'Test contract fixture only'])->assertCreated()->json('data.version');
        $this->asReviewer();$this->postJson("/api/v1/admin/exams/$slug/question-patterns/$p/publish",[])->assertOk();$this->asEditor();
        return $p;
    }
    private function payload(int $subject,int $concept,int $options=4):array {
        $opts=[];foreach(range(0,$options-1) as $i)$opts[]=['label'=>'ABCDE'[$i],'text_hi'=>'उत्तर '.($i+1)];
        return ['exam_subject_id'=>$subject,'exam_micro_concept_id'=>$concept,'stem_hi'=>'25 का 20 प्रतिशत कितना?',
            'correct_label'=>'A','options'=>$opts,'explanation_hi'=>'25 × 20 / 100 = 5',
            'effective_difficulty'=>'medium'];
    }
    public function test_independent_exam_pools_and_approval():void {
        $police=$this->createExam('police-q',[20,50,30]);$cet=$this->createExam('cet-q',[70,25,5]);
        $this->pattern('police-q','decline',-0.97);$this->pattern('cet-q','decline',-1);
        $id=$this->postJson('/api/v1/admin/exams/police-q/questions',$this->payload($police['subject'],$police['concept']))->assertCreated()->json('data.id');
        $this->getJson('/api/v1/admin/exams/cet-q/questions')->assertOk()->assertJsonCount(0,'data.data');
        $this->postJson("/api/v1/admin/exams/police-q/questions/$id/submit",[])->assertOk();
        $this->postJson("/api/v1/admin/exams/police-q/questions/$id/review",['action'=>'approve'])->assertForbidden();
        $this->asReviewer();
        $this->postJson("/api/v1/admin/exams/police-q/questions/$id/review",['action'=>'approve'])->assertOk()->assertJsonPath('data.status','approved');
        $this->asEditor();
        $shared=$this->postJson("/api/v1/admin/exams/police-q/questions/$id/share",[
            'target_exam_id'=>$cet['exam'],'exam_subject_id'=>$cet['subject'],
            'exam_micro_concept_id'=>$cet['concept'],'effective_difficulty'=>'hard'])
            ->assertCreated()->assertJsonPath('data.status','draft');
        $this->assertSame('hard',$shared->json('data.effective_difficulty'));
        $this->getJson('/api/v1/admin/exams/cet-q/questions?status=approved')->assertOk()->assertJsonCount(0,'data.data');
    }
    public function test_only_four_answers_with_E_decline_and_five_real_answers_mode():void {
        $exam=$this->createExam('police-e');$this->pattern('police-e','decline',-0.97);
        $this->postJson('/api/v1/admin/exams/police-e/questions',$this->payload($exam['subject'],$exam['concept'],5))->assertUnprocessable();
        $this->postJson('/api/v1/admin/exams/police-e/questions',$this->payload($exam['subject'],$exam['concept'],4))->assertCreated();
        $exam2=$this->createExam('exam-five');$this->pattern('exam-five','answer',0);
        $q=$this->payload($exam2['subject'],$exam2['concept'],5);$q['correct_label']='E';
        $this->postJson('/api/v1/admin/exams/exam-five/questions',$q)->assertCreated();
    }
    public function test_cross_exam_subject_rejected_and_duplicates_rejected():void {
        $p=$this->createExam('police-p');$g=$this->createExam('group-g');$this->pattern('police-p');
        $payload=$this->payload($g['subject'],$g['concept']);
        $this->postJson('/api/v1/admin/exams/police-p/questions',$payload)->assertUnprocessable();
        $payload=$this->payload($p['subject'],$p['concept']);
        $this->postJson('/api/v1/admin/exams/police-p/questions',$payload)->assertCreated();
        $this->postJson('/api/v1/admin/exams/police-p/questions',$payload)->assertUnprocessable();
    }
    public function test_questions_do_not_expose_to_student_or_without_admin_permissions():void {
        $p=$this->createExam('permission-q');$this->pattern('permission-q');
        $student=User::create(['name'=>'Student','phone_e164'=>'+919900001113','status'=>'active',
            'phone_verified_at'=>now(),'password'=>'TestStrong!234']);
        Sanctum::actingAs($student,['student']);
        $this->getJson('/api/v1/admin/exams/permission-q/questions')->assertForbidden();
        $this->postJson('/api/v1/admin/exams/permission-q/questions',$this->payload($p['subject'],$p['concept']))->assertForbidden();
    }
    public function test_identity_duplicate_routes_explanation_conflict_to_review():void {
        $exam=$this->createExam('dup-content');$this->pattern('dup-content');
        $payload=$this->payload($exam['subject'],$exam['concept']);
        $this->postJson('/api/v1/admin/exams/dup-content/questions',$payload)->assertCreated();
        $payload['explanation_hi']='Different explanation but identical prompt and options';
        $this->postJson('/api/v1/admin/exams/dup-content/questions',$payload)
            ->assertUnprocessable()->assertJsonPath('error','SAME_QUESTION_EXPLANATION_CONFLICT_REVIEW');
    }
    public function test_new_pattern_makes_old_question_draft_stale_for_submit():void {
        $exam=$this->createExam('pattern-stale');$this->pattern('pattern-stale');
        $id=$this->postJson('/api/v1/admin/exams/pattern-stale/questions',
            $this->payload($exam['subject'],$exam['concept']))->assertCreated()->json('data.id');
        $this->pattern('pattern-stale','answer',0.0);
        $this->postJson("/api/v1/admin/exams/pattern-stale/questions/$id/submit",[])
            ->assertUnprocessable()->assertJsonPath('error','QUESTION_DRAFT_CONTEXT_STALE_REVISE_REQUIRED');
    }
    public function test_import_is_pinned_and_stale_policy_blocks_commit():void {
        $exam=$this->createExam('import-stale');$this->pattern('import-stale');
        $data="exam_code,exam_micro_concept_id,stem_hi,option_a_hi,option_b_hi,option_c_hi,option_d_hi,correct_label,explanation_hi,effective_difficulty\n";
        $data.="import-stale,{$exam['concept']},सही प्रश्न,एक,दो,तीन,चार,A,यह समाधान है,medium\n";
        $file=\Illuminate\Http\UploadedFile::fake()->createWithContent('import.csv',$data);
        $response=$this->post('/api/v1/admin/exams/import-stale/question-imports',
            ['exam_subject_id'=>$exam['subject'],'file'=>$file],['Accept'=>'application/json'])
            ->assertCreated()->assertJsonPath('data.valid_rows',1);
        $batch=$response->json('data.id');
        $this->pattern('import-stale','answer',0.0);
        $this->postJson("/api/v1/admin/exams/import-stale/question-imports/$batch/commit",[])
            ->assertUnprocessable()->assertJsonPath('error','IMPORT_CONTEXT_CHANGED_RESTAGE');
    }
    public function test_students_can_report_approved_questions_without_answer_leakage():void {
        $exam=$this->createExam('report-me');$this->pattern('report-me');
        $id=$this->postJson('/api/v1/admin/exams/report-me/questions',
            $this->payload($exam['subject'],$exam['concept']))->assertCreated()->json('data.id');
        $this->postJson("/api/v1/admin/exams/report-me/questions/$id/submit",[])->assertOk();
        $this->asReviewer();
        $this->postJson("/api/v1/admin/exams/report-me/questions/$id/review",['action'=>'approve'])->assertOk();
        $student=User::create(['name'=>'Reporter','phone_e164'=>'+919900001189','status'=>'active',
            'phone_verified_at'=>now(),'password'=>'TestStrong!234']);
        \Illuminate\Support\Facades\DB::table('gsm_student_addresses')->insert([
            'user_id'=>$student->id,'area'=>'other','other_state'=>'Delhi','other_district'=>'New Delhi',
            'created_at'=>now(),'updated_at'=>now(),
        ]);
        $examModel=Exam::where('slug','report-me')->firstOrFail();
        $assignment=\App\Models\QuestionExamAssignment::where('question_id',$id)
            ->where('exam_id',$examModel->id)->firstOrFail();
        $pattern=\App\Models\ExamQuestionPatternVersion::where('exam_id',$examModel->id)
            ->where('state','published')->firstOrFail();
        $rule=\App\Models\PracticeRuleVersion::where('status','published')->firstOrFail();
        $session=\App\Models\PracticeSession::create([
            'user_id'=>$student->id,'exam_id'=>$examModel->id,
            'syllabus_version_id'=>$examModel->published_syllabus_version_id,
            'pattern_version_id'=>$pattern->id,'rule_version_id'=>$rule->id,
            'mode'=>'topic','subject_id'=>$exam['subject'],'concept_id'=>$exam['concept'],
            'difficulty'=>'adaptive','question_count'=>1,'allocation_json'=>[],
            'paper_sha256'=>hash('sha256','question-report-fixture'),'status'=>'active',
            'started_at'=>now(),'deadline_at'=>now()->addHour(),
        ]);
        $sessionQuestion=\App\Models\PracticeSessionQuestion::create([
            'session_id'=>$session->id,'exam_id'=>$examModel->id,'assignment_id'=>$assignment->id,
            'revision_id'=>$assignment->revision_id,'subject_id'=>$exam['subject'],'concept_id'=>$exam['concept'],
            'difficulty'=>'medium','bucket'=>'coverage_revision','position'=>1,
            'content_sha256'=>$assignment->revision->content_sha256,'snapshot_json'=>'{}',
            'option_map'=>['A'=>'A','B'=>'B','C'=>'C','D'=>'D','E'=>'E'],
        ]);
        \App\Models\PracticeResponse::create([
            'question_id'=>$sessionQuestion->id,'session_id'=>$session->id,
            'response_state'=>'blank','visited_at'=>now(),
        ]);
        Sanctum::actingAs($student,['student']);
        $url='/api/v1/student/question-reports';
        $source=['source_kind'=>'practice','session_id'=>$session->id,'position'=>1];
        $first=$this->postJson($url,$source+['reason'=>'wrong_answer','description'=>'Answer key looks wrong'])
            ->assertCreated()->assertJsonMissing(['correct_label'=>'A']);
        $second=$this->postJson($url,$source+['reason'=>'wrong_answer','description'=>'duplicate report'])
            ->assertOk()->assertJsonPath('data.id',$first->json('data.id'));
        $this->postJson($url,['source_kind'=>'practice','session_id'=>999999,'position'=>1,'reason'=>'typo'])
            ->assertNotFound();
    }

}
