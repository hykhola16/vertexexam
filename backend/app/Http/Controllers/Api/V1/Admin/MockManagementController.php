<?php
namespace App\Http\Controllers\Api\V1\Admin;
use App\Models\{Exam,MockTest,MockTestVersion,MockTestEvent};
use App\Services\Mocks\{MockManager,MockAssembler,MockShortageException,LiveScheduleManager,FrozenPaperVerifier};
use DomainException;
use Illuminate\Http\{Request,JsonResponse};
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
final class MockManagementController extends Controller {
    public function __construct(private readonly MockManager $manager,private readonly MockAssembler $assembler,
        private readonly LiveScheduleManager $schedules,private readonly FrozenPaperVerifier $verifier){}
    private function error(DomainException $e):JsonResponse {
        $code=($e->getMessage()==='STALE_MOCK_REVISION')?409:422;
        return response()->json(['ok'=>false,'error'=>$e->getMessage()],$code);
    }
    private function belongs(MockTest $mock,Exam $exam):void { abort_unless((int)$mock->exam_id===(int)$exam->id,404); }
    public function index(Request $request,Exam $exam):JsonResponse {
        $d=$request->validate(['type'=>'sometimes|in:full,subject,topic,expert,pyq,live',
            'status'=>'sometimes|in:draft,published,archived','per_page'=>'sometimes|integer|min:1|max:100']);
        $q=MockTest::where('exam_id',$exam->id)->with(['blueprint','schedule']);
        if(isset($d['type']))$q->where('test_type',$d['type']);
        if(isset($d['status']))$q->where('status',$d['status']);
        return response()->json(['ok'=>true,'data'=>$q->orderBy('id')->paginate($d['per_page']??25)]);
    }
    public function store(Request $request,Exam $exam):JsonResponse {
        $d=$request->validate(['slug'=>['required','string','alpha_dash','max:120',Rule::unique('mock_tests','slug')->where('exam_id',$exam->id)],
            'name_en'=>'required|string|max:200','name_hi'=>'nullable|string|max:200',
            'test_type'=>'required|in:full,subject,topic,expert,pyq,live']);
        try{return response()->json(['ok'=>true,'data'=>$this->manager->create($exam,$d,$request->user()->id)],201);}
        catch(DomainException $e){return $this->error($e);}
    }
    public function show(Exam $exam,MockTest $mock):JsonResponse {
        $this->belongs($mock,$exam);
        return response()->json(['ok'=>true,'data'=>$mock->load(['blueprint','allocations','manualQuestions','versions','schedule'])]);
    }
    public function configure(Request $request,Exam $exam,MockTest $mock):JsonResponse {
        $this->belongs($mock,$exam);
        $d=$request->validate([
            'expected_revision'=>'required|integer|min:1','name_en'=>'sometimes|string|max:200','name_hi'=>'nullable|string|max:200',
            'blueprint'=>'required|array','blueprint.question_count'=>'required|integer|min:1|max:500',
            'blueprint.duration_seconds'=>'required|integer|min:60|max:86400',
            'blueprint.selection_mode'=>'required|in:auto,manual,hybrid','blueprint.question_order_mode'=>'required|in:fixed,shuffle',
            'blueprint.option_shuffle'=>'sometimes|boolean','blueprint.max_attempts'=>'sometimes|integer|min:1|max:100',
            'blueprint.is_free'=>'sometimes|boolean','blueprint.show_result_immediately'=>'sometimes|boolean',
            'blueprint.instructions_en'=>'nullable|string|max:15000','blueprint.instructions_hi'=>'nullable|string|max:15000',
            'blueprint.access_rules'=>'sometimes|array','blueprint.access_rules.pyq_only'=>'sometimes|boolean',
            'blueprint.access_rules.cooldown_mocks'=>'sometimes|integer|min:0|max:100',
            'blueprint.access_rules.cooldown_days'=>'sometimes|integer|min:0|max:365',
            'blueprint.access_rules.allowed_plan_codes'=>'sometimes|array|max:30',
            'blueprint.access_rules.allowed_plan_codes.*'=>'string|max:64',
            'allocations'=>'required|array|min:1|max:500',
            'allocations.*.exam_subject_id'=>'required|integer|min:1',
            'allocations.*.exam_micro_concept_id'=>'nullable|integer|min:1',
            'allocations.*.difficulty'=>'required|in:easy,medium,hard',
            'allocations.*.question_count'=>'required|integer|min:1|max:500',
            'manual_assignment_ids'=>'sometimes|array|max:500','manual_assignment_ids.*'=>'integer|min:1'
        ]);
        try{return response()->json(['ok'=>true,'data'=>$this->manager->configure($exam,$mock,$d,$request->user()->id)]);}
        catch(DomainException $e){return $this->error($e);}
    }
    public function validatePaper(Exam $exam,MockTest $mock):JsonResponse {
        $this->belongs($mock,$exam);
        try{return response()->json(['ok'=>true,'data'=>$this->assembler->preview($exam,$mock)]);}
        catch(MockShortageException $e){return response()->json(['ok'=>false,'error'=>$e->getMessage(),'shortages'=>$e->shortages],422);}
        catch(DomainException $e){return $this->error($e);}
    }
    public function publish(Request $request,Exam $exam,MockTest $mock):JsonResponse {
        $this->belongs($mock,$exam);
        $d=$request->validate(['expected_revision'=>'required|integer|min:1']);
        try{$v=$this->assembler->publish($exam,$mock,(int)$d['expected_revision'],$request->user()->id);
            return response()->json(['ok'=>true,'data'=>['id'=>$v->id,'version'=>$v->version,
                'question_count'=>$v->question_count,'unchanged'=>!$v->wasRecentlyCreated,'paper_sha256'=>$v->paper_sha256]],$v->wasRecentlyCreated?201:200);}
        catch(MockShortageException $e){return response()->json(['ok'=>false,'error'=>$e->getMessage(),'shortages'=>$e->shortages],422);}
        catch(DomainException $e){return $this->error($e);}
    }
    public function versions(Exam $exam,MockTest $mock):JsonResponse {
        $this->belongs($mock,$exam);
        // Answer key and frozen snapshots are intentionally not included in the list response.
        $versions=MockTestVersion::where('mock_test_id',$mock->id)->select(['id','version','state','question_count',
            'duration_seconds','paper_sha256','publication_sha256','syllabus_version_id','pattern_version_id','published_at'])->orderByDesc('version')->get();
        return response()->json(['ok'=>true,'data'=>$versions]);
    }
    public function versionPaper(Exam $exam,MockTest $mock,MockTestVersion $version):JsonResponse {
        $this->belongs($mock,$exam);abort_unless((int)$version->mock_test_id===(int)$mock->id,404);
        try{$this->verifier->verify($version);}catch(DomainException $e){return $this->error($e);}
        return response()->json(['ok'=>true,'data'=>$version->load('questions')]); // admin read permission only
    }
    public function integrity(Exam $exam,MockTest $mock,MockTestVersion $version):JsonResponse {
        $this->belongs($mock,$exam);
        abort_unless((int)$version->mock_test_id===(int)$mock->id,404);
        try{return response()->json(['ok'=>true,'data'=>$this->verifier->verify($version)]);}
        catch(DomainException $e){return $this->error($e);}
    }
    public function cloneMock(Request $request,Exam $exam,MockTest $mock):JsonResponse {
        $this->belongs($mock,$exam);
        $d=$request->validate(['slug'=>['required','string','alpha_dash','max:120',
            Rule::unique('mock_tests','slug')->where('exam_id',$exam->id)],
            'name_en'=>'required|string|max:200','name_hi'=>'nullable|string|max:200']);
        try{return response()->json(['ok'=>true,'data'=>$this->manager->cloneMock($exam,$mock,$d,$request->user()->id)],201);}
        catch(DomainException $e){return $this->error($e);}
    }
    public function archive(Request $request,Exam $exam,MockTest $mock):JsonResponse {
        $this->belongs($mock,$exam);$d=$request->validate(['expected_revision'=>'required|integer|min:1']);
        try{return response()->json(['ok'=>true,'data'=>$this->manager->archive($exam,$mock,$request->user()->id,(int)$d['expected_revision'])]);}
        catch(DomainException $e){return $this->error($e);}
    }
    public function restore(Request $request,Exam $exam,MockTest $mock):JsonResponse {
        $this->belongs($mock,$exam);
        $data=$request->validate(['expected_revision'=>'required|integer|min:1']);
        try{return response()->json(['ok'=>true,'data'=>$this->manager->restore($exam,$mock,$request->user()->id,(int)$data['expected_revision'])]);}
        catch(DomainException $e){return $this->error($e);}
    }
    public function destroy(Request $request,Exam $exam,MockTest $mock):JsonResponse {
        $this->belongs($mock,$exam);
        $data=$request->validate(['expected_revision'=>'required|integer|min:1','permanent'=>'required|boolean']);
        try{
            $status=$this->manager->deleteMock($exam,$mock,$request->user()->id,(int)$data['expected_revision'],(bool)$data['permanent']);
            return response()->json(['ok'=>true,'data'=>['status'=>$status]]);
        }catch(DomainException $e){return $this->error($e);}
        catch(\Illuminate\Database\QueryException $e){
            if(!str_starts_with((string)$e->getCode(),'23'))throw $e;
            return response()->json(['ok'=>false,'error'=>'DEPENDENT_RECORDS_PROTECTED'],409);
        }
    }
    public function schedule(Request $request,Exam $exam,MockTest $mock):JsonResponse {return $this->setSchedule($request,$exam,$mock,false);}
    public function reschedule(Request $request,Exam $exam,MockTest $mock):JsonResponse {return $this->setSchedule($request,$exam,$mock,true);}
    private function setSchedule(Request $request,Exam $exam,MockTest $mock,bool $reschedule):JsonResponse {
        $this->belongs($mock,$exam);
        $d=$request->validate(['expected_revision'=>'required|integer|min:1',
            'starts_at'=>'required|string|max:40','join_closes_at'=>'required|string|max:40','ends_at'=>'required|string|max:40',
            'result_releases_at'=>'nullable|string|max:40','allow_late_join'=>'sometimes|boolean']);
        try{$row=$this->schedules->schedule($exam,$mock,$d,$request->user()->id,$reschedule);
            return response()->json(['ok'=>true,'data'=>$row],$reschedule?200:201);}
        catch(DomainException $e){return $this->error($e);}
    }
    public function cancel(Request $request,Exam $exam,MockTest $mock):JsonResponse {
        $this->belongs($mock,$exam);$d=$request->validate(['expected_revision'=>'required|integer|min:1','reason'=>'required|string|max:2000']);
        try{return response()->json(['ok'=>true,'data'=>$this->schedules->cancel($exam,$mock,(int)$d['expected_revision'],$request->user()->id,$d['reason'])]);}
        catch(DomainException $e){return $this->error($e);}
    }
    public function events(Request $request,Exam $exam,MockTest $mock):JsonResponse {
        $this->belongs($mock,$exam);
        return response()->json(['ok'=>true,'data'=>MockTestEvent::where('mock_test_id',$mock->id)->latest('id')->paginate(50)]);
    }
}
