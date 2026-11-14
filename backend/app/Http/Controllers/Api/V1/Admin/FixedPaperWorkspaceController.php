<?php
namespace App\Http\Controllers\Api\V1\Admin;

use App\Models\{Exam,MockTest,MockFixedPaperSession,MockFixedPaperItem,QuestionExamAssignment};
use App\Services\Mocks\FixedPaperWorkspace;
use DomainException;
use Illuminate\Http\{Request,JsonResponse};
use Illuminate\Routing\Controller;

final class FixedPaperWorkspaceController extends Controller {
    public function __construct(private readonly FixedPaperWorkspace $workspace){}
    private function reject(DomainException $e):JsonResponse {
        return response()->json(['ok'=>false,'error'=>$e->getMessage()],422);
    }
    private function current(Exam $exam,MockTest $mock):void {
        abort_unless((int)$mock->exam_id===(int)$exam->id,404);
        abort_unless(in_array($mock->test_type,['pyq','expert'],true),404);
    }
    private function scoped(Exam $exam,MockTest $mock,MockFixedPaperSession $session):void {
        $this->current($exam,$mock);
        abort_unless((int)$session->mock_test_id===(int)$mock->id,404);
    }
    public function history(Exam $exam,MockTest $mock):JsonResponse {
        $this->current($exam,$mock);
        return response()->json(['ok'=>true,'data'=>MockFixedPaperSession::where('mock_test_id',$mock->id)
            ->orderByDesc('id')->limit(15)->get(['id','status','created_by','reviewed_by','created_at'])]);
    }
    public function stage(Request $request,Exam $exam,MockTest $mock):JsonResponse {
        $this->current($exam,$mock);
        $d=$request->validate(['file'=>'required|file|max:10240|mimes:csv,txt,json,xlsx']);
        try{$session=$this->workspace->start($exam,$mock,$d['file'],(int)$request->user()->id);
            return response()->json(['ok'=>true,'data'=>$session],201);
        }catch(DomainException|\JsonException $e){return $this->reject(new DomainException($e->getMessage()));}
    }
    public function show(Exam $exam,MockTest $mock,MockFixedPaperSession $session):JsonResponse {
        $this->scoped($exam,$mock,$session);
        try{return response()->json(['ok'=>true,'data'=>$this->workspace->detail($exam,$mock,$session)])
            ->header('Cache-Control','private, no-store');}
        catch(DomainException $e){return $this->reject($e);}
    }
    public function edit(Request $request,Exam $exam,MockTest $mock,MockFixedPaperSession $session,MockFixedPaperItem $item):JsonResponse {
        $this->scoped($exam,$mock,$session);
        $d=$request->validate(['source'=>'required|array']);
        try{return response()->json(['ok'=>true,'data'=>$this->workspace->editUpload($exam,$mock,$session,$item,
            $d['source'],(int)$request->user()->id)]);}catch(DomainException $e){return $this->reject($e);}
    }
    public function add(Request $request,Exam $exam,MockTest $mock,MockFixedPaperSession $session):JsonResponse {
        $this->scoped($exam,$mock,$session);
        $d=$request->validate(['source'=>'required|array']);
        try{return response()->json(['ok'=>true,'data'=>$this->workspace->addUpload($exam,$mock,$session,
            $d['source'],(int)$request->user()->id)],201);}catch(DomainException $e){return $this->reject($e);}
    }
    public function picker(Request $request,Exam $exam,MockTest $mock,MockFixedPaperSession $session):JsonResponse {
        $this->scoped($exam,$mock,$session);
        $d=$request->validate(['search'=>'sometimes|string|max:100','subject_id'=>'sometimes|integer|min:1',
            'difficulty'=>'sometimes|in:easy,medium,hard','page'=>'sometimes|integer|min:1']);
        $q=QuestionExamAssignment::where('exam_id',$exam->id)->where('status','approved')
            ->where('approved_syllabus_version_id',$exam->published_syllabus_version_id)
            ->with(['revision.options']);
        if(isset($d['subject_id']))$q->where('exam_subject_id',$d['subject_id']);
        if(isset($d['difficulty']))$q->where('effective_difficulty',$d['difficulty']);
        if(!empty($d['search'])){
            $term=addcslashes(trim($d['search']),"%_\\");
            $q->whereHas('revision',fn($r)=>$r->where('stem_hi','like','%'.$term.'%')
                ->orWhere('stem_en','like','%'.$term.'%'));
        }
        return response()->json(['ok'=>true,'data'=>$q->orderBy('id')->paginate(25)])
            ->header('Cache-Control','private, no-store');
    }
    public function link(Request $request,Exam $exam,MockTest $mock,MockFixedPaperSession $session):JsonResponse {
        $this->scoped($exam,$mock,$session);
        $d=$request->validate(['assignment_id'=>'required|integer|min:1']);
        try{return response()->json(['ok'=>true,'data'=>$this->workspace->addApproved($exam,$mock,$session,
            $d['assignment_id'],(int)$request->user()->id)],201);}catch(DomainException $e){return $this->reject($e);}
    }
    public function remove(Request $request,Exam $exam,MockTest $mock,MockFixedPaperSession $session,MockFixedPaperItem $item):JsonResponse {
        $this->scoped($exam,$mock,$session);
        try{$this->workspace->remove($exam,$mock,$session,$item,(int)$request->user()->id);
            return response()->json(['ok'=>true]);}catch(DomainException $e){return $this->reject($e);}
    }
    public function reorder(Request $request,Exam $exam,MockTest $mock,MockFixedPaperSession $session):JsonResponse {
        $this->scoped($exam,$mock,$session);
        $d=$request->validate(['item_ids'=>'required|array|max:100','item_ids.*'=>'required|integer|min:1|distinct']);
        try{$this->workspace->reorder($exam,$mock,$session,$d['item_ids'],(int)$request->user()->id);
            return response()->json(['ok'=>true]);}catch(DomainException $e){return $this->reject($e);}
    }
    public function import(Request $request,Exam $exam,MockTest $mock,MockFixedPaperSession $session):JsonResponse {
        $this->scoped($exam,$mock,$session);
        try{return response()->json(['ok'=>true,'data'=>$this->workspace->import($exam,$mock,$session,(int)$request->user()->id)]);
        }catch(DomainException $e){return $this->reject($e);}
    }
    public function verify(Request $request,Exam $exam,MockTest $mock,MockFixedPaperSession $session):JsonResponse {
        $this->scoped($exam,$mock,$session);
        $d=$request->validate(['source_reference'=>'required|string|min:8|max:255',
            'verification_notes'=>'required|string|min:25|max:4000']);
        try{return response()->json(['ok'=>true,'data'=>$this->workspace->verify($exam,$mock,$session,
            (int)$request->user()->id,$d['source_reference'],$d['verification_notes'])]);
        }catch(DomainException $e){return $this->reject($e);}
    }
    public function apply(Request $request,Exam $exam,MockTest $mock,MockFixedPaperSession $session):JsonResponse {
        $this->scoped($exam,$mock,$session);
        $d=$request->validate(['expected_revision'=>'required|integer|min:1',
            'duration_seconds'=>'required|integer|min:60|max:86400',
            'question_order_mode'=>'required|in:fixed,shuffle',
            'option_shuffle'=>'sometimes|boolean']);
        try{return response()->json(['ok'=>true,'data'=>$this->workspace->apply($exam,$mock,$session,
            (int)$request->user()->id,$d['expected_revision'],$d['duration_seconds'],
            $d['question_order_mode'],(bool)($d['option_shuffle']??false))]);
        }catch(DomainException $e){return $this->reject($e);}
    }
}
