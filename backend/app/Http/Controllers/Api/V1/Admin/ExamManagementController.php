<?php
namespace App\Http\Controllers\Api\V1\Admin;
use App\Domain\Taxonomy\PrerequisiteGraph;
use App\Models\Exam;
use App\Models\ExamConceptPrerequisite;
use App\Models\ExamMicroConcept;
use App\Models\ExamSyllabusVersion;
use App\Models\SubjectCatalog;
use App\Services\AuditWriter;
use App\Services\Questions\PatternManager;
use App\Services\Taxonomy\ExamTreeBuilder;
use App\Services\Taxonomy\SyllabusPublisher;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
final class ExamManagementController extends Controller {
    public function __construct(private readonly AuditWriter $audit,private readonly ExamTreeBuilder $tree,private readonly SyllabusPublisher $publisher,private readonly PatternManager $patterns){}
    public function index(Request $request):JsonResponse {
        $d=$request->validate(['q'=>'sometimes|string|max:100','status'=>'sometimes|in:draft,published,archived','per_page'=>'sometimes|integer|min:1|max:100']);
        $q=Exam::query();
        if(isset($d['q']))$q->where(fn($q)=>$q->where('slug','like','%'.$d['q'].'%')->orWhere('name_en','like','%'.$d['q'].'%')->orWhere('name_hi','like','%'.$d['q'].'%'));
        if(isset($d['status']))$q->where('status',$d['status']);
        return response()->json(['ok'=>true,'data'=>$q->orderBy('sort_order')->orderBy('id')->paginate($d['per_page']??25)]);
    }
    public function store(Request $request):JsonResponse {
        $d=$request->validate([
            'slug'=>['required','string','max:80','regex:/^[a-z][a-z0-9_-]{2,79}$/',Rule::unique('exams','slug')],
            'name_en'=>['required','string','max:160','regex:/^[\\x20-\\x7E]+$/'],
            'name_hi'=>'nullable|string|max:160','logo_id'=>'nullable|integer|between:1,5',
            'description_en'=>['nullable','string','max:8000','regex:/^[\\x09\\x0A\\x0D\\x20-\\x7E]*$/D'],
            'syllabus_source_url'=>'nullable|url|starts_with:https://|max:1000',
            'syllabus_source_reference'=>'nullable|string|max:255',
            'syllabus_effective_date'=>'nullable|date_format:Y-m-d',
            'scope'=>'sometimes|in:state,national,other','state_code'=>'nullable|alpha|max:12','sort_order'=>'sometimes|integer|min:0|max:100000',
            'marking_policy'=>'sometimes|required|array',
            'marking_policy.fifth_option_mode'=>'required_with:marking_policy|in:none,decline,answer',
            'marking_policy.correct_marks'=>['required_with:marking_policy','numeric','regex:/^\d{1,5}(?:\.\d{1,3})?$/'],
            'marking_policy.wrong_marks'=>['required_with:marking_policy','numeric','regex:/^-?\d{1,5}(?:\.\d{1,3})?$/'],
            'marking_policy.blank_marks'=>['required_with:marking_policy','numeric','regex:/^-?\d{1,5}(?:\.\d{1,3})?$/'],
            'marking_policy.explicit_skip_marks'=>['required_with:marking_policy','numeric','regex:/^-?\d{1,5}(?:\.\d{1,3})?$/'],
            'marking_policy.source_reference'=>'nullable|string|max:255',
            'marking_policy.source_note'=>'nullable|string|max:4000',
        ]);
        try{$created=DB::transaction(function()use($request,$d){
            $policy=$d['marking_policy']??null;unset($d['marking_policy']);
            $d['name_hi']=$d['name_hi']??$d['name_en'];$d['description_hi']=$d['description_en']??null;
            $exam=Exam::create($d+['status'=>'draft']);
            if($policy){
                $policy['answer_choice_count']=$policy['fifth_option_mode']==='answer'?5:4;
                $this->patterns->draft($exam,$policy,$request->user()->id);
            }
            $this->audit->record($request->user()->id,'exam.create','exam',(string)$exam->id,['slug'=>$exam->slug]);
            return $exam;
        },3);}catch(DomainException $e){return $this->domainError($e);}
        return response()->json(['ok'=>true,'data'=>$created],201);
    }
    public function show(Exam $exam):JsonResponse{return response()->json(['ok'=>true,'data'=>$exam]);}
    public function update(Request $request,Exam $exam):JsonResponse {
        $d=$request->validate(['revision'=>'required|integer|min:1','name_en'=>['sometimes','required','string','max:160','regex:/^[\\x20-\\x7E]+$/'],
            'name_hi'=>'nullable|string|max:160','logo_id'=>'nullable|integer|between:1,5',
            'description_en'=>['nullable','string','max:8000','regex:/^[\\x09\\x0A\\x0D\\x20-\\x7E]*$/D'],
            'syllabus_source_url'=>'nullable|url|starts_with:https://|max:1000',
            'syllabus_source_reference'=>'nullable|string|max:255',
            'syllabus_effective_date'=>'nullable|date_format:Y-m-d','sort_order'=>'sometimes|integer|min:0|max:100000',
            'scope'=>'sometimes|in:state,national,other','state_code'=>'nullable|alpha|max:12']);
        try{$updated=DB::transaction(function()use($request,$exam,$d){
            $row=Exam::whereKey($exam->id)->lockForUpdate()->firstOrFail();
            if($row->status==='archived')throw new DomainException('Archived exam is read-only.');
            if((int)$row->revision!==(int)$d['revision'])throw new DomainException('STALE_REVISION');
            unset($d['revision']);
            if(array_key_exists('name_hi',$d))$d['name_hi']=$d['name_hi']??$d['name_en']??$row->name_en;
            elseif(isset($d['name_en']) && $row->name_hi===$row->name_en)$d['name_hi']=$d['name_en'];
            if(array_key_exists('description_en',$d))$d['description_hi']=$d['description_en'];
            $row->fill($d);$row->revision++;$row->save();
            $this->audit->record($request->user()->id,'exam.update','exam',(string)$row->id);
            return $row;
        },3);}catch(DomainException $e){return $this->domainError($e);}
        return response()->json(['ok'=>true,'data'=>$updated]);
    }
    public function archive(Request $request,Exam $exam):JsonResponse {
        $d=$request->validate(['revision'=>'required|integer|min:1']);
        try{$updated=DB::transaction(function()use($request,$exam,$d){
            $row=Exam::whereKey($exam->id)->lockForUpdate()->firstOrFail();
            if((int)$row->revision!==(int)$d['revision'])throw new DomainException('STALE_REVISION');
            if($row->status==='archived')throw new DomainException('Exam already archived.');
            $row->status='archived';$row->revision++;$row->save();
            $this->audit->record($request->user()->id,'exam.archive','exam',(string)$row->id);
            return $row;
        },3);}catch(DomainException $e){return $this->domainError($e);}
        return response()->json(['ok'=>true,'data'=>$updated]);
    }
    public function working(Exam $exam):JsonResponse {
        return response()->json(['ok'=>true,'data'=>['exam'=>$exam,'working_tree'=>$this->tree->working($exam)]]);
    }
    public function publish(Request $request,Exam $exam):JsonResponse {
        $d=$request->validate(['expected_revision'=>'required|integer|min:1']);
        try{$v=$this->publisher->publish($exam,$request->user()->id,(int)$d['expected_revision']);}catch(DomainException $e){return $this->domainError($e);}
        return response()->json(['ok'=>true,'data'=>['version'=>$v->version,'sha256'=>$v->snapshot_sha256,'published_at'=>$v->published_at]]);
    }
    public function versions(Exam $exam):JsonResponse {
        return response()->json(['ok'=>true,'data'=>ExamSyllabusVersion::where('exam_id',$exam->id)
            ->orderByDesc('version')->get(['id','version','state','snapshot_sha256','published_at'])]);
    }
    public function version(Exam $exam,int $version):JsonResponse {
        $v=ExamSyllabusVersion::where('exam_id',$exam->id)->where('version',$version)->firstOrFail();
        abort_unless(hash_equals($v->snapshot_sha256,hash('sha256',$v->snapshot_json)),409,'Syllabus snapshot integrity check failed.');
        return response()->json(['ok'=>true,'data'=>['version'=>$v->version,'sha256'=>$v->snapshot_sha256,
            'syllabus'=>json_decode($v->snapshot_json,true,512,JSON_THROW_ON_ERROR)]]);
    }
    public function catalog(Request $request):JsonResponse {
        return response()->json(['ok'=>true,'data'=>SubjectCatalog::orderBy('name_en')->paginate(100)]);
    }
    public function addCatalog(Request $request):JsonResponse {
        $d=$request->validate(['code'=>['required','regex:/^[a-z][a-z0-9_-]{1,79}$/',Rule::unique('subject_catalog','code')],
            'name'=>'required|string|max:160']);
        // One original language only, required legacy columns carry the exact same string.
        $d['name_en']=$d['name'];$d['name_hi']=$d['name'];unset($d['name']);
        $catalog=SubjectCatalog::create($d);
        $this->audit->record($request->user()->id,'subject_catalog.create','subject_catalog',(string)$catalog->id,['code'=>$catalog->code]);
        return response()->json(['ok'=>true,'data'=>$catalog],201);
    }
    public function prerequisites(Exam $exam):JsonResponse {
        return response()->json(['ok'=>true,'data'=>ExamConceptPrerequisite::where('exam_id',$exam->id)
            ->orderBy('concept_id')->get()]);
    }
    public function addPrerequisite(Request $request,Exam $exam):JsonResponse {
        $d=$request->validate(['concept_id'=>'required|integer|min:1','prerequisite_concept_id'=>'required|integer|min:1|different:concept_id']);
        try{$edge=DB::transaction(function()use($d,$exam){
            $locked=Exam::whereKey($exam->id)->lockForUpdate()->firstOrFail();
            if($locked->status==='archived')throw new DomainException('Archived exam is read-only.');
            // Only concepts whose entire parent chain is active are valid prerequisite endpoints.
            $ids=ExamMicroConcept::query()->from('exam_micro_concepts as k')
                ->join('exam_category_topics as c','c.id','=','k.category_topic_id')
                ->join('exam_master_topics as m','m.id','=','c.master_topic_id')
                ->join('exam_subjects as s','s.id','=','m.exam_subject_id')
                ->where('k.exam_id',$exam->id)->where('k.is_active',true)
                ->where('c.is_active',true)->where('m.is_active',true)->where('s.is_active',true)
                ->whereIn('k.id',[$d['concept_id'],$d['prerequisite_concept_id']])->pluck('k.id')->all();
            if(count($ids)!==2)throw new DomainException('Both concepts must belong to the selected exam and be active.');
            $pairs=ExamConceptPrerequisite::where('exam_id',$exam->id)->get(['concept_id','prerequisite_concept_id'])
                ->map(fn($p)=>[(int)$p->concept_id,(int)$p->prerequisite_concept_id])->all();
            $pairs[]=[(int)$d['concept_id'],(int)$d['prerequisite_concept_id']];
            PrerequisiteGraph::assertAcyclic($pairs);
            $edge=ExamConceptPrerequisite::firstOrCreate(['exam_id'=>$exam->id,
                'concept_id'=>$d['concept_id'],'prerequisite_concept_id'=>$d['prerequisite_concept_id']]);
            if($edge->wasRecentlyCreated){$locked->revision++;$locked->save();}
            return $edge;
        },3);}catch(DomainException $e){return $this->domainError($e);}
        $this->audit->record($request->user()->id,'prerequisite.add','exam',(string)$exam->id,['edge_id'=>$edge->id]);
        return response()->json(['ok'=>true,'data'=>$edge],201);
    }
    public function removePrerequisite(Request $request,Exam $exam,int $id):JsonResponse {
        DB::transaction(function()use($exam,$id){
            $row=Exam::whereKey($exam->id)->lockForUpdate()->firstOrFail();
            abort_if($row->status==='archived',422,'Exam archived');
            ExamConceptPrerequisite::where('exam_id',$exam->id)->findOrFail($id)->delete();
            $row->revision++;$row->save();
        },3);
        $this->audit->record($request->user()->id,'prerequisite.remove','exam',(string)$exam->id,['edge_id'=>$id]);
        return response()->json(['ok'=>true]);
    }
    private function domainError(DomainException $e):JsonResponse {
        return response()->json(['ok'=>false,'error'=>$e->getMessage()],$e->getMessage()==='STALE_REVISION'?409:422);
    }
}
