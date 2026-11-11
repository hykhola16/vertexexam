<?php
namespace App\Http\Controllers\Api\V1\Admin;
use App\Domain\Practice\PracticePolicy;
use App\Models\{PracticeEvidenceExport,PracticeRuleVersion,PracticeSession};
use App\Services\Practice\{PracticeRulesManager,PracticeSessionService};
use App\Support\RuleEditorSchemas;
use DomainException;
use Illuminate\Http\{JsonResponse,Request};
use Illuminate\Routing\Controller;
class PracticeManagementController extends Controller {
    public function __construct(private readonly PracticeRulesManager $rules,
        private readonly PracticeSessionService $sessions){}
    private function error(DomainException $e):JsonResponse {
        return response()->json(['ok'=>false,'error'=>$e->getMessage()],409);
    }
    public function rules():JsonResponse {
        return response()->json(['ok'=>true,'data'=>PracticeRuleVersion::orderByDesc('version')->get()]);
    }
    public function ruleSchema():JsonResponse {
        return response()->json(['ok'=>true,'data'=>RuleEditorSchemas::for('practice')]);
    }
    public function draft(Request $r):JsonResponse {
        $d=$r->validate(['rules'=>'required|array','rules.*'=>'required']);
        try{$row=$this->rules->draft((int)$r->user()->id,$d['rules']);
            return response()->json(['ok'=>true,'data'=>$row],201);
        }catch(DomainException $e){return $this->error($e);}
    }
    public function publish(Request $r,int $version):JsonResponse {
        $d=$r->validate(['expected_revision'=>'sometimes|integer|min:1']);
        try{return response()->json(['ok'=>true,'data'=>$this->rules->publish(
            (int)$r->user()->id,$version,isset($d['expected_revision'])?(int)$d['expected_revision']:null)]);}
        catch(DomainException $e){return $this->error($e);}
    }
    public function updateDraft(Request $r,int $version):JsonResponse {
        $d=$r->validate(['expected_revision'=>'required|integer|min:1','rules'=>'required|array','rules.*'=>'required']);
        try{return response()->json(['ok'=>true,'data'=>$this->rules->updateDraft((int)$r->user()->id,
            $version,(int)$d['expected_revision'],$d['rules'])]);}
        catch(DomainException $e){return $this->error($e);}
    }
    public function discardDraft(Request $r,int $version):JsonResponse {
        $d=$r->validate(['expected_revision'=>'required|integer|min:1']);
        try{$this->rules->discardDraft((int)$r->user()->id,$version,(int)$d['expected_revision']);
            return response()->json(['ok'=>true,'data'=>['discarded'=>true,'version'=>$version]]);}
        catch(DomainException $e){return $this->error($e);}
    }
    public function sessions(Request $r):JsonResponse {
        $d=$r->validate(['exam_id'=>'sometimes|integer|min:1',
            'mode'=>'sometimes|in:weakness,coverage_gap,subject,topic,smart_mixed',
            'status'=>'sometimes|in:active,submitted,expired',
            'per_page'=>'sometimes|integer|min:1|max:100']);
        $q=PracticeSession::query()->select(['id','user_id','exam_id','mode','question_count',
            'status','started_at','deadline_at','submitted_at']);
        foreach(['exam_id','mode','status'] as $key)if(isset($d[$key]))$q->where($key,$d[$key]);
        return response()->json(['ok'=>true,'data'=>$q->orderByDesc('id')->paginate($d['per_page']??25)]);
    }
    public function overview(Request $r):JsonResponse {
        $d=$r->validate(['exam_id'=>'sometimes|integer|min:1']);
        $q=PracticeSession::query();
        if(isset($d['exam_id']))$q->where('exam_id',$d['exam_id']);
        $byMode=(clone $q)->selectRaw('mode, COUNT(*) as total')->groupBy('mode')->pluck('total','mode');
        return response()->json(['ok'=>true,'data'=>[
            'sessions'=>(clone $q)->count(),'active'=>(clone $q)->where('status','active')->count(),
            'finished'=>(clone $q)->whereIn('status',['submitted','expired'])->count(),
            'by_mode'=>$byMode,'evidence_exports'=>PracticeEvidenceExport::query()
                ->when(isset($d['exam_id']),fn($v)=>$v->where('exam_id',$d['exam_id']))->count(),
            'note'=>'Practice evidence exports are distinct from scored official mock results',
        ]]);
    }
    public function expire(Request $r):JsonResponse {
        $d=$r->validate(['limit'=>'sometimes|integer|min:1|max:500']);
        try{return response()->json(['ok'=>true,'data'=>['expired'=>$this->sessions->expireBatch($d['limit']??100)]]);}
        catch(DomainException $e){return $this->error($e);}
    }
}
