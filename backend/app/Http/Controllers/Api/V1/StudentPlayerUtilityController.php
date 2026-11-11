<?php
namespace App\Http\Controllers\Api\V1;

use App\Models\{PracticeResponse,PracticeSession,PracticeSessionQuestion,QuestionExamAssignment,
    QuestionReport,QuestionRevision,RecoveryResponse,RecoverySession,RecoverySessionQuestion,
    TestAttempt,TestAttemptQuestion};
use App\Services\Billing\Entitlements;
use App\Services\Results\ResultEngine;
use Illuminate\Http\{Request,JsonResponse};
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use DomainException;

/** Player utilities never accept a raw assignment/question ID from the browser. The frozen,
 * student-owned session and position resolve the authoritative revision and assignment.
 */
final class StudentPlayerUtilityController extends Controller {
    private function source(Request $r,array $data,bool $report=false):array {
        $kind=(string)$data['source_kind'];$id=(int)$data['session_id'];$position=(int)$data['position'];
        $user=(int)$r->user()->id;
        if($kind==='mock'){
            $attempt=TestAttempt::whereKey($id)->where('user_id',$user)->firstOrFail();
            // Reports in Mock/Live are allowed ONLY when the review is released.
            if($report){
                $visible=app(TestResultController::class)->reviewQuestion($r,$id,$position);
                // Active/embargoed Mock or Free-hidden review positions cannot be reported.
                abort_unless($visible->getStatusCode()===200,403,'Review not released for this question');
            }
            $q=TestAttemptQuestion::where('attempt_id',$id)->where('position',$position)
                ->with('paperQuestion')->firstOrFail();
            $paper=$q->paperQuestion;
            if(!$paper)abort(404);
            return [(int)$paper->revision_id,(int)$paper->assignment_id];
        }
        if($kind==='practice'){
            PracticeSession::whereKey($id)->where('user_id',$user)->firstOrFail();
            $q=PracticeSessionQuestion::where('session_id',$id)->where('position',$position)->firstOrFail();
            // The student must have visited the question before bookmarking or reporting it.
            abort_unless(PracticeResponse::where('question_id',$q->id)->exists(),403);
            return [(int)$q->revision_id,(int)$q->assignment_id];
        }
        if($kind==='recovery'){
            RecoverySession::whereKey($id)->where('user_id',$user)->firstOrFail();
            $q=RecoverySessionQuestion::where('session_id',$id)->where('position',$position)->firstOrFail();
            if($report)abort(403,'Recovery question reports are not part of the approved player policy.');
            return [(int)$q->revision_id,0];
        }
        abort(422);
    }
    private function validated(Request $r):array {
        return $r->validate(['source_kind'=>'required|in:mock,practice,recovery',
            'session_id'=>'required|integer|min:1','position'=>'required|integer|min:1|max:1000']);
    }
    public function bookmarkStatus(Request $r):JsonResponse {
        $d=$this->validated($r);[$revision]=$this->source($r,$d);
        $yes=DB::table('student_question_bookmarks')->where('user_id',$r->user()->id)
            ->where('revision_id',$revision)->exists();
        return response()->json(['ok'=>true,'data'=>['bookmarked'=>$yes]]);
    }
    public function bookmarkToggle(Request $r):JsonResponse {
        $d=$this->validated($r);[$revision]=$this->source($r,$d);
        $record=QuestionRevision::whereKey($revision)->firstOrFail();
        $bookmarked=DB::transaction(function()use($r,$revision,$record,$d){
            // Lock the student's row to serialize simultaneous taps across app/web devices.
            DB::table('users')->where('id',$r->user()->id)->lockForUpdate()->first();
            $key=['user_id'=>$r->user()->id,'revision_id'=>$revision];
            if(DB::table('student_question_bookmarks')->where($key)->exists()){
                DB::table('student_question_bookmarks')->where($key)->delete();return false;
            }
            DB::table('student_question_bookmarks')->insert($key+[
                'question_id'=>$record->question_id,'source_kind'=>$d['source_kind'],
                'source_session_id'=>$d['session_id'],'source_position'=>$d['position'],
                'created_at'=>now('UTC'),'updated_at'=>now('UTC')]);
            return true;
        },3);
        return response()->json(['ok'=>true,'data'=>['bookmarked'=>$bookmarked]]);
    }
    public function bookmarks(Request $r,Entitlements $access):JsonResponse {
        if(!$access->active((int)$r->user()->id))
            return response()->json(['ok'=>false,'error'=>'PREMIUM_REQUIRED_FOR_BOOKMARK_LIBRARY'],403);
        $page=DB::table('student_question_bookmarks as b')
            ->join('question_revisions as q','q.id','=','b.revision_id')
            ->where('b.user_id',$r->user()->id)
            ->orderByDesc('b.created_at')
            ->select('b.id','b.question_id','b.revision_id','b.source_kind','b.source_session_id',
                'b.source_position','b.created_at','q.stem_en','q.stem_hi')->paginate(20);
        // No correct_label, explanation or answer-key is included. Source review remains release-gated.
        $page->getCollection()->transform(static fn($v)=>[
            'id'=>$v->id,'question_id'=>$v->question_id,'revision_id'=>$v->revision_id,
            'source_kind'=>$v->source_kind,'source_session_id'=>$v->source_session_id,
            'source_position'=>$v->source_position,'created_at'=>$v->created_at,
            'stem_en'=>$v->stem_en,'stem_hi'=>$v->stem_hi]);
        return response()->json(['ok'=>true,'data'=>$page]);
    }
    public function report(Request $r):JsonResponse {
        $d=$this->validated($r);
        $reason=$r->validate(['reason'=>'required|in:wrong_answer,translation,explanation,typo,image,other',
            'description'=>'nullable|string|max:2000']);
        if($d['source_kind']==='recovery')
            return response()->json(['ok'=>false,'error'=>'REPORT_UNAVAILABLE_FOR_RECOVERY'],403);
        [$revision,$assignment]=$this->source($r,$d,true);
        if(!$assignment)return response()->json(['ok'=>false,'error'=>'QUESTION_ASSIGNMENT_NOT_FOUND'],404);
        $a=QuestionExamAssignment::whereKey($assignment)->where('revision_id',$revision)->firstOrFail();
        $record=DB::transaction(function()use($r,$assignment,$reason){
            DB::table('users')->where('id',$r->user()->id)->lockForUpdate()->first();
            $found=QuestionReport::where('assignment_id',$assignment)->where('reported_by',$r->user()->id)
                ->whereIn('status',['open','in_review'])->first();
            return $found?:QuestionReport::create(['assignment_id'=>$assignment,
                'reported_by'=>$r->user()->id,'reason'=>$reason['reason'],
                'description'=>$reason['description']??null,'status'=>'open']);
        },3);
        return response()->json(['ok'=>true,'data'=>['id'=>$record->id,'status'=>$record->status]],$record->wasRecentlyCreated?201:200);
    }
}
