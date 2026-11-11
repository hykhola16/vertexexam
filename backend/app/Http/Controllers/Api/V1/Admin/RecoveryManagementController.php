<?php
namespace App\Http\Controllers\Api\V1\Admin;
use App\Domain\Recovery\RecoveryRules;
use App\Models\{RecoverySession,RecoveryRevisionSchedule,StudentConceptRecoveryState,RecoveryStateEvent};
use App\Services\Recovery\{RecoveryRuleManager,RecoverySessionService};
use App\Support\RuleEditorSchemas;
use DomainException;
use Illuminate\Http\{Request,JsonResponse};
use Illuminate\Routing\Controller;
final class RecoveryManagementController extends Controller {
    public function __construct(private readonly RecoveryRuleManager $rules,
        private readonly RecoverySessionService $engine){}
    public function overview(Request $r):JsonResponse {
        return response()->json(['ok'=>true,'data'=>[
            'active_sessions'=>RecoverySession::where('status','active')->count(),
            'provisional_concepts'=>StudentConceptRecoveryState::where('status','provisional')->count(),
            'verified_concepts'=>StudentConceptRecoveryState::where('status','verified')->count(),
            'needs_practice'=>StudentConceptRecoveryState::where('status','needs_practice')->count(),
            'revisions_due'=>RecoveryRevisionSchedule::where('status','pending')
                ->where('due_at','<=',now('UTC'))->count(),
        ]]);
    }
    public function sessions(Request $r):JsonResponse {
        $d=$r->validate(['exam_id'=>'sometimes|integer|min:1','status'=>'sometimes|in:active,submitted,expired',
            'per_page'=>'sometimes|integer|min:1|max:100']);
        $q=RecoverySession::query();
        if(isset($d['exam_id']))$q->where('exam_id',$d['exam_id']);
        if(isset($d['status']))$q->where('status',$d['status']);
        return response()->json(['ok'=>true,'data'=>$q->orderByDesc('id')->paginate((int)($d['per_page']??25))]);
    }
    public function events(Request $r):JsonResponse {
        $d=$r->validate(['exam_id'=>'sometimes|integer|min:1','per_page'=>'sometimes|integer|min:1|max:100']);
        $q=RecoveryStateEvent::query();
        if(isset($d['exam_id'])){
            $ids=StudentConceptRecoveryState::where('exam_id',$d['exam_id'])->select('id');
            $q->whereIn('state_id',$ids);
        }
        return response()->json(['ok'=>true,'data'=>$q->orderByDesc('id')->paginate((int)($d['per_page']??25))]);
    }
    public function versions():JsonResponse {
        return response()->json(['ok'=>true,'data'=>$this->rules->versions()]);
    }
    public function ruleSchema():JsonResponse {
        return response()->json(['ok'=>true,'data'=>RuleEditorSchemas::for('recovery')]);
    }
    public function draft(Request $r):JsonResponse {
        $values=$r->validate(['rules'=>'required|array']);
        try{$rules=RecoveryRules::validate($values['rules']);
            $row=$this->rules->draft((int)$r->user()->id,$rules);
            return response()->json(['ok'=>true,'data'=>$row],201);
        }catch(DomainException $e){return response()->json(['ok'=>false,'error'=>$e->getMessage()],422);}
    }
    public function publish(Request $r,int $version):JsonResponse {
        $d=$r->validate(['expected_revision'=>'sometimes|integer|min:1']);
        try{return response()->json(['ok'=>true,'data'=>$this->rules->publish((int)$r->user()->id,$version,
            isset($d['expected_revision'])?(int)$d['expected_revision']:null)]);}
        catch(DomainException $e){return response()->json(['ok'=>false,'error'=>$e->getMessage()],409);}
    }
    public function updateDraft(Request $r,int $version):JsonResponse {
        $d=$r->validate(['expected_revision'=>'required|integer|min:1','rules'=>'required|array']);
        try{$rules=RecoveryRules::validate($d['rules']);return response()->json(['ok'=>true,
            'data'=>$this->rules->updateDraft((int)$r->user()->id,$version,(int)$d['expected_revision'],$rules)]);}
        catch(DomainException $e){return response()->json(['ok'=>false,'error'=>$e->getMessage()],422);}
    }
    public function discardDraft(Request $r,int $version):JsonResponse {
        $d=$r->validate(['expected_revision'=>'required|integer|min:1']);
        try{$this->rules->discardDraft((int)$r->user()->id,$version,(int)$d['expected_revision']);
            return response()->json(['ok'=>true,'data'=>['discarded'=>true,'version'=>$version]]);}
        catch(DomainException $e){return response()->json(['ok'=>false,'error'=>$e->getMessage()],409);}
    }
    public function expire(Request $r):JsonResponse {
        $d=$r->validate(['limit'=>'sometimes|integer|min:1|max:500']);
        return response()->json(['ok'=>true,'data'=>['expired'=>$this->engine->expireBatch((int)($d['limit']??100))]]);
    }
}
