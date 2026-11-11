<?php
namespace App\Http\Controllers\Api\V1;
use App\Models\StudentNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
final class StudentNotificationController {
    public function index(Request $request): JsonResponse {
        $page=StudentNotification::query()->where('user_id',$request->user()->id)
            ->select(['id','title','message','event_key','read_at','created_at'])
            ->orderByDesc('id')->paginate(20);
        return response()->json(['ok'=>true,'data'=>$page]);
    }
    public function markRead(Request $request,int $notification): JsonResponse {
        $row=StudentNotification::query()->where('user_id',$request->user()->id)->findOrFail($notification);
        if($row->read_at===null)$row->forceFill(['read_at'=>now()])->save();
        return response()->json(['ok'=>true,'data'=>['id'=>$row->id,'read_at'=>$row->read_at]]);
    }
}
