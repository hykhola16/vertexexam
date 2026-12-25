<?php
namespace App\Http\Controllers\Api\V1;
use App\Models\{TestAttempt,TestResult,TestResultDispute,MockTest,Exam};
use App\Services\Billing\FreePremiumPolicy;
use App\Services\Results\ResultEngine;
use App\Domain\Results\ResultScorer;
use DomainException;
use Illuminate\Http\{Request,JsonResponse};
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Storage;
final class TestResultController extends Controller {
    public function __construct(private readonly ResultEngine $engine){}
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
            $res=$this->engine->ensure($attempt);
            $this->engine->verifyResult((int)$res->id);
            $data=['summary'=>$this->engine->summary($res)];
            $isPremium=app(\App\Services\Billing\Entitlements::class)->active((int)$r->user()->id);
            if(!$a->mock_test_id || $isPremium){
                $data['score_breakdown']=$this->engine->scoreBreakdown($res);
                $data['breakdown']=$this->engine->breakdown($res);
            }else $data['details_locked']=true;
            return response()->json(['ok'=>true,'data'=>$data]);
        }catch(DomainException $e){return $this->error($e);}
    }
    public function details(Request $r,int $attempt):JsonResponse {
        try{
            $a=$this->engine->owner((int)$r->user()->id,$attempt);$this->engine->requireVisible($a,'result');
            if($a->mock_test_id && !app(\App\Services\Billing\Entitlements::class)->active((int)$r->user()->id))
                return response()->json(['ok'=>false,'error'=>'PREMIUM_REQUIRED_FOR_DETAILED_RESULT',
                    'required_entitlement'=>'active_premium'],403);
            $res=$this->engine->ensure($attempt);$this->engine->verifyResult((int)$res->id);
            return response()->json(['ok'=>true,'data'=>['summary'=>$this->engine->summary($res),
                'score_breakdown'=>$this->engine->scoreBreakdown($res),'breakdown'=>$this->engine->breakdown($res)]]);
        }catch(DomainException $e){return $this->error($e);}
    }
    public function review(Request $r,int $attempt):JsonResponse {
        $d=$r->validate(['page'=>'sometimes|integer|min:1|max:100000','per_page'=>'sometimes|integer|min:1|max:100',
            'classification'=>'sometimes|in:correct,wrong,explicit_skip,visited_blank,not_visited']);
        try{
            if(!app(\App\Services\Billing\Entitlements::class)->active((int)$r->user()->id)){
                if(isset($d['classification'])&&$d['classification']!=='wrong')return response()->json([
                    'ok'=>false,'error'=>'PREMIUM_REQUIRED_FOR_FULL_REVIEW','required_entitlement'=>'active_premium'],403);
                return response()->json(['ok'=>true,'data'=>$this->freeReview($r,$attempt)]);
            }
            return response()->json(['ok'=>true,'data'=>$this->engine->review($r->user()->id,$attempt,null,
                $d['page']??1,$d['per_page']??25,$d['classification']??null)]);
        }
        catch(DomainException $e){return $this->error($e);}
    }
    public function reviewQuestion(Request $r,int $attempt,int $position):JsonResponse {
        try{
            if(!app(\App\Services\Billing\Entitlements::class)->active((int)$r->user()->id)){
                $rows=$this->freeReview($r,$attempt)['questions'];
                $item=collect($rows)->firstWhere('position',$position);
                if(!$item)return response()->json(['ok'=>false,'error'=>'PREMIUM_REQUIRED_FOR_FULL_REVIEW'],403);
                return response()->json(['ok'=>true,'data'=>['questions'=>[$item]]]);
            }
            return response()->json(['ok'=>true,'data'=>$this->engine->review($r->user()->id,$attempt,$position)]);
        }
        catch(DomainException $e){return $this->error($e);}
    }
    private function freeReview(Request $r,int $attempt):array {
        // Fetch all candidate positions through the already embargo-protected result engine.
        // The free tier sees only a configurable number of WRONG questions, no explanations.
        $wrong=[];
        // Review endpoint is paginated at 100. Keep searching until limit is satisfied
        // so a 200-question mock doesn't silently hide errors in the second half.
        $limit=app(FreePremiumPolicy::class)->limit('free_review_wrong_limit',5);
        for($page=1;$page<=10;$page++){
            $part=$this->engine->review((int)$r->user()->id,$attempt,null,$page,100);
            foreach($part['questions'] as $q){
                if(in_array($q['classification']??'',['wrong','incorrect'],true))$wrong[]=$q;
            }
            if(count($wrong)>=$limit || $page>=(int)($part['pagination']['last_page']??1))break;
        }
        $rows=array_slice($wrong,0,$limit);
        foreach($rows as &$row){$row['explanation_en']=null;$row['explanation_hi']=null;}
        unset($row);
        return ['attempt_id'=>$attempt,'questions'=>$rows,'limited'=>true,
            'upgrade_required'=>true,'pagination'=>['page'=>1,'per_page'=>$limit,'total'=>count($rows),'last_page'=>1]];
    }
    public function media(Request $r,int $attempt,int $position,int $media):mixed {
        try{
            if(!app(\App\Services\Billing\Entitlements::class)->active((int)$r->user()->id)){
                $approved=collect($this->freeReview($r,$attempt)['questions'])->contains('position',$position);
                if(!$approved)return response()->json(['ok'=>false,'error'=>'PREMIUM_REQUIRED_FOR_FULL_REVIEW'],403);
            }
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
            $attempt=TestAttempt::whereKey($res->attempt_id)->firstOrFail();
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
            $a=TestAttempt::findOrFail($result->attempt_id);
            if(!$this->engine->visible($a,'result'))continue;
            $summary=$this->engine->summary($result);
            $progress[]=['attempt_id'=>$result->attempt_id,'exam_id'=>$result->exam_id,
                'mock_test_id'=>$result->mock_test_id,'name_en'=>$summary['name_en'],'name_hi'=>$summary['name_hi'],
                'mock_name_en'=>$summary['mock_name_en'],'mock_name_hi'=>$summary['mock_name_hi'],
                'mock_attempt_number'=>$summary['mock_attempt_number'],'score'=>$summary['score'],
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
