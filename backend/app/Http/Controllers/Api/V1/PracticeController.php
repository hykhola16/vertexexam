<?php
namespace App\Http\Controllers\Api\V1;
use App\Models\Exam;
use App\Services\Practice\{PracticeSessionService,PracticeShortageException,PracticeSelector};
use DomainException;
use Illuminate\Http\{Request,JsonResponse};
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Cache;
use App\Jobs\RecomputeStudentWeakness;
use Illuminate\Support\Facades\Storage;

final class PracticeController extends Controller {
    public function __construct(private readonly PracticeSessionService $sessions,
        private readonly PracticeSelector $selector){}
    private function error(DomainException $e):JsonResponse {
        $code=$e->getMessage();
        $status=match($code){
            'PRACTICE_ACTIVE_SESSION_RESUME_OR_FINISH','PRACTICE_STALE_RESPONSE_REVISION',
            'PRACTICE_STALE_RESPONSE_SEQUENCE','PRACTICE_IDEMPOTENCY_KEY_REUSED',
            'PRACTICE_SESSION_FINALIZED','PRACTICE_WEAKNESS_REFRESH_REQUIRED'=>409,
            'PRACTICE_STUDENT_OR_EXAM_INACTIVE','EXAM_NOT_SELECTED_BY_STUDENT'=>403,
            'PRACTICE_SESSION_EXPIRED','PRACTICE_SESSION_PAUSED'=>410,
            'PRACTICE_RESULT_NOT_READY','PRACTICE_FEEDBACK_NOT_RELEASED'=>425,
            'PRACTICE_ANSWER_ALREADY_LOCKED'=>409,
            default=>422,
        };
        return response()->json(['ok'=>false,'error'=>$code],$status);
    }
    private function queueRefresh(int $userId,int $examId):void {
        $key='practice:weakness:queued:'.$userId.':'.$examId;
        if(Cache::add($key,1,60))
            RecomputeStudentWeakness::dispatch($userId,$examId)->onQueue('learning')->afterCommit();
    }
    public function modes(Request $r,Exam $exam):JsonResponse {
        try{
            $data=$this->sessions->modes($exam,(int)$r->user()->id);
            $policy=app(\App\Services\Billing\FreePremiumPolicy::class)->status($r->user());
            $data['billing_access']=$policy;
            if(!$policy['premium'])$data['default_questions']=min((int)$data['max_questions'],max(0,(int)$policy['free_practice_remaining']));
            if(!empty($data['refresh_pending']) || $data['weakness_status']==='refresh_required'){
                try{$this->queueRefresh((int)$r->user()->id,(int)$exam->id);}
                catch(\Throwable $e){report($e);}
            }
            return response()->json(['ok'=>true,'data'=>$data]);
        }catch(DomainException $e){return $this->error($e);}
    }
    public function start(Request $r,Exam $exam):JsonResponse {
        $d=$r->validate([
            'mode'=>'required|in:weakness,coverage_gap,subject,topic,smart_mixed',
            'question_count'=>'sometimes|integer|min:1|max:50','check_size'=>'sometimes|boolean',
            'subject_id'=>'sometimes|nullable|integer|min:1',
            'topic_id'=>'sometimes|nullable|integer|min:1',
            'concept_id'=>'sometimes|nullable|integer|min:1',
            'difficulty'=>'sometimes|in:adaptive,easy,medium,hard',
        ]);
        if(!isset($d['question_count']) && !app(\App\Services\Billing\Entitlements::class)->active((int)$r->user()->id)) {
            $remaining=app(\App\Services\Billing\FreePremiumPolicy::class)->status($r->user())['free_practice_remaining'];
            if($remaining<1)return response()->json(['ok'=>false,'error'=>'FREE_PRACTICE_DAILY_LIMIT_REACHED'],403);
            $d['question_count']=min(10,$remaining);
        }
        try{$result=$this->sessions->start($r->user(),$exam,$d);
            return response()->json(['ok'=>true,'data'=>$result],($result['resumed']||isset($result['available']))?200:201);
        }catch(PracticeShortageException $e){
            return response()->json(['ok'=>false,'error'=>$e->getMessage(),
                'shortage'=>$e->shortage],409);
        }catch(DomainException $e){
            if($e->getMessage()==='PRACTICE_WEAKNESS_REFRESH_REQUIRED')
                $this->queueRefresh((int)$r->user()->id,(int)$exam->id);
            return $this->error($e);
        }catch(\Throwable $e){
            report($e);
            return response()->json(['ok'=>false,'error'=>'PRACTICE_START_FAILED'],500);
        }
    }
    public function session(Request $r,int $session):JsonResponse {
        try{return response()->json(['ok'=>true,'data'=>$this->sessions->state((int)$r->user()->id,$session)]);}
        catch(DomainException $e){return $this->error($e);}
    }
    public function pause(Request $r,int $session):JsonResponse {
        try{return response()->json(['ok'=>true,'data'=>$this->sessions->pause((int)$r->user()->id,$session)]);}
        catch(DomainException $e){return $this->error($e);}
    }
    public function resume(Request $r,int $session):JsonResponse {
        try{return response()->json(['ok'=>true,'data'=>$this->sessions->resume((int)$r->user()->id,$session)]);}
        catch(DomainException $e){return $this->error($e);}
    }
    public function question(Request $r,int $session,int $position):JsonResponse {
        try{return response()->json(['ok'=>true,'data'=>$this->sessions->question((int)$r->user()->id,$session,$position)]);}
        catch(DomainException $e){return $this->error($e);}
    }
    public function save(Request $r,int $session,int $position):JsonResponse {
        $d=$r->validate(['idempotency_key'=>'required|uuid',
            'expected_revision'=>'required|integer|min:0|max:2147483647',
            'client_sequence'=>'required|integer|min:1|max:2147483647',
            'selected_label'=>'present|nullable|in:A,B,C,D,E',
            'marked_for_review'=>'sometimes|boolean']);
        try{return response()->json(['ok'=>true,'data'=>$this->sessions->save(
            (int)$r->user()->id,$session,$position,$d)]);
        }catch(DomainException $e){
            if(in_array($e->getMessage(),['PRACTICE_STALE_RESPONSE_REVISION',
                'PRACTICE_STALE_RESPONSE_SEQUENCE'],true)){
                return response()->json(['ok'=>false,'error'=>$e->getMessage(),
                    'recoverable'=>true,'current'=>$this->sessions->currentResponse(
                        (int)$r->user()->id,$session,$position)],409);
            }
            return $this->error($e);
        }
    }
    public function submit(Request $r,int $session):JsonResponse {
        try{return response()->json(['ok'=>true,'data'=>$this->sessions->submit((int)$r->user()->id,$session)]);}
        catch(DomainException $e){return $this->error($e);}
    }
    public function result(Request $r,int $session):JsonResponse {
        try{return response()->json(['ok'=>true,'data'=>$this->sessions->result((int)$r->user()->id,$session)]);}
        catch(DomainException $e){return $this->error($e);}
    }
    public function review(Request $r,int $session,int $position):JsonResponse {
        try{return response()->json(['ok'=>true,'data'=>$this->sessions->reviewQuestion(
            (int)$r->user()->id,$session,$position)]);}
        catch(DomainException $e){return $this->error($e);}
    }
    public function feedback(Request $r,int $session,int $position):JsonResponse {
        try{return response()->json(['ok'=>true,'data'=>$this->sessions->feedbackQuestion((int)$r->user()->id,$session,$position)]);}
        catch(DomainException $e){return $this->error($e);}
    }
    public function progress(Request $r,Exam $exam):JsonResponse {
        try{return response()->json(['ok'=>true,'data'=>$this->sessions->progress((int)$r->user()->id,$exam)]);}
        catch(DomainException $e){return $this->error($e);}
    }
    public function history(Request $r):JsonResponse {
        $d=$r->validate(['per_page'=>'sometimes|integer|min:1|max:50']);
        return response()->json(['ok'=>true,'data'=>$this->sessions->history((int)$r->user()->id,
            (int)($d['per_page']??20))]);
    }
    public function media(Request $r,int $session,int $position,int $media):mixed {
        try{
            $asset=$this->sessions->media((int)$r->user()->id,$session,$position,$media);
            $disk=Storage::disk($asset->disk);
            abort_unless($disk->exists($asset->path),404);
            $bytes=$disk->get($asset->path);
            if(!hash_equals((string)$asset->sha256,hash('sha256',$bytes)))
                throw new DomainException('PRACTICE_MEDIA_BLOB_TAMPERED');
            return response($bytes,200,['Content-Type'=>$asset->mime_type,
                'Cache-Control'=>'private, no-store, max-age=0','X-Content-Type-Options'=>'nosniff']);
        }catch(DomainException $e){return $this->error($e);}
    }
}
