<?php
namespace App\Http\Controllers\Api\V1;
use App\Models\{TestAttempt,TestResult,TestResultDispute,MockTest,Exam};
use App\Services\Results\ResultEngine;
use App\Services\Billing\FreePremiumPolicy;
use App\Domain\Results\ResultScorer;
use DomainException;
use Illuminate\Http\{Request,JsonResponse};
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Storage;
final class TestResultController extends Controller {
    public function __construct(private readonly ResultEngine $engine,private readonly FreePremiumPolicy $freePolicy){}
    private function error(DomainException $e):JsonResponse {
        return response()->json(['ok'=>false,'error'=>$e->getMessage()],match($e->getMessage()){
            'RESULT_NOT_RELEASED','LEADERBOARD_NOT_PUBLISHED','LEADERBOARD_REPUBLISH_REQUIRED'=>423,
            'LEADERBOARD_PARTICIPANT_ONLY'=>403,
            'LEADERBOARD_LIVE_ONLY'=>404,
            'DISPUTE_ALREADY_EXISTS'=>409,
            'RESULT_ATTEMPT_NOT_FINALIZED'=>409,
            default=>422});
    }
    public function show(Request $r,int $attempt):JsonResponse {
        try{$a=$this->engine->owner($r->user()->id,$attempt);$this->engine->requireVisible($a,'result');
            $res=$this->engine->ensure($attempt);$this->engine->verifyResult((int)$res->id);
            return response()->json(['ok'=>true,'data'=>['summary'=>$this->engine->summary($res),
                'score_breakdown'=>$this->engine->scoreBreakdown($res),'breakdown'=>$this->engine->breakdown($res),
                'cohort'=>$this->engine->cohortSummary($a,$res),'timing'=>$this->engine->timingEvidence($res)]]);
        }catch(DomainException $e){return $this->error($e);}
    }
    public function details(Request $r,int $attempt):JsonResponse {
        try{$a=$this->engine->owner((int)$r->user()->id,$attempt);$this->engine->requireVisible($a,'result');
            $res=$this->engine->ensure($attempt);$this->engine->verifyResult((int)$res->id);
            return response()->json(['ok'=>true,'data'=>['summary'=>$this->engine->summary($res),
                'score_breakdown'=>$this->engine->scoreBreakdown($res),'breakdown'=>$this->engine->breakdown($res),
                'cohort'=>$this->engine->cohortSummary($a,$res),'timing'=>$this->engine->timingEvidence($res)]]);
        }catch(DomainException $e){return $this->error($e);}
    }
    public function review(Request $r,int $attempt):JsonResponse {
        $d=$r->validate(['page'=>'sometimes|integer|min:1|max:100000','per_page'=>'sometimes|integer|min:1|max:100',
            'classification'=>'sometimes|in:correct,wrong,explicit_skip,visited_blank,not_visited']);
        try{$data=$this->engine->review($r->user()->id,$attempt,null,
            $d['page']??1,$d['per_page']??25,$d['classification']??null);
            $data['free_review_wrong_limit']=$this->freePolicy->limit('free_review_wrong_limit',3);
            return response()->json(['ok'=>true,'data'=>$data]);}
        catch(DomainException $e){return $this->error($e);}
    }
    public function reviewQuestion(Request $r,int $attempt,int $position):JsonResponse {
        try{return response()->json(['ok'=>true,'data'=>$this->engine->review($r->user()->id,$attempt,$position)]);}
        catch(DomainException $e){return $this->error($e);}
    }
    public function media(Request $r,int $attempt,int $position,int $media):mixed {
        try{
            $asset=$this->engine->reviewMedia($r->user()->id,$attempt,$position,$media);
            $disk=Storage::disk($asset->disk);abort_unless($disk->exists($asset->path),404);
            $bytes=$disk->get($asset->path);
            if(!hash_equals((string)$asset->sha256,hash('sha256',$bytes)))throw new DomainException('FROZEN_REVIEW_MEDIA_CHANGED');
            return response($bytes,200,['Content-Type'=>$asset->mime_type,'Cache-Control'=>'private, no-store',
                'X-Content-Type-Options'=>'nosniff']);
        }catch(DomainException $e){return $this->error($e);}
    }
    public function myResults(Request $r):JsonResponse {
        $d=$r->validate(['exam_id'=>'sometimes|integer|min:1','per_page'=>'sometimes|integer|min:1|max:50']);
        $q=TestResult::where('user_id',$r->user()->id)->with('currentRevision');
        if(isset($d['exam_id']))$q->where('exam_id',$d['exam_id']);
        $page=$q->orderByDesc('id')->paginate($d['per_page']??20);
        $page->getCollection()->transform(function($res){
            // A legacy/cancelled result can outlive its attempt. Do not let one
            // orphaned row break the complete student result history response.
            $attempt=TestAttempt::whereKey($res->attempt_id)->first();
            if(!$attempt)return ['attempt_id'=>$res->attempt_id,'status'=>'attempt_unavailable'];
            return $this->engine->visible($attempt,'result')?$this->engine->summary($res):
                ['attempt_id'=>$res->attempt_id,'status'=>'result_pending_release'];
        });
        return response()->json(['ok'=>true,'data'=>$page]);
    }
    public function analytics(Request $r):JsonResponse {
        $d=$r->validate(['exam_id'=>'sometimes|integer|min:1','limit'=>'sometimes|integer|min:1|max:100']);
        $limit=(int)($d['limit']??30);
        $q=TestResult::where('user_id',$r->user()->id)->with('currentRevision');
        if(isset($d['exam_id']))$q->where('exam_id',$d['exam_id']);
        $results=$q->orderByDesc('id')->limit($limit)->get();$progress=[];
        foreach($results as $result){
            // Keep analytics available even when historical data contains an
            // orphaned test_results row.
            $a=TestAttempt::find($result->attempt_id);
            if(!$a)continue;
            if(!$this->engine->visible($a,'result'))continue;
            $summary=$this->engine->summary($result);
            $progress[]=['attempt_id'=>$result->attempt_id,'exam_id'=>$result->exam_id,
                'mock_test_id'=>$result->mock_test_id,'test_type'=>$summary['test_type'],
                'name_en'=>$summary['name_en'],'name_hi'=>$summary['name_hi'],
                'mock_name_en'=>$summary['mock_name_en'],'mock_name_hi'=>$summary['mock_name_hi'],
                'mock_attempt_number'=>$summary['mock_attempt_number'],'score'=>$summary['score'],
                'maximum_score'=>$summary['maximum_score'],
                'accuracy_pct'=>round((int)$result->currentRevision->accuracy_bps/100,2),
                'finalized_at'=>$a->finalized_at?->toIso8601String()];
        }
        try{
            $subjects=$this->engine->aggregateStudent($r->user()->id,'subjects',$d['exam_id']??null,$limit);
            $topics=$this->engine->aggregateStudent($r->user()->id,'topics',$d['exam_id']??null,$limit);
        }catch(DomainException $e){return $this->error($e);}
        return response()->json(['ok'=>true,'data'=>['progress'=>array_reverse($progress),
            'samples'=>count($progress),'sample_limit'=>$limit,'subjects'=>$subjects,'topics'=>$topics,
            'timing_precision'=>'not_available_until_verified_timing_evidence']]);
    }
    public function breakdownAnalytics(Request $r,string $dimension):JsonResponse {
        $d=$r->validate(['exam_id'=>'sometimes|integer|min:1','sample_limit'=>'sometimes|integer|min:1|max:100']);
        try{return response()->json(['ok'=>true,'data'=>$this->engine->aggregateStudent(
            $r->user()->id,$dimension,$d['exam_id']??null,$d['sample_limit']??30)]);
        }catch(DomainException $e){return $this->error($e);}
    }
    public function leaderboard(Request $r,Exam $exam,MockTest $mock):JsonResponse {
        abort_unless((int)$mock->exam_id===(int)$exam->id,404);
        $d=$r->validate(['page'=>'sometimes|integer|min:1']);
        abort_unless($mock->active_version_id,404);
        try{return response()->json(['ok'=>true,'data'=>$this->engine->leaderboard((int)$mock->active_version_id,
            $r->user()->id,$d['page']??1)]);
        }catch(DomainException $e){return $this->error($e);}
    }
    /** Historical live papers remain accessible after the admin publishes a newer mock version. */
    public function attemptLeaderboard(Request $r,int $attempt):JsonResponse {
        $a=$this->engine->owner((int)$r->user()->id,$attempt);
        $d=$r->validate(['page'=>'sometimes|integer|min:1']);
        try{return response()->json(['ok'=>true,'data'=>$this->engine->leaderboard(
            (int)$a->mock_test_version_id,(int)$r->user()->id,$d['page']??1)]);
        }catch(DomainException $e){return $this->error($e);}
    }
    public function dispute(Request $r,int $attempt):JsonResponse {
        $d=$r->validate(['position'=>'required|integer|min:1|max:1000','reason'=>'required|string|min:15|max:3000']);
        try{$row=$this->engine->dispute($r->user()->id,$attempt,(int)$d['position'],$d['reason']);
            return response()->json(['ok'=>true,'data'=>['id'=>$row->id,'status'=>$row->status]],201);
        }catch(DomainException $e){return $this->error($e);}
    }
}
