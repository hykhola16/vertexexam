<?php
namespace App\Http\Controllers\Api\V1\Admin;
use App\Models\AdminNotice;
use App\Services\AuditWriter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
final class AdminNoticeController {
    public function __construct(private readonly AuditWriter $audit){}
    public function index(Request $request):JsonResponse {
        return response()->json(['ok'=>true,'data'=>AdminNotice::query()->latest('id')->paginate(25)]);
    }
    public function create(Request $request):JsonResponse {
        $d=$request->validate(['title'=>'required|string|min:3|max:160','body'=>'required|string|min:3|max:4000',
            'severity'=>'required|in:info,warning,critical']);
        $row=DB::transaction(function()use($request,$d){
            $row=AdminNotice::create($d+['active'=>true,'created_by'=>$request->user()->id]);
            $this->audit->record($request->user()->id,'admin.notice.created','admin_notice',(string)$row->id,[], $request->attributes->get('request_id'));
            return $row;
        },3);
        return response()->json(['ok'=>true,'data'=>$row],201);
    }
    public function update(Request $request,AdminNotice $notice):JsonResponse {
        $d=$request->validate(['active'=>'required|boolean']);
        $updated=DB::transaction(function()use($request,$notice,$d){
            $row=AdminNotice::whereKey($notice->id)->lockForUpdate()->firstOrFail();
            $row->update($d);
            $this->audit->record($request->user()->id,'admin.notice.status','admin_notice',(string)$row->id,
                ['active'=>$row->active],$request->attributes->get('request_id'));
            return $row;
        },3);
        return response()->json(['ok'=>true,'data'=>$updated]);
    }
}
