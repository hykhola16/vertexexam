<?php
namespace App\Http\Controllers\Api\V1\Admin;
use App\Services\AuditWriter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
final class PublicContactInboxController {
    public function __construct(private readonly AuditWriter $audit){}
    public function index(Request $request):JsonResponse {
        $page=DB::table('public_contact_inquiries')->select(['id','name','email','phone','category','message','status','created_at'])
            ->orderByDesc('id')->paginate(20);
        return response()->json(['ok'=>true,'data'=>$page]);
    }
    public function update(Request $request,int $inquiry):JsonResponse {
        $d=$request->validate(['status'=>'required|in:new,in_progress,resolved']);
        $row=DB::transaction(function()use($request,$inquiry,$d){
            $row=DB::table('public_contact_inquiries')->where('id',$inquiry)->lockForUpdate()->first();
            abort_unless($row,404);
            DB::table('public_contact_inquiries')->where('id',$inquiry)->update(['status'=>$d['status'],'updated_at'=>now()]);
            $this->audit->record($request->user()->id,'public_contact.status','public_contact_inquiry',(string)$inquiry,['status'=>$d['status']],$request->attributes->get('request_id'));
            return ['id'=>$inquiry,'status'=>$d['status']];
        },3);
        return response()->json(['ok'=>true,'data'=>$row]);
    }
}
