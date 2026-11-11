<?php
namespace App\Http\Controllers\Api\V1;
use App\Models\{Exam,MockTest};
use Illuminate\Http\{Request,JsonResponse};
use Illuminate\Routing\Controller;
final class MockCatalogController extends Controller {
    public function index(Request $request,Exam $exam):JsonResponse {
        abort_unless($exam->status==='published',404);
        $data=$request->validate(['type'=>'sometimes|in:full,subject,topic,expert,pyq,live','per_page'=>'sometimes|integer|min:1|max:50']);
        $query=MockTest::where('exam_id',$exam->id)->where('status','published')->whereNotNull('active_version_id')->with(['schedule']);
        if(isset($data['type']))$query->where('test_type',$data['type']);
        // Unscheduled or cancelled live tests are not publicly discoverable.
        $query->where(function($q){$q->where('test_type','!=','live')
            ->orWhereHas('schedule',fn($s)=>$s->where('status','scheduled')
                ->whereColumn('mock_test_schedules.mock_test_version_id','mock_tests.active_version_id'));});
        $page=$query->orderByDesc('id')->paginate($data['per_page']??20);
        $versions=\App\Models\MockTestVersion::whereIn('id',collect($page->items())->pluck('active_version_id')->all())
            ->get(['id','question_count','duration_seconds','test_type','name_en','name_hi','blueprint_snapshot','published_at'])->keyBy('id');
        $page->getCollection()->transform(fn($m)=>$this->card($m,$versions[$m->active_version_id]??null));
        return response()->json(['ok'=>true,'data'=>$page]);
    }
    public function show(Exam $exam,MockTest $mock):JsonResponse {
        abort_unless($exam->status==='published'&&(int)$mock->exam_id===(int)$exam->id &&
            $mock->status==='published' && $mock->active_version_id &&
            ($mock->test_type!=='live'||($mock->schedule?->status==='scheduled' &&
                (int)$mock->schedule->mock_test_version_id===(int)$mock->active_version_id)),404);
        $version=\App\Models\MockTestVersion::whereKey($mock->active_version_id)->where('mock_test_id',$mock->id)->firstOrFail();
        return response()->json(['ok'=>true,'data'=>$this->card($mock->load('schedule'),$version)]);
    }
    public function instructions(Exam $exam,MockTest $mock):JsonResponse {
        abort_unless($exam->status==='published'&&(int)$mock->exam_id===(int)$exam->id&&$mock->status==='published' &&
            ($mock->test_type!=='live'||($mock->schedule?->status==='scheduled' &&
                (int)$mock->schedule->mock_test_version_id===(int)$mock->active_version_id)),404);
        $version=\App\Models\MockTestVersion::whereKey($mock->active_version_id)->where('mock_test_id',$mock->id)->firstOrFail();
        $bp=$version->blueprint_snapshot;
        return response()->json(['ok'=>true,'data'=>['test_id'=>$mock->id,'version_id'=>$version->id,
            'instructions_en'=>$bp['instructions_en']??null,'instructions_hi'=>$bp['instructions_hi']??null,
            'question_count'=>$version->question_count,'duration_seconds'=>$version->duration_seconds,
            'fifth_option_mode'=>$version->pattern_snapshot['fifth_option_mode']??'none',
            'marks'=>array_intersect_key($version->pattern_snapshot,array_flip(['correct_marks','wrong_marks','explicit_skip_marks','blank_marks'])),
            'schedule'=>$this->scheduleMeta($mock->schedule)]]);
    }
    private function card(MockTest $mock,$version):array {
        if(!$version)return [];
        $bp=$version->blueprint_snapshot;
        return ['id'=>$mock->id,'exam_id'=>$mock->exam_id,'type'=>$version->test_type,
            'name_en'=>$version->name_en,'name_hi'=>$version->name_hi,'version_id'=>$version->id,
            'question_count'=>$version->question_count,'duration_seconds'=>$version->duration_seconds,
            'is_free'=>$version->test_type==='expert'?false:($bp['is_free']??false),
            'premium_only'=>$version->test_type==='expert'||!($bp['is_free']??false),
            'max_attempts'=>$bp['max_attempts']??1,
            'scheduled'=>$this->scheduleMeta($mock->schedule)];
    }
    private function scheduleMeta($schedule):?array {
        if(!$schedule)return null;
        return ['status'=>$schedule->status,'starts_at'=>$schedule->starts_at?->toIso8601String(),
            'join_closes_at'=>$schedule->join_closes_at?->toIso8601String(),
            'ends_at'=>$schedule->ends_at?->toIso8601String(),
            'result_releases_at'=>$schedule->result_releases_at?->toIso8601String(),
            'admission_state'=>$schedule->status==='cancelled'?'cancelled':
                ($schedule->starts_at->isFuture()?'upcoming':($schedule->join_closes_at->isPast()?'closed':'open'))];
    }
}
