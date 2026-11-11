<?php
namespace App\Http\Middleware;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
final class RequireStudentAddress {
    public function handle(Request $request,Closure $next):mixed {
        if(!DB::table('gsm_student_addresses')->where('user_id',$request->user()->id)->exists())
            return response()->json(['ok'=>false,'error'=>'ADDRESS_REQUIRED','message'=>'Please complete your address before using Vertex Exam.'],428);
        return $next($request);
    }
}
