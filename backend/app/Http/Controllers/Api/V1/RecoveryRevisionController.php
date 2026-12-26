<?php
namespace App\Http\Controllers\Api\V1;
use App\Models\Exam;
use App\Services\Recovery\RecoverySessionService;
use DomainException;
use Illuminate\Http\{Request,JsonResponse};
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Storage;
final class RecoveryRevisionController extends Controller {
    public function __construct(private readonly RecoverySessionService $service){}
    private function error(DomainException $e):JsonResponse {
        $code=$e->getMessage();
        $status=match($code){
            'RECOVERY_WEAKNESS_REFRESH_REQUIRED','RECOVERY_ACTIVE_SESSION_EXISTS',
            'RECOVERY_NEW_PRACTICE_REQUIRED','RECOVERY_OFFICIAL_EVIDENCE_CHANGED','RECOVERY_STALE_RESPONSE',
            'RECOVERY_IDEMPOTENCY_REUSED','RECOVERY_ALREADY_FINISHED',
            'RECOVERY_STATUS_NOT_ELIGIBLE','RECOVERY_REVISION_STAGES_REQUIRED'=>409,
            'RECOVERY_ACCESS_DENIED','EXAM_NOT_SELECTED_BY_STUDENT'=>403,
            'PREMIUM_REQUIRED_FOR_REVISION'=>403,
            'RECOVERY_DEADLINE_PASSED'=>410,
            'RECOVERY_FEEDBACK_NOT_RELEASED','RECOVERY_RESULT_NOT_READY'=>425,
            'INSUFFICIENT_INDEPENDENT_RECOVERY_QUESTIONS','INSUFFICIENT_SEEN_REVISION_QUESTIONS'=>409,
            default=>422,
        };
        return response()->json(['ok'=>false,'error'=>$code],$status);
    }
    public function dashboard(Request $r,Exam $exam):JsonResponse {
        try{return response()->json(['ok'=>true,'data'=>$this->service->dashboard((int)$r->user()->id,$exam)]);}
        catch(DomainException $e){return $this->error($e);}
    }
    public function due(Request $r,Exam $exam):JsonResponse {
        try{return response()->json(['ok'=>true,'data'=>$this->service->due((int)$r->user()->id,$exam)]);}
        catch(DomainException $e){return $this->error($e);}
    }
    public function start(Request $r,Exam $exam):JsonResponse {
        $d=$r->validate(['concept_id'=>'required|integer|min:1',
            'mode'=>'required|in:recovery,revision']);
        try{$out=$this->service->start($r->user(),$exam,(int)$d['concept_id'],$d['mode']);
            return response()->json(['ok'=>true,'data'=>$out],$out['resumed']?200:201);
        }catch(DomainException $e){return $this->error($e);}
    }
    public function activeSession(Request $r,Exam $exam):JsonResponse {
        try{return response()->json(['ok'=>true,'data'=>$this->service->resumeAvailable(
            (int)$r->user()->id,$exam)]);}
        catch(DomainException $e){return $this->error($e);}
    }
    public function state(Request $r,int $session):JsonResponse {
        try{return response()->json(['ok'=>true,'data'=>$this->service->state((int)$r->user()->id,$session)]);}
        catch(DomainException $e){return $this->error($e);}
    }
    public function question(Request $r,int $session,int $position):JsonResponse {
        try{return response()->json(['ok'=>true,'data'=>$this->service->question((int)$r->user()->id,$session,$position)]);}
        catch(DomainException $e){return $this->error($e);}
    }
    public function save(Request $r,int $session,int $position):JsonResponse {
        $d=$r->validate(['idempotency_key'=>'required|uuid',
            'expected_revision'=>'required|integer|min:0|max:2147483647',
            'client_sequence'=>'required|integer|min:1|max:2147483647',
            'selected_label'=>'present|nullable|in:A,B,C,D,E',
            'marked_for_review'=>'sometimes|boolean']);
        try{return response()->json(['ok'=>true,'data'=>$this->service->save(
            (int)$r->user()->id,$session,$position,$d)]);}
        catch(DomainException $e){
            if($e->getMessage()==='RECOVERY_STALE_RESPONSE')
                return response()->json(['ok'=>false,'error'=>$e->getMessage(),
                    'recoverable'=>true,'current'=>$this->service->currentResponse(
                        (int)$r->user()->id,$session,$position)],409);
            return $this->error($e);
        }
    }
    public function submit(Request $r,int $session):JsonResponse {
        try{return response()->json(['ok'=>true,'data'=>$this->service->submit((int)$r->user()->id,$session)]);}
        catch(DomainException $e){return $this->error($e);}
    }
    public function result(Request $r,int $session):JsonResponse {
        try{return response()->json(['ok'=>true,'data'=>$this->service->result((int)$r->user()->id,$session)]);}
        catch(DomainException $e){return $this->error($e);}
    }
    public function review(Request $r,int $session,int $position):JsonResponse {
        try{return response()->json(['ok'=>true,'data'=>$this->service->review((int)$r->user()->id,$session,$position)]);}
        catch(DomainException $e){return $this->error($e);}
    }
    public function history(Request $r):JsonResponse {
        $d=$r->validate(['per_page'=>'sometimes|integer|min:1|max:50']);
        return response()->json(['ok'=>true,'data'=>$this->service->history((int)$r->user()->id,
            (int)($d['per_page']??20))]);
    }
    public function media(Request $r,int $session,int $position,int $media):mixed {
        try{
            $a=$this->service->media((int)$r->user()->id,$session,$position,$media);
            $disk=Storage::disk($a->disk);
            abort_unless($disk->exists($a->path),404);
            $bytes=$disk->get($a->path);
            if(!hash_equals((string)$a->sha256,hash('sha256',$bytes)))
                throw new DomainException('RECOVERY_MEDIA_FILE_TAMPERED');
            return response($bytes,200,['Content-Type'=>$a->mime_type,
                'Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff']);
        }catch(DomainException $e){return $this->error($e);}
    }
}
