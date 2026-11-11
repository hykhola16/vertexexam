<?php
namespace App\Http\Controllers\Api\V1\Admin;

use App\Models\SupportTicket;
use App\Models\StudentNotification;
use App\Models\User;
use App\Services\AuditWriter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class AdminSupportController
{
    public function __construct(private readonly AuditWriter $audit){}
    public function index(Request $request):JsonResponse {
        $d=$request->validate(['status'=>'sometimes|in:open,in_progress,resolved,closed',
            'priority'=>'sometimes|in:low,normal,high','per_page'=>'sometimes|integer|min:1|max:100']);
        $q=SupportTicket::query()->select(['id','user_id','assigned_to','subject','status','priority','created_at','resolved_at']);
        if(isset($d['status']))$q->where('status',$d['status']);
        if(isset($d['priority']))$q->where('priority',$d['priority']);
        return response()->json(['ok'=>true,'data'=>$q->orderByDesc('id')->paginate($d['per_page']??25)]);
    }
    public function show(SupportTicket $ticket):JsonResponse {return response()->json(['ok'=>true,'data'=>$ticket]);}
    public function create(Request $request):JsonResponse {
        $d=$request->validate(['user_id'=>'nullable|integer|exists:users,id','subject'=>'required|string|min:4|max:200',
            'description'=>'required|string|min:10|max:10000','priority'=>'sometimes|in:low,normal,high']);
        $row=DB::transaction(function()use($request,$d){
            $row=SupportTicket::create($d+['status'=>'open']);
            $this->audit->record($request->user()->id,'support.ticket.created','support_ticket',(string)$row->id,[], $request->attributes->get('request_id'));
            return $row;
        },3);
        return response()->json(['ok'=>true,'data'=>$row],201);
    }
    public function update(Request $request,SupportTicket $ticket):JsonResponse {
        $d=$request->validate(['status'=>'required|in:open,in_progress,resolved,closed',
            'priority'=>'sometimes|in:low,normal,high','assigned_to'=>'nullable|integer|exists:users,id',
            'resolution_note'=>'nullable|string|max:4000']);
        $row=DB::transaction(function()use($request,$ticket,$d){
            $r=SupportTicket::whereKey($ticket->id)->lockForUpdate()->firstOrFail();
            $from=$r->status;
            $allowed=['open'=>['in_progress','resolved'], 'in_progress'=>['open','resolved'],
                'resolved'=>['closed','in_progress'], 'closed'=>['in_progress']];
            if($d['status']!==$from && !in_array($d['status'],$allowed[$from]??[],true))
                throw ValidationException::withMessages(['status'=>'Invalid support ticket transition.']);
            if($d['status']==='resolved' && empty($d['resolution_note']) && empty($r->resolution_note))
                throw ValidationException::withMessages(['resolution_note'=>'Resolution reason is required.']);
            if(isset($d['assigned_to'])){
                if(!User::whereKey($d['assigned_to'])->whereHas('roles')->where('status','active')->exists())
                    throw ValidationException::withMessages(['assigned_to'=>'Assignee must be active staff.']);
            }
            $r->fill($d);$r->resolved_at=$d['status']==='resolved'||$d['status']==='closed' ? ($r->resolved_at??now()) : null;
            $r->save();
            if($from!==$r->status && $r->user_id) StudentNotification::create([
                'user_id'=>$r->user_id,'event_key'=>'support.status',
                'title'=>'Support ticket #'.$r->id.' updated',
                'message'=>'Your support ticket is now '.$r->status.'. Open Support to view its current status.',
            ]);
            $this->audit->record($request->user()->id,'support.ticket.updated','support_ticket',(string)$r->id,
                ['from'=>$from,'to'=>$r->status,'priority'=>$r->priority],$request->attributes->get('request_id'));
            return $r;
        },3);
        return response()->json(['ok'=>true,'data'=>$row]);
    }
}
