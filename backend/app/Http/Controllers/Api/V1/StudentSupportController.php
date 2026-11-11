<?php
namespace App\Http\Controllers\Api\V1;
use App\Models\SupportTicket;
use App\Models\StudentNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
final class StudentSupportController {
    public function index(Request $request):JsonResponse {
        return response()->json(['ok'=>true,'data'=>SupportTicket::query()->where('user_id',$request->user()->id)
            ->select(['id','subject','status','priority','created_at','resolved_at'])->latest('id')->paginate(20)]);
    }
    public function create(Request $request):JsonResponse {
        $d=$request->validate(['subject'=>'required|string|min:4|max:200','description'=>'required|string|min:10|max:10000']);
        $row=DB::transaction(function()use($request,$d){
            $row=SupportTicket::create($d+['user_id'=>$request->user()->id,'status'=>'open','priority'=>'normal']);
            StudentNotification::create(['user_id'=>$request->user()->id,'event_key'=>'support.created',
                'title'=>'Support ticket received',
                'message'=>'Your ticket #'.$row->id.' was received. You can review its status in Support.']);
            return $row;
        },3);
        return response()->json(['ok'=>true,'data'=>$row->only(['id','subject','status','created_at'])],201);
    }
}
