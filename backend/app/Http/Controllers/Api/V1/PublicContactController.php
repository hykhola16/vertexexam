<?php
namespace App\Http\Controllers\Api\V1;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
final class PublicContactController {
    public function create(Request $request): JsonResponse {
        $d=$request->validate(['name'=>'required|string|min:2|max:160',
            'email'=>'nullable|email:rfc|max:191','phone'=>'nullable|string|max:25',
            'message'=>'required|string|min:10|max:3000','website'=>'nullable|string|max:200',
            'category'=>'sometimes|in:general,billing,privacy,gsm,content,grievance',
            'privacy_notice_acknowledged'=>'required|accepted']);
        if(!empty($d['website'])) return response()->json(['ok'=>true,'message'=>'Request recorded'],202);
        if(empty($d['email']) && empty($d['phone'])) return response()->json(['ok'=>false,'errors'=>['email'=>['Provide email or phone.']]],422);
        $id=DB::table('public_contact_inquiries')->insertGetId([
            'name'=>trim($d['name']),'email'=>$d['email']??null,'phone'=>$d['phone']??null,
            'message'=>trim($d['message']),'category'=>$d['category']??'general',
            'privacy_notice_version'=>config('legal.policy_version'),
            'privacy_notice_acknowledged_at'=>now(),
            'status'=>'new','created_at'=>now(),'updated_at'=>now(),
        ]);
        // A receipt is not an approval or a promise of response within any fixed period.
        return response()->json(['ok'=>true,'data'=>[
            'receipt_id'=>$id,'status'=>'received',
            'complaint_copy'=>[
                'reference'=>$id,'name'=>trim($d['name']),
                'category'=>$d['category']??'general',
                'message'=>trim($d['message']),
                'received_at'=>now()->toIso8601String(),
            ],
        ]],201);
    }
}
