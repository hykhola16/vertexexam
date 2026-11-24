<?php
namespace App\Http\Controllers\Api\V1;
use App\Models\{Exam,MockTest,TestAttempt};
use App\Services\Attempts\AttemptEngine;
use DomainException;
use Illuminate\Http\{Request,JsonResponse};
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Storage;
use Throwable;

final class TestAttemptController extends Controller {
    public function __construct(private readonly AttemptEngine $engine){}
    private function error(DomainException $e):JsonResponse {
        $code=$e->getMessage();
        $status=match($code){
            'ENTITLEMENT_VERIFICATION_NOT_CONFIGURED','PREMIUM_REQUIRED_FOR_MOCK',
                'EXAM_NOT_SELECTED_BY_STUDENT','STUDENT_ACCOUNT_INACTIVE'=>403,
            'ATTEMPT_LIMIT_REACHED','STALE_RESPONSE_SEQUENCE','STALE_RESPONSE_REVISION','IDEMPOTENCY_KEY_REUSED',
                'ATTEMPT_ALREADY_FINALIZED','LIVE_TEST_UNAVAILABLE'=>409,
            'ATTEMPT_DEADLINE_EXPIRED','ATTEMPT_NOT_ACTIVE','LIVE_TEST_ENDED','LIVE_JOIN_WINDOW_CLOSED'=>410,
            'LIVE_TEST_NOT_STARTED'=>425,
            default=>422,
        };
        return response()->json(['ok'=>false,'error'=>$code],$status);
    }
    public function start(Request $request,Exam $exam,MockTest $mock):JsonResponse {
        abort_unless((int)$mock->exam_id===(int)$exam->id,404);
        try{
            $attempt=$this->engine->start($request->user(),$exam,$mock);
            $data=$this->engine->state($attempt);
            $data['resumed']=!$attempt->wasRecentlyCreated;
            return response()->json(['ok'=>true,'data'=>$data],$attempt->wasRecentlyCreated?201:200);
        }catch(DomainException $e){return $this->error($e);}
    }
    public function myAttempts(Request $request):JsonResponse {
        $data=$request->validate(['status'=>'sometimes|in:active,paused,submitted,auto_submitted',
            'per_page'=>'sometimes|integer|min:1|max:50']);
        $query=TestAttempt::where('user_id',$request->user()->id)
            ->select(['id','user_id','exam_id','mock_test_id','mock_test_version_id','status',
                'started_at','deadline_at','finalized_at','last_position'])
            ->with('version:id,name_en,name_hi');
        if(isset($data['status'])) {
            // A paused attempt is still resumable and must remain visible in the
            // student's Continue/Resume surfaces when the client asks for active work.
            if($data['status']==='active')$query->whereIn('status',['active','paused']);
            else $query->where('status',$data['status']);
        }
        $page=$query->latest('id')->paginate($data['per_page']??20);
        $page->getCollection()->transform(function(TestAttempt $attempt){
            $version=$attempt->version;
            $nameEn=$version?->name_en;
            $nameHi=$version?->name_hi;
            $attempt->setAttribute('name_en',$nameEn);
            $attempt->setAttribute('name_hi',$nameHi);
            $attempt->setAttribute('mock_name_en',$nameEn);
            $attempt->setAttribute('mock_name_hi',$nameHi);
            $attempt->setAttribute('mock_attempt_number',TestAttempt::where('user_id',$attempt->user_id)
                ->where('mock_test_id',$attempt->mock_test_id)->where('id','<=',$attempt->id)->count());
            $attempt->unsetRelation('version');
            return $attempt;
        });
        return response()->json(['ok'=>true,'data'=>$page]);
    }
    public function state(Request $request,int $attempt):JsonResponse {
        try{return response()->json(['ok'=>true,'data'=>$this->engine->detail($request->user()->id,$attempt)]);}
        catch(DomainException $e){return $this->error($e);}
    }
    public function heartbeat(Request $request,int $attempt):JsonResponse {
        try{return response()->json(['ok'=>true,'data'=>$this->engine->heartbeat($request->user()->id,$attempt)]);}
        catch(DomainException $e){return $this->error($e);}
    }
    public function pause(Request $request,int $attempt):JsonResponse {
        try{return response()->json(['ok'=>true,'data'=>$this->engine->pause($request->user()->id,$attempt)]);}
        catch(DomainException $e){return $this->error($e);}
    }
    public function resume(Request $request,int $attempt):JsonResponse {
        try{return response()->json(['ok'=>true,'data'=>$this->engine->resume($request->user()->id,$attempt)]);}
        catch(DomainException $e){return $this->error($e);}
    }
    public function question(Request $request,int $attempt,int $position):JsonResponse {
        try{return response()->json(['ok'=>true,'data'=>$this->engine->question($request->user()->id,$attempt,$position)]);}
        catch(DomainException $e){return $this->error($e);}
    }
    public function visit(Request $request,int $attempt):JsonResponse {
        $data=$request->validate(['position'=>'required|integer|min:1|max:1000']);
        try{return response()->json(['ok'=>true,'data'=>$this->engine->visit($request->user()->id,$attempt,(int)$data['position'])]);}
        catch(DomainException $e){return $this->error($e);}
    }
    public function save(Request $request,int $attempt,int $position):JsonResponse {
        $data=$request->validate(['idempotency_key'=>'required|uuid','client_sequence'=>'required|integer|min:1|max:2147483647',
            'expected_revision'=>'required|integer|min:0|max:2147483647',
            'selected_label'=>'sometimes|nullable|in:A,B,C,D,E','marked_for_review'=>'sometimes|boolean']);
        try{return response()->json(['ok'=>true,'data'=>$this->engine->save($request->user()->id,$attempt,$position,$data)]);}
        catch(DomainException $e){
            if(in_array($e->getMessage(),['STALE_RESPONSE_SEQUENCE','STALE_RESPONSE_REVISION'],true)) {
                $current=$this->engine->currentResponse($request->user()->id,$attempt,$position);
                return response()->json(['ok'=>false,'error'=>$e->getMessage(),
                    'recoverable'=>true,'current'=>$current],409);
            }
            return $this->error($e);
        }
    }
    public function submit(Request $request,int $attempt):JsonResponse {
        try{return response()->json(['ok'=>true,'data'=>$this->engine->submit($request->user()->id,$attempt)]);}
        catch(DomainException $e){return $this->error($e);}
    }
    public function media(Request $request,int $attempt,int $position,int $media):mixed {
        try{
            $asset=$this->engine->questionMedia($request->user()->id,$attempt,$position,$media);
            // Only a private asset already approved for this student's frozen question may be served.
            $disk=Storage::disk($asset->disk);
            abort_unless($disk->exists($asset->path),404);
            $bytes=$disk->get($asset->path);
            if(!hash_equals((string)$asset->sha256,hash('sha256',$bytes)))
                throw new DomainException('FROZEN_MEDIA_BLOB_TAMPERED');
            return response($bytes,200,['Content-Type'=>$asset->mime_type,
                'Cache-Control'=>'private, no-store, max-age=0',
                'X-Content-Type-Options'=>'nosniff']);
        }catch(DomainException $e){return $this->error($e);}
    }
}
