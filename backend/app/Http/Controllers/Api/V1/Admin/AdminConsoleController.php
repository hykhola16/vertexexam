<?php
namespace App\Http\Controllers\Api\V1\Admin;

use App\Models\AuditLog;
use App\Models\User;
use App\Services\Admin\AdminSections;
use App\Services\SystemReadiness;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class AdminConsoleController
{
    public function me(Request $request): JsonResponse
    {
        $user=$request->user();
        return response()->json(['ok'=>true,'data'=>[
            'id'=>$user->id,'name'=>$user->name,'email'=>$user->email,'status'=>$user->status,
            'roles'=>$user->roles()->pluck('slug')->all(),
            'permissions'=>$user->hasRole('super_admin') ? \App\Models\Permission::query()->pluck('slug')->all()
                : DB::table('role_user')->join('permission_role','role_user.role_id','=','permission_role.role_id')
                    ->join('permissions','permissions.id','=','permission_role.permission_id')
                    ->where('role_user.user_id',$user->id)->distinct()->pluck('permissions.slug')->all(),
        ]]);
    }
    public function navigation(Request $request): JsonResponse
    {
        return response()->json(['ok'=>true,'data'=>AdminSections::visible($request->user())]);
    }
    public function dashboard(Request $request): JsonResponse
    {
        $u=$request->user();
        $cards=[];
        $specs=[
            ['key'=>'accounts','label'=>'Registered Accounts','table'=>'users','permission'=>'users.read'],
            ['key'=>'exams','label'=>'Exams','table'=>'exams','permission'=>'exams.read'],
            ['key'=>'questions','label'=>'Questions','table'=>'questions','permission'=>'questions.read'],
            ['key'=>'mocks','label'=>'Mock Tests','table'=>'mock_tests','permission'=>'tests.read'],
            ['key'=>'attempts','label'=>'Test Attempts','table'=>'test_attempts','permission'=>'tests.read'],
            ['key'=>'results','label'=>'Results','table'=>'test_results','permission'=>'results.read'],
            ['key'=>'practice','label'=>'Practice Sessions','table'=>'practice_sessions','permission'=>'learning.read'],
            ['key'=>'recovery','label'=>'Recovery Sessions','table'=>'recovery_sessions','permission'=>'learning.read'],
            ['key'=>'tickets','label'=>'Open Support Tickets','table'=>'support_tickets','permission'=>'support.read'],
        ];
        foreach($specs as $item){
            if(!$u->hasPermission($item['permission'])) continue;
            $q=DB::table($item['table']);
            if($item['key']==='tickets')$q->whereNotIn('status',['resolved','closed']);
            $cards[]=['key'=>$item['key'],'label'=>$item['label'],'count'=>$q->count()];
        }
        // Do not leak audit metadata to dashboard users lacking audit.read.
        $activity=$u->hasPermission('audit.read') ? AuditLog::query()->orderByDesc('id')->limit(8)
            ->get(['id','action','entity_type','entity_id','created_at']) : [];
        return response()->json(['ok'=>true,'data'=>['cards'=>$cards,'activity'=>$activity,
            'generated_at'=>now()->toIso8601String(),'financial_data'=>'not_implemented_in_part12']]);
    }
    public function operations(SystemReadiness $readiness,Request $request): JsonResponse
    {
        $state=$readiness->inspect();
        return response()->json(['ok'=>true,'data'=>[
            'readiness'=>$state,
            'pending_jobs'=>DB::table('jobs')->count(),
            'failed_jobs'=>DB::table('failed_jobs')->count(),
            'recent_failed_jobs'=>DB::table('failed_jobs')->orderByDesc('id')->limit(10)
                ->get(['id','uuid','queue','failed_at']),
            'backup_status'=>'not_verified',
            'backup_note'=>'No backup success is asserted without external restore verification.',
        ]]);
    }
}
