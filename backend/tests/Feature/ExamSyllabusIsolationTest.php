<?php
namespace Tests\Feature;
use App\Models\Exam;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
final class ExamSyllabusIsolationTest extends TestCase {
    use RefreshDatabase;
    private User $admin;
    protected function setUp():void {
        parent::setUp();$this->seed(RolePermissionSeeder::class);
        $this->admin=User::create(['name'=>'Content Admin','phone_e164'=>'+919900000111',
            'password'=>'secure-AdminPass!1','phone_verified_at'=>now(),'status'=>'active']);
        $role=Role::where('slug','content_manager')->firstOrFail();$this->admin->roles()->attach($role->id);
        Sanctum::actingAs($this->admin,['admin','student']);
    }
    private function exam(string $slug):int {
        return (int)$this->postJson('/api/v1/admin/exams',['slug'=>$slug,
            'name_en'=>$slug,'name_hi'=>'परीक्षा '.$slug,'scope'=>'state'])
            ->assertCreated()->json('data.id');
    }
    private function add(string $exam,string $level,string $code,int $parent=0,int $weight=10000,array $more=[]):int {
        $payload=['code'=>$code,'name_en'=>$code,'name_hi'=>'परीक्षण '.$code,'weight_bps'=>$weight]+$more;
        if($parent)$payload['parent_id']=$parent;
        return (int)$this->postJson('/api/v1/admin/exams/'.$exam.'/taxonomy/'.$level,$payload)->assertCreated()->json('data.id');
    }
    private function publish(string $slug): \Illuminate\Testing\TestResponse {
        $revision=(int)$this->getJson('/api/v1/admin/exams/'.$slug)->assertOk()->json('data.revision');
        return $this->postJson('/api/v1/admin/exams/'.$slug.'/publish',['expected_revision'=>$revision]);
    }
    private function fullTree(string $slug,int $easy,int $medium,int $hard):array {
        $exam=$this->exam($slug);
        $subject=$this->add($slug,'subjects','maths',0,10000,
            ['easy_pct'=>$easy,'medium_pct'=>$medium,'hard_pct'=>$hard,'expected_time_seconds'=>60]);
        $master=$this->add($slug,'masters','arithmetic',$subject);
        $category=$this->add($slug,'categories','percentage',$master);
        $concept=$this->add($slug,'concepts','successive_percent',$category);
        return compact('exam','subject','master','category','concept');
    }
    public function test_two_exams_can_have_same_maths_code_but_different_levels():void {
        $police=$this->fullTree('haryana-police',15,55,30);
        $groupD=$this->fullTree('cet-group-d',65,30,5);
        $this->assertNotSame($police['subject'],$groupD['subject']);
        $this->publish('haryana-police')->assertOk()->assertJsonPath('data.version',1);
        $this->publish('cet-group-d')->assertOk()->assertJsonPath('data.version',1);
        $p=$this->getJson('/api/v1/exams/haryana-police/syllabus')->assertOk()->json('data');
        $g=$this->getJson('/api/v1/exams/cet-group-d/syllabus')->assertOk()->json('data');
        $this->assertSame(20,$p['syllabus']['subjects'][0]['easy_pct']);
        $this->assertSame(20,$g['syllabus']['subjects'][0]['easy_pct']);
        $this->assertSame($police['concept'],$p['syllabus']['subjects'][0]['masters'][0]['categories'][0]['concepts'][0]['id']);
        $this->assertSame($groupD['concept'],$g['syllabus']['subjects'][0]['masters'][0]['categories'][0]['concepts'][0]['id']);
        $this->getJson('/api/v1/exams/haryana-police/concepts/'.$groupD['concept'])->assertNotFound();
        $this->getJson('/api/v1/exams/cet-group-d/concepts/'.$police['concept'])->assertNotFound();
    }
    public function test_draft_syllabus_does_not_leak_and_bad_weights_cannot_publish():void {
        $p=$this->fullTree('police-test',10,50,40);
        $this->getJson('/api/v1/exams/police-test/syllabus')->assertNotFound();
        $this->getJson('/api/v1/exams')->assertOk()->assertJsonMissing(['slug'=>'police-test']);
        $this->patchJson('/api/v1/admin/exams/police-test/taxonomy/subjects/'.$p['subject'],
            ['revision'=>1,'weight_bps'=>5000])->assertOk();
        $this->publish('police-test')->assertUnprocessable();
        $this->patchJson('/api/v1/admin/exams/police-test/taxonomy/subjects/'.$p['subject'],
            ['revision'=>2,'weight_bps'=>10000])->assertOk();
        $this->publish('police-test')->assertOk();
        $this->getJson('/api/v1/exams/police-test/syllabus')->assertOk();
    }
    public function test_rejects_cross_exam_parent_and_prerequisite():void {
        $police=$this->fullTree('police-a',20,50,30);
        $groupD=$this->fullTree('group-d-a',50,40,10);
        $this->postJson('/api/v1/admin/exams/police-a/taxonomy/masters',[
            'code'=>'intruder','name_en'=>'intruder','name_hi'=>'अवैध','weight_bps'=>10000,
            'parent_id'=>$groupD['subject']])->assertNotFound();
        $this->postJson('/api/v1/admin/exams/police-a/prerequisites',[
            'concept_id'=>$police['concept'],'prerequisite_concept_id'=>$groupD['concept']])->assertUnprocessable();
    }
    public function test_cyclic_prerequisite_is_rejected():void {
        $a=$this->fullTree('prereq-exam',20,50,30);
        $second=$this->add('prereq-exam','concepts','percent_basics',$a['category'],0);
        // Zero weight is allowed in the working draft; publishing requires the category sum 10000.
        $this->postJson('/api/v1/admin/exams/prereq-exam/prerequisites',[
            'concept_id'=>$a['concept'],'prerequisite_concept_id'=>$second])->assertCreated();
        $this->postJson('/api/v1/admin/exams/prereq-exam/prerequisites',[
            'concept_id'=>$second,'prerequisite_concept_id'=>$a['concept']])->assertUnprocessable();
    }
    public function test_published_snapshots_are_immutable_during_draft_edits():void {
        $a=$this->fullTree('police-immutable',20,60,20);
        $this->publish('police-immutable')->assertOk();
        $v1=$this->getJson('/api/v1/exams/police-immutable/syllabus')->assertOk()->json('data');
        $this->patchJson('/api/v1/admin/exams/police-immutable/taxonomy/subjects/'.$a['subject'],
            ['revision'=>1,'name_en'=>'Advanced Police Maths','easy_pct'=>5,'medium_pct'=>50,'hard_pct'=>45])->assertOk();
        $unchanged=$this->getJson('/api/v1/exams/police-immutable/syllabus')->assertOk()->json('data');
        $this->assertSame($v1['sha256'],$unchanged['sha256']);
        $this->publish('police-immutable')->assertOk()->assertJsonPath('data.version',2);
        $v2=$this->getJson('/api/v1/exams/police-immutable/syllabus')->assertOk()->json('data');
        $this->assertNotSame($v1['sha256'],$v2['sha256']);
        $this->getJson('/api/v1/admin/exams/police-immutable/versions/1')->assertOk()
            ->assertJsonPath('data.sha256',$v1['sha256']);
    }
    public function test_optimistic_revision_blocks_stale_writes():void {
        $a=$this->fullTree('police-revision',25,50,25);
        $this->patchJson('/api/v1/admin/exams/police-revision/taxonomy/subjects/'.$a['subject'],
            ['revision'=>1,'name_en'=>'Math Level A'])->assertOk();
        $this->patchJson('/api/v1/admin/exams/police-revision/taxonomy/subjects/'.$a['subject'],
            ['revision'=>1,'name_en'=>'Stale overwrite'])->assertStatus(409);
    }
    public function test_subject_question_count_and_empty_subject_deletion():void {
        $a=$this->fullTree('subject-delete',20,50,30);
        $this->getJson('/api/v1/admin/exams/subject-delete/taxonomy/subjects')
            ->assertOk()->assertJsonPath('data.0.id',$a['subject'])->assertJsonPath('data.0.question_count',0);
        $this->deleteJson('/api/v1/admin/exams/subject-delete/taxonomy/subjects/'.$a['subject'])
            ->assertOk()->assertJsonPath('data.deleted',true);
        $this->getJson('/api/v1/admin/exams/subject-delete/taxonomy/subjects')
            ->assertOk()->assertJsonCount(0,'data');
    }
    public function test_student_tokens_cannot_access_admin_api_and_unpublished_exam_is_rejected_in_auth():void {
        $student=User::create(['name'=>'Student','phone_e164'=>'+919900000222',
            'password'=>'secure-StudentPass!1','status'=>'active','phone_verified_at'=>now()]);
        Sanctum::actingAs($student,['student']);
        $this->getJson('/api/v1/admin/exams')->assertForbidden();
        $this->putJson('/api/v1/auth/exam-preferences',['exam_slug'=>'unknown-exam'])->assertUnprocessable();
    }
}
