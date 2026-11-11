<?php
namespace App\Http\Controllers\Api\V1\Admin;
use App\Models\{Exam,WeaknessAnalysisRun,WeaknessConceptScore,WeaknessEngineVersion};
use App\Services\Weakness\{WeaknessRulesManager,WeaknessAnalysisService};
use App\Support\RuleEditorSchemas;
use DomainException;
use Illuminate\Http\{Request,JsonResponse};
use Illuminate\Routing\Controller;

final class WeaknessManagementController extends Controller {
    public function __construct(private readonly WeaknessRulesManager $rules,
        private readonly WeaknessAnalysisService $engine){}
    private function error(DomainException $e):JsonResponse {
        return response()->json(['ok'=>false,'error'=>$e->getMessage()],409);
    }
    public function rules():JsonResponse {
        return response()->json(['ok'=>true,'data'=>WeaknessEngineVersion::orderByDesc('version')->get()]);
    }
    public function ruleSchema():JsonResponse {
        return response()->json(['ok'=>true,'data'=>RuleEditorSchemas::for('weakness')]);
    }
    public function draft(Request $r):JsonResponse {
        $d=$r->validate(['rules'=>'required|array','rules.*'=>'required|integer|min:1|max:10000']);
        try{$row=$this->rules->draft((int)$r->user()->id,$d['rules']);
            return response()->json(['ok'=>true,'data'=>$row],201);
        }catch(DomainException $e){return $this->error($e);}
    }
    public function publish(Request $r,int $version):JsonResponse {
        $d=$r->validate(['expected_revision'=>'sometimes|integer|min:1']);
        try{return response()->json(['ok'=>true,'data'=>$this->rules->publish((int)$r->user()->id,$version,
            isset($d['expected_revision'])?(int)$d['expected_revision']:null)]);}
        catch(DomainException $e){return $this->error($e);}
    }
    public function updateDraft(Request $r,int $version):JsonResponse {
        $d=$r->validate(['expected_revision'=>'required|integer|min:1','rules'=>'required|array',
            'rules.*'=>'required|integer|min:1|max:10000']);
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
    public function recompute(Request $r):JsonResponse {
        $d=$r->validate(['user_id'=>'required|integer|exists:users,id',
            'exam_id'=>'required|integer|exists:exams,id']);
        try{$run=$this->engine->recompute((int)$d['user_id'],Exam::findOrFail($d['exam_id']));
            return response()->json(['ok'=>true,'data'=>['run_id'=>$run->id,'status'=>$run->status,
                'source_sha256'=>$run->source_sha256]]);
        }catch(DomainException $e){return $this->error($e);}
    }
    public function report(int $user,Exam $exam):JsonResponse {
        try{return response()->json(['ok'=>true,'data'=>$this->engine->report($user,$exam)]);}
        catch(DomainException $e){return $this->error($e);}
    }
    public function jobs(Request $r):JsonResponse {
        $d=$r->validate(['exam_id'=>'sometimes|integer|min:1','user_id'=>'sometimes|integer|min:1',
            'status'=>'sometimes|in:processing,completed,failed','per_page'=>'sometimes|integer|min:1|max:100']);
        $q=WeaknessAnalysisRun::query()->select(['id','user_id','exam_id','syllabus_version_id',
            'engine_version_id','status','source_sha256','result_count','evidence_count','sample_truncated',
            'coverage_bps','assessed_coverage_bps','completed_at','created_at']);
        foreach(['exam_id','user_id','status'] as $field)if(isset($d[$field]))$q->where($field,$d[$field]);
        return response()->json(['ok'=>true,'data'=>$q->orderByDesc('id')->paginate($d['per_page']??25)]);
    }
    public function quality(Request $r):JsonResponse {
        $d=$r->validate(['exam_id'=>'sometimes|integer|min:1']);
        $q=WeaknessAnalysisRun::where('status','completed');
        if(isset($d['exam_id']))$q->where('exam_id',$d['exam_id']);
        // Only aggregate summaries. Never return raw answers, student names or contact data.
        $tot=(clone $q)->count();
        $sampled=(clone $q)->where('sample_truncated',true)->count();
        $empty=(clone $q)->where('evidence_count',0)->count();
        $mean=(clone $q)->avg('assessed_coverage_bps');
        return response()->json(['ok'=>true,'data'=>[
            'completed_runs'=>$tot,'truncated_runs'=>$sampled,'no_evidence_runs'=>$empty,
            'average_assessed_coverage_bps'=>$mean===null?null:(int)round($mean),
            'warning'=>'Confidence is a heuristic evidence score; not a calibrated probability',
            'precision'=>'No question active-time claim without verified timing instrumentation',
        ]]);
    }
    public function overview(Request $r):JsonResponse {
        $d=$r->validate(['exam_id'=>'sometimes|integer|min:1']);
        $q=WeaknessAnalysisRun::where('status','completed');
        if(isset($d['exam_id']))$q->where('exam_id',$d['exam_id']);
        return response()->json(['ok'=>true,'data'=>[
            'completed_runs'=>(clone $q)->count(),
            'latest_runs'=>(clone $q)->select(['id','exam_id','engine_version_id','result_count',
                'coverage_bps','assessed_coverage_bps','completed_at'])->orderByDesc('id')->limit(25)->get(),
            'privacy'=>'Aggregate counts; per-student data requires learning.manage permission',
        ]]);
    }
}
