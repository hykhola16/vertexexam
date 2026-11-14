<?php
namespace App\Http\Controllers\Api\V1\Admin;
use App\Models\AuthDeviceSession;
use App\Models\User;
use App\Services\AuditWriter;
use App\Services\Billing\AdminPremiumGrantManager;
use App\Services\Billing\Entitlements;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
final class StudentAccountController extends Controller {
    public function __construct(private readonly AuditWriter $audit,
        private readonly AdminPremiumGrantManager $premiumGrants,
        private readonly Entitlements $entitlements) {}
    public function index(Request $request): JsonResponse {
        $d=$request->validate(['status'=>'sometimes|in:active,suspended,deletion_requested','search'=>'sometimes|string|min:2|max:160']);
        $query=User::query()->whereDoesntHave('roles')->select(['id','name','phone_e164','email','status','locale','phone_verified_at','created_at']);
        if(isset($d['status'])) $query->where('status',$d['status']);
        if(!empty($d['search'])) {$search=addcslashes($d['search'],'%_\\');$query->where(function($q)use($search){$q->where('name','like','%'.$search.'%')->orWhere('phone_e164','like','%'.$search.'%');});}
        $rows=$query->latest('id')->paginate(30);
        $canViewContact=$request->user()->hasPermission('users.contact.read');
        $rows->getCollection()->transform(static function(User $u)use($canViewContact):array {
            return ['id'=>$u->id,'name'=>$u->name,
                'phone_e164'=>$canViewContact ? $u->phone_e164 : StudentDirectoryController::maskPhone($u->phone_e164),
                'email'=>$canViewContact ? $u->email : StudentDirectoryController::maskEmail($u->email),
                'contact_visibility'=>$canViewContact ? 'full' : 'masked','status'=>$u->status,
                'locale'=>$u->locale,'phone_verified'=>(bool)$u->phone_verified_at,
                'created_at'=>$u->created_at];
        });
        if($canViewContact)$this->audit->record((int)$request->user()->id,
            'student.contacts_directory_viewed','student_directory','legacy_page',
            ['count'=>$rows->count(),'page'=>$rows->currentPage()],
            $request->attributes->get('request_id'));
        return response()->json($rows)->header('Cache-Control','private, no-store');
    }
    public function show(Request $request,User $user): JsonResponse {
        abort_if($user->roles()->exists(),403,'Staff accounts are managed only through staff administration.');
        $canViewContact=$request->user()->hasPermission('users.contact.read');
        if($canViewContact)$this->audit->record((int)$request->user()->id,
            'student.contact_profile_viewed','user',(string)$user->id,
            ['contact_visibility'=>'full','source'=>'legacy'], $request->attributes->get('request_id'));
        return response()->json(['data'=>[
            'id'=>$user->id,'name'=>$user->name,
            'phone_e164'=>$canViewContact ? $user->phone_e164 : StudentDirectoryController::maskPhone($user->phone_e164),
            'email'=>$canViewContact ? $user->email : StudentDirectoryController::maskEmail($user->email),
            'contact_visibility'=>$canViewContact ? 'full' : 'masked',
            'locale'=>$user->locale,'status'=>$user->status,'phone_verified_at'=>$user->phone_verified_at,
            'created_at'=>$user->created_at,'active_session_count'=>AuthDeviceSession::where('user_id',$user->id)->count(),
        ]]);
    }
    public function updateStatus(Request $request,User $user): JsonResponse {
        $d=$request->validate(['status'=>'required|in:active,suspended','reason'=>'required|string|min:8|max:250']);
        DB::transaction(function()use($request,$user,$d){
            $locked=User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            if($locked->roles()->exists() || $locked->id === $request->user()->id) throw ValidationException::withMessages(['status'=>'Staff accounts cannot be changed through student administration.']);
            if(!in_array($locked->status,['active','suspended'],true)) throw ValidationException::withMessages(['status'=>'Deletion-requested and other restricted accounts cannot be reactivated here.']);
            $previous=$locked->status;
            $locked->status=$d['status'];$locked->save();
            if($d['status']==='suspended'){$locked->tokens()->delete();AuthDeviceSession::where('user_id',$locked->id)->delete();}
            $this->audit->record($request->user()->id,'student.status_changed','user',(string)$locked->id,
                ['previous_status'=>$previous,'new_status'=>$locked->status,'reason'=>$d['reason']],$request->attributes->get('request_id'));
        });
        return response()->json(['ok'=>true,'data'=>['id'=>$user->id,'status'=>$user->fresh()->status]]);
    }
    public function revokeSessions(Request $request,User $user): JsonResponse {
        $data=$request->validate(['reason'=>'required|string|min:8|max:250']);
        DB::transaction(function()use($request,$user,$data){
            $locked=User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            if($locked->roles()->exists() || $locked->id === $request->user()->id)
                throw ValidationException::withMessages(['user'=>'Staff sessions are managed only through staff administration.']);
            $locked->tokens()->delete();AuthDeviceSession::where('user_id',$locked->id)->delete();
            $this->audit->record($request->user()->id,'student.sessions_revoked','user',(string)$user->id,['reason'=>$data['reason']],$request->attributes->get('request_id'));
        });
        return response()->json(['ok'=>true]);
    }
    public function grantPremium(Request $request,User $user): JsonResponse {
        $data=$request->validate([
            'duration_days'=>'required|integer|min:1|max:3650',
            'reason'=>'required|string|min:8|max:500',
        ]);
        $grant=$this->premiumGrants->grant($user,(int)$data['duration_days'],trim($data['reason']),
            (int)$request->user()->id,$request->attributes->get('request_id'));
        return response()->json(['ok'=>true,'data'=>[
            'grant'=>$grant,'entitlement'=>$this->entitlements->forUser((int)$user->id),
        ]],201)->header('Cache-Control','no-store');
    }
    public function revokePremium(Request $request,User $user): JsonResponse {
        $data=$request->validate(['reason'=>'required|string|min:8|max:500']);
        $grant=$this->premiumGrants->revoke($user,trim($data['reason']),
            (int)$request->user()->id,$request->attributes->get('request_id'));
        return response()->json(['ok'=>true,'data'=>[
            'grant'=>$grant,'entitlement'=>$this->entitlements->forUser((int)$user->id),
        ]])->header('Cache-Control','no-store');
    }
}
