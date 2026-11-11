<?php
namespace App\Http\Controllers\Api\V1\Admin;
use App\Models\{MockTestVersion,TestResult,TestResultRevision,TestResultDispute,TestResultReleasePolicy,
    LeaderboardSnapshot,TestResultAuditEvent};
use App\Services\Results\ResultEngine;
use App\Services\AuditWriter;
use DomainException;
use Illuminate\Http\{Request,JsonResponse};
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
final class TestResultManagementController extends Controller {
    public function __construct(private readonly ResultEngine $engine,private readonly AuditWriter $audit){}
    private function error(DomainException $e):JsonResponse {
        return response()->json(['ok'=>false,'error'=>$e->getMessage()],match($e->getMessage()){
            'STALE_RESULT_REVISION','STALE_RELEASE_POLICY_REVISION','PAPER_CORRECTION_ALREADY_PROCESSING',
            'NO_ANSWER_KEY_CHANGE'=>409,
            'RESULT_NOT_RELEASED'=>423,default=>422});
    }
    public function index(Request $r):JsonResponse {
        $d=$r->validate(['exam_id'=>'sometimes|integer|min:1','mock_test_version_id'=>'sometimes|integer|min:1',
            'user_id'=>'sometimes|integer|min:1','per_page'=>'sometimes|integer|min:1|max:100']);
        $q=TestResult::with('currentRevision');
        foreach(['exam_id','mock_test_version_id','user_id'] as $field)if(isset($d[$field]))$q->where($field,$d[$field]);
        $page=$q->latest('id')->paginate($d['per_page']??25);
        $page->getCollection()->transform(fn($result)=>$this->engine->summary($result));
        return response()->json(['ok'=>true,'data'=>$page]);
    }
    public function show(TestResult $result):JsonResponse {
        return response()->json(['ok'=>true,'data'=>['summary'=>$this->engine->summary($result),
            'breakdown'=>$this->engine->breakdown($result),
            'revisions'=>TestResultRevision::where('test_result_id',$result->id)
                ->orderByDesc('revision_no')->get(['id','revision_no','total_score_milli','scoring_sha256','reason','computed_at'])]]);
    }
    public function recalculate(Request $r,TestResult $result):JsonResponse {
        $d=$r->validate(['expected_revision'=>'required|integer|min:1','reason'=>'required|string|min:15|max:200',
            'corrections'=>'required|array|min:1|max:100',
            'corrections.*'=>'required|in:A,B,C,D,E']);
        try{$out=$this->engine->correct($result->id,$r->user()->id,$d['corrections'],$d['reason'],(int)$d['expected_revision']);
            return response()->json(['ok'=>true,'data'=>[...$this->engine->summary($out),
                'paper_correction'=>$this->engine->paperCorrectionStatus((int)$result->mock_test_version_id)]]);
        }catch(DomainException $e){return $this->error($e);}
    }
    /** Published-paper correction, never a student-specific answer-key override. */
    public function correctPaper(Request $r,MockTestVersion $version):JsonResponse {
        $d=$r->validate(['reason'=>'required|string|min:15|max:300',
            'corrections'=>'required|array|min:1|max:1000','corrections.*'=>'required|in:A,B,C,D,E']);
        try{
            $batch=$this->engine->beginPaperCorrection((int)$version->id,(int)$r->user()->id,
                $d['corrections'],$d['reason']);
            $status=$this->engine->processPaperCorrection((int)$batch->id,100);
            return response()->json(['ok'=>true,'data'=>$status],$status['status']==='completed'?201:202);
        }catch(DomainException $e){return $this->error($e);}
    }
    public function correctionStatus(MockTestVersion $version):JsonResponse {
        return response()->json(['ok'=>true,'data'=>$this->engine->paperCorrectionStatus((int)$version->id)]);
    }
    public function processCorrection(Request $r,MockTestVersion $version):JsonResponse {
        $d=$r->validate(['limit'=>'sometimes|integer|min:1|max:500']);
        $status=$this->engine->paperCorrectionStatus((int)$version->id);
        if(!isset($status['batch_id']))return response()->json(['ok'=>false,'error'=>'PAPER_CORRECTION_NOT_FOUND'],404);
        $out=$this->engine->processPaperCorrection((int)$status['batch_id'],$d['limit']??100);
        return response()->json(['ok'=>true,'data'=>$out]);
    }
    public function integrity(TestResult $result):JsonResponse {
        try{return response()->json(['ok'=>true,'data'=>$this->engine->verifyResult((int)$result->id)]);}
        catch(DomainException $e){return $this->error($e);}
    }
    public function release(Request $r,MockTestVersion $version):JsonResponse {
        $d=$r->validate([
            'expected_revision'=>'nullable|integer|min:1',
            'result_releases_at'=>'sometimes|nullable|date',
            'review_releases_at'=>'sometimes|nullable|date',
            'leaderboard_releases_at'=>'sometimes|nullable|date',
            'leaderboard_enabled'=>'sometimes|boolean',
        ]);
        try{$policy=$this->engine->release($version->id,$r->user()->id,$d,$d['expected_revision']??null);
            return response()->json(['ok'=>true,'data'=>$policy]);
        }catch(DomainException $e){return $this->error($e);}
    }
    public function releaseStatus(MockTestVersion $version):JsonResponse {
        $policy=TestResultReleasePolicy::where('mock_test_version_id',$version->id)->first();
        return response()->json(['ok'=>true,'data'=>['mock_test_version_id'=>$version->id,
            'default_show_result_immediately'=>$version->blueprint_snapshot['show_result_immediately']??false,
            'policy'=>$policy]]);
    }
    public function publishLeaderboard(Request $r,MockTestVersion $version):JsonResponse {
        try{$snap=$this->engine->publishLeaderboard($version->id,$r->user()->id);
            return response()->json(['ok'=>true,'data'=>['version'=>$version->id,'revision'=>$snap->revision,
                'count'=>$snap->entry_count,'fingerprint'=>$snap->entries_sha256]],201);
        }catch(DomainException $e){return $this->error($e);}
    }
    public function disputes(Request $r):JsonResponse {
        $d=$r->validate(['status'=>'sometimes|in:open,in_review,resolved,dismissed',
            'exam_id'=>'sometimes|integer|min:1','per_page'=>'sometimes|integer|min:1|max:100']);
        $q=TestResultDispute::query();
        if(isset($d['status']))$q->where('status',$d['status']);
        if(isset($d['exam_id']))$q->whereIn('attempt_id',\App\Models\TestAttempt::where('exam_id',$d['exam_id'])->select('id'));
        return response()->json(['ok'=>true,'data'=>$q->latest('id')->paginate($d['per_page']??25)]);
    }
    public function resolveDispute(Request $r,TestResultDispute $dispute):JsonResponse {
        $d=$r->validate(['status'=>'required|in:in_review,resolved,dismissed',
            'resolution'=>'required|string|min:10|max:3000',
            'correction_batch_id'=>'sometimes|nullable|integer|min:1']);
        try{DB::transaction(function()use($r,$dispute,$d){
            $locked=TestResultDispute::whereKey($dispute->id)->lockForUpdate()->firstOrFail();
            if(in_array($locked->status,['resolved','dismissed'],true))throw new DomainException('DISPUTE_ALREADY_CLOSED');
            if(isset($d['correction_batch_id'])){
                $attempt=\App\Models\TestAttempt::findOrFail($locked->attempt_id);
                $batch=\App\Models\MockAnswerKeyCorrection::whereKey($d['correction_batch_id'])->firstOrFail();
                if((int)$batch->mock_test_version_id!==(int)$attempt->mock_test_version_id)
                    throw new DomainException('DISPUTE_CORRECTION_WRONG_MOCK_VERSION');
                if($d['status']==='resolved' && $batch->status!=='completed')
                    throw new DomainException('DISPUTE_CORRECTION_NOT_FINISHED');
                $locked->correction_batch_id=$batch->id;
            }
            $locked->status=$d['status'];$locked->resolution=$d['resolution'];
            if(in_array($d['status'],['resolved','dismissed'],true)){
                $locked->resolved_by=$r->user()->id;$locked->resolved_at=now('UTC');
            }else{$locked->resolved_by=null;$locked->resolved_at=null;}
            $locked->save();
            $this->audit->record($r->user()->id,'results.dispute.resolve','dispute',(string)$locked->id,
                ['status'=>$locked->status]);
        },3);}
        catch(DomainException $e){return $this->error($e);}
        return response()->json(['ok'=>true,'data'=>['status'=>$d['status']]]);
    }
    public function audit(TestResult $result):JsonResponse {
        return response()->json(['ok'=>true,'data'=>TestResultAuditEvent::where('test_result_id',$result->id)
            ->latest('id')->limit(100)->get()]);
    }
}
