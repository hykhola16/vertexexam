<?php
namespace App\Http\Controllers\Api\V1\Admin;
use App\Models\{TestAttempt,TestAttemptEvent};
use Illuminate\Http\{Request,JsonResponse};
use Illuminate\Routing\Controller;
final class TestAttemptMonitorController extends Controller {
    public function index(Request $request):JsonResponse {
        $d=$request->validate(['exam_id'=>'sometimes|integer|min:1','mock_test_id'=>'sometimes|integer|min:1',
            'status'=>'sometimes|in:active,submitted,auto_submitted','per_page'=>'sometimes|integer|min:1|max:100']);
        $q=TestAttempt::query()->select(['id','user_id','exam_id','mock_test_id','mock_test_version_id',
            'status','started_at','deadline_at','finalized_at','final_reason']);
        foreach(['exam_id','mock_test_id','status'] as $field)if(isset($d[$field]))$q->where($field,$d[$field]);
        return response()->json(['ok'=>true,'data'=>$q->orderByDesc('id')->paginate($d['per_page']??25)]);
    }
    public function show(TestAttempt $attempt):JsonResponse {
        return response()->json(['ok'=>true,'data'=>[
            'id'=>$attempt->id,'user_id'=>$attempt->user_id,'exam_id'=>$attempt->exam_id,
            'mock_test_id'=>$attempt->mock_test_id,'mock_test_version_id'=>$attempt->mock_test_version_id,
            'status'=>$attempt->status,'started_at'=>$attempt->started_at,'deadline_at'=>$attempt->deadline_at,
            'finalized_at'=>$attempt->finalized_at,'final_reason'=>$attempt->final_reason,
            'response_stats'=> $attempt->responses()->selectRaw('response_state, COUNT(*) as total')
                ->groupBy('response_state')->pluck('total','response_state'),
            'events'=>TestAttemptEvent::where('attempt_id',$attempt->id)->latest('id')->limit(100)
                ->get(['event','position','details','created_at']),
        ]]);
    }
}
