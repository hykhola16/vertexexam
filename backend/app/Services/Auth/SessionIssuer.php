<?php
namespace App\Services\Auth;
use App\Models\AuthDeviceSession;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
final class SessionIssuer {
    public function create(User $user,Request $request,string $deviceName): array {
        // Bound the number of reusable bearer tokens for a single account.
        // Tokens deleted here are immediately rejected by Sanctum.
        $limit=max(1,(int)config('auth_flows.max_active_sessions',10));
        $token=$user->createToken($deviceName,($user->roles()->exists()?['student','admin']:['student']),
            now()->addDays((int)config('auth_flows.token_expiry_days',30)));
        AuthDeviceSession::create([
            'user_id'=>$user->id,'personal_access_token_id'=>$token->accessToken->getKey(),
            'device_name'=>$deviceName,'ip_address'=>$request->ip(),
            'user_agent'=>substr((string)$request->userAgent(),0,255),'last_seen_at'=>now(),
        ]);
        $toRevoke=$user->tokens()->orderByDesc('id')->pluck('id')->skip($limit)->all();
        if($toRevoke){
            $user->tokens()->whereIn('id',$toRevoke)->delete();
            AuthDeviceSession::where('user_id',$user->id)->whereIn('personal_access_token_id',$toRevoke)->delete();
        }
        return ['access_token'=>$token->plainTextToken,'token_type'=>'Bearer',
            'expires_at'=>$token->accessToken->expires_at?->toIso8601String(),
            'user'=>['id'=>$user->id,'name'=>$user->name,'phone_e164'=>$user->phone_e164,
                'email'=>$user->email,'locale'=>$user->locale,'status'=>$user->status]];
    }
}
