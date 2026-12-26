<?php
namespace App\Http\Controllers\Api\V1;
use App\Models\{Exam,MockTest,TestAttempt};
use App\Services\Attempts\AttemptEngine;
use App\Services\Results\ResultEngine;
use DomainException;
use Illuminate\Http\{Request,JsonResponse};
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Storage;
use Throwable;

final class TestAttemptController extends Controller {
    public function __construct(private readonly AttemptEngine $engine,private readonly ResultEngine $results){}
    private function error(DomainException $e):JsonResponse {
        $code=$e->getMessage();
        $status=match($code){
            'ENTITLEMENT_VERIFICATION_NOT_CONFIGURED','PREMIUM_REQUIRED_FOR_MOCK',
                'EXAM_NOT_SELECTED_BY_STUDENT','STUDENT_ACCOUNT_INACTIVE'=>403,
            'ATTEMPT_LIMIT_REACHED','INSTRUCTIONS_VERSION_CHANGED','STALE_RESPONSE_SEQUENCE','STALE_RESPONSE_REVISION','IDEMPOTENCY_KEY_REUSED',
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
            $selection=$request->validate(['selected_exam_slug'=>'sometimes|string|max:80',
                'instruction_version_id'=>'required|integer|min:1','instructions_accepted'=>'required|accepted']);
            $attempt=$this->engine->start($request->user(),$exam,$mock,$selection['selected_exam_slug']??null,
                (int)$selection['instruction_version_id'],true);
            $data=$this->engine->state($attempt);
            $data['resumed']=!$attempt->wasRecentlyCreated;
            return response()->json(['ok'=>true,'data'=>$data],$attempt->wasRecentlyCreated?201:200);
        }catch(DomainException $e){return $this->error($e);}
    }
    public function myAttempts(Request $request):JsonResponse {
        $data=$request->validate(['status'=>'sometimes|in:active,paused,submitted,auto_submitted,in_progress,completed',
            'exam_id'=>'sometimes|integer|min:1','per_page'=>'sometimes|integer|min:1|max:50']);
        $query=TestAttempt::where('user_id',$request->user()->id)
            ->select(['id','user_id','exam_id','mock_test_id','mock_test_version_id','status',
                'started_at','deadline_at','finalized_at','last_position'])
            ->with(['version:id,name_en,name_hi,test_type','result.currentRevision']);
        if(isset($data['exam_id']))$query->where('exam_id',$data['exam_id']);
        if(isset($data['status'])) {
            if($data['status']==='in_progress'||$data['status']==='active')$query->whereIn('status',['active','paused']);
            elseif($data['status']==='completed')$query->whereIn('status',['submitted','auto_submitted']);
            else $query->where('status',$data['status']);
        }
        $page=$query->latest('id')->paginate($data['per_page']??20);
        $page->getCollection()->transform(function(TestAttempt $attempt){
            $version=$attempt->version;
            $result=$attempt->result;
            $inProgress=in_array($attempt->status,['active','paused'],true);
            $visible=$result && $this->results->visible($attempt,'result');
            $nameEn=$version?->name_en;
            $nameHi=$version?->name_hi;
            $attempt->setAttribute('attempt_id',$attempt->id);
            $attempt->setAttribute('name_en',$nameEn);
            $attempt->setAttribute('name_hi',$nameHi);
            $attempt->setAttribute('mock_name_en',$nameEn);
            $attempt->setAttribute('mock_name_hi',$nameHi);
            $attempt->setAttribute('test_type',$version?->test_type);
            $attempt->setAttribute('result_status',$inProgress?'not_ready':(!$result?'processing':(!$visible?'pending_release':'released')));
            $attempt->setAttribute('result_summary',$visible?$this->results->summary($result):null);
            $attempt->setAttribute('mock_attempt_number',TestAttempt::where('user_id',$attempt->user_id)
                ->where('mock_test_id',$attempt->mock_test_id)->where('id','<=',$attempt->id)->count());
            // The loaded relation contains score revisions. Never serialize it directly;
            // only the release-checked, minimal result_summary above may leave this endpoint.
            $attempt->unsetRelation('result');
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
    public function timing(Request $request,int $attempt):JsonResponse {
        $data=$request->validate(['position'=>'required|integer|min:1|max:1000',
            'segment_id'=>'required|uuid','duration_seconds'=>'required|integer|min:1|max:60']);
        try{return response()->json(['ok'=>true,'data'=>$this->engine->recordQuestionTime(
            (int)$request->user()->id,$attempt,(int)$data['position'],$data['segment_id'],(int)$data['duration_seconds'])]);}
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
