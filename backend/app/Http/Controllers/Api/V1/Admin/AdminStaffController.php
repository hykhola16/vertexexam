<?php
namespace App\Http\Controllers\Api\V1\Admin;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\AuditWriter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** High-privilege operations: staff.manage is intentionally NOT granted to ordinary roles. */
final class AdminStaffController
{
    public function __construct(private readonly AuditWriter $audit){}
    public function roles(): JsonResponse
    {
        return response()->json(['ok'=>true,'data'=>[
            'roles'=>Role::with('permissions:id,slug')->orderBy('slug')->get(['id','slug','name']),
            'permissions'=>Permission::orderBy('slug')->get(['id','slug','description']),
        ]]);
    }
    public function staff(Request $request): JsonResponse
    {
        $d=$request->validate(['q'=>'sometimes|string|max:100','per_page'=>'sometimes|integer|min:1|max:50']);
        $q=User::query()->whereHas('roles')->with('roles:id,slug,name')
            ->select(['id','name','email','phone_e164','status','created_at']);
        if(!empty($d['q'])){$term=addcslashes($d['q'],'%_\\');
            $q->where(fn($x)=>$x->where('name','like','%'.$term.'%')->orWhere('phone_e164','like','%'.$term.'%'));}
        return response()->json(['ok'=>true,'data'=>$q->latest('id')->paginate($d['per_page']??20)]);
    }
    public function createRole(Request $request): JsonResponse
    {
        $d=$request->validate(['slug'=>['required','string','regex:/^[a-z][a-z0-9_]{2,79}$/',Rule::unique('roles','slug')],
            'name'=>'required|string|max:120','permission_ids'=>'required|array|max:50','permission_ids.*'=>'integer|distinct|exists:permissions,id']);
        $role=DB::transaction(function()use($d,$request){
            $row=Role::create(['slug'=>$d['slug'],'name'=>$d['name']]);
            $row->permissions()->sync($d['permission_ids']);
            $this->audit->record($request->user()->id,'admin.role.created','role',(string)$row->id,['slug'=>$row->slug,'permission_ids'=>$d['permission_ids']],$request->attributes->get('request_id'));
            return $row;
        },3);
        return response()->json(['ok'=>true,'data'=>$role->load('permissions:id,slug')],201);
    }
    public function updateRole(Request $request,Role $role): JsonResponse
    {
        // Built-in roles are configuration-managed; do not overwrite them through UI.
        abort_if(in_array($role->slug,['super_admin','content_manager','test_manager','question_reviewer','support','finance','gsm_manager','system_operator'],true),403,'Built-in roles cannot be edited here.');
        $d=$request->validate(['name'=>'sometimes|required|string|max:120',
            'permission_ids'=>'required|array|max:50','permission_ids.*'=>'integer|distinct|exists:permissions,id']);
        $r=DB::transaction(function()use($role,$d,$request){
            $locked=Role::whereKey($role->id)->lockForUpdate()->firstOrFail();
            if(isset($d['name']))$locked->update(['name'=>$d['name']]);
            $locked->permissions()->sync($d['permission_ids']);
            // Role grants are live DB permissions, but revoke existing sessions to also
            // refresh the immutable Sanctum token abilities for every affected staffer.
            $userIds=DB::table('role_user')->where('role_id',$locked->id)->pluck('user_id')->all();
            if($userIds){
                DB::table('personal_access_tokens')->where('tokenable_type',User::class)->whereIn('tokenable_id',$userIds)->delete();
                DB::table('auth_device_sessions')->whereIn('user_id',$userIds)->delete();
            }
            $this->audit->record($request->user()->id,'admin.role.updated','role',(string)$locked->id,['permission_ids'=>$d['permission_ids']],$request->attributes->get('request_id'));
            return $locked;
        },3);
        return response()->json(['ok'=>true,'data'=>$r->load('permissions:id,slug')]);
    }
    public function assign(Request $request,User $user): JsonResponse
    {
        $d=$request->validate(['role_ids'=>'required|array|max:10','role_ids.*'=>'integer|distinct|exists:roles,id','reason'=>'required|string|min:8|max:250']);
        if($user->id===$request->user()->id || $user->hasRole('super_admin'))
            throw ValidationException::withMessages(['user'=>'Cannot modify own or super-admin role assignments.']);
        $ids=$d['role_ids'];
        // Super Admin can be provisioned only out of band with documented operator approval.
        if(Role::whereIn('id',$ids)->where('slug','super_admin')->exists())
            throw ValidationException::withMessages(['role_ids'=>'Super-admin role cannot be assigned through this API.']);
        $row=DB::transaction(function()use($user,$d,$ids,$request){
            $locked=User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            if($locked->status!=='active')throw ValidationException::withMessages(['user'=>'Staff account must be active.']);
            if($locked->roles()->where('slug','super_admin')->exists())
                throw ValidationException::withMessages(['user'=>'Cannot change a super-admin account.']);
            $old=$locked->roles()->pluck('roles.id')->all();
            $locked->roles()->sync($ids);
            // Existing tokens have immutable abilities: revoke them to force new permission-scoped login.
            $locked->tokens()->delete();
            DB::table('auth_device_sessions')->where('user_id',$locked->id)->delete();
            $this->audit->record($request->user()->id,'admin.staff.roles_assigned','user',(string)$locked->id,
                ['previous_role_ids'=>$old,'new_role_ids'=>$ids,'reason'=>$d['reason']],$request->attributes->get('request_id'));
            return $locked;
        },3);
        return response()->json(['ok'=>true,'data'=>['user_id'=>$row->id,'role_ids'=>$ids,'sessions_revoked'=>true]]);
    }
}
