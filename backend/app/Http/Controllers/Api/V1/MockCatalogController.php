<?php
namespace App\Http\Controllers\Api\V1;
use App\Models\{Exam,MockTest};
use Illuminate\Http\{Request,JsonResponse};
use Illuminate\Routing\Controller;
final class MockCatalogController extends Controller {
    public function index(Request $request,Exam $exam):JsonResponse {
        abort_unless($exam->status==='published',404);
        $data=$request->validate(['q'=>'sometimes|string|max:90','mode'=>'sometimes|in:mock,live','type'=>'sometimes|in:full,subject,topic,expert,pyq,live','per_page'=>'sometimes|integer|min:1|max:50']);
        $query=MockTest::where('exam_id',$exam->id)->where('status','published')->whereNotNull('active_version_id')->with(['schedule']);
        if(isset($data['type']))$query->where('test_type',$data['type']);
        if(isset($data['mode']))$query->where('test_type',$data['mode']==='live'?'=':'!=','live');
        if(isset($data['q'])){
            $term='%'.trim($data['q']).'%';
            $query->whereIn('active_version_id',\App\Models\MockTestVersion::query()
                ->select('id')->where(fn($names)=>$names->where('name_en','like',$term)->orWhere('name_hi','like',$term)));
        }
        // Unscheduled or cancelled live tests are not publicly discoverable.
        $query->where(function($q){$q->where('test_type','!=','live')
            ->orWhereHas('schedule',fn($s)=>$s->where('status','scheduled')
                ->whereColumn('mock_test_schedules.mock_test_version_id','mock_tests.active_version_id'));});
        $page=$query->orderBy('id')->paginate($data['per_page']??20);
        $versions=\App\Models\MockTestVersion::whereIn('id',collect($page->items())->pluck('active_version_id')->all())
            ->get(['id','question_count','duration_seconds','test_type','name_en','name_hi','blueprint_snapshot','published_at'])->keyBy('id');
        $page->getCollection()->transform(fn($m)=>$this->card($m,$versions[$m->active_version_id]??null));
        return response()->json(['ok'=>true,'data'=>$page]);
    }
    /** Student state is never included in the public catalog or shared caches. */
    public function student(Request $request, Exam $exam): JsonResponse
    {
        abort_unless($exam->status==='published' && $exam->published_syllabus_version_id,404);
        $filters=$request->validate([
            'mode'=>'sometimes|in:live,mock','type'=>'sometimes|in:full,subject,topic,expert,pyq,live',
            'subject_id'=>'sometimes|integer|min:1','topic_id'=>'sometimes|integer|min:1',
            'page'=>'sometimes|integer|min:1','per_page'=>'sometimes|integer|min:1|max:50',
            'q'=>'sometimes|string|max:90','access'=>'sometimes|in:all,free,premium',
            'sort'=>'sometimes|in:newest,oldest',
        ]);
        $type=$filters['type']??'';
        $subject=(int)($filters['subject_id']??0);
        $topic=(int)($filters['topic_id']??0);
        if(in_array($type,['subject','topic'],true)!==($subject>0) || ($type==='topic')!==($topic>0)){
            throw \Illuminate\Validation\ValidationException::withMessages(['type'=>'INVALID_MOCK_FILTERS']);
        }
        if($subject){
            $items=\App\Models\ExamSyllabusVersionItem::where('syllabus_version_id',$exam->published_syllabus_version_id);
            abort_unless((clone $items)->where('node_type','subject')->where('source_id',$subject)->exists(),422);
            if($topic){
                $masters=(clone $items)->where('node_type','master')->where('parent_source_id',$subject)->select('source_id');
                abort_unless((clone $items)->where('node_type','category')->where('source_id',$topic)
                    ->whereIn('parent_source_id',$masters)->exists(),422);
            }
        }
        $attempts=\App\Models\TestAttempt::where('user_id',$request->user()->id)->where('exam_id',$exam->id)
            ->select('mock_test_id')->groupBy('mock_test_id')
            ->selectRaw("COUNT(*) as used_count, MAX(CASE WHEN status IN ('active','paused') THEN id END) as pending_id,
                         MAX(CASE WHEN status IN ('submitted','auto_submitted') THEN id END) as finished_id");
        $query=MockTest::query()->select('mock_tests.*','attempts.used_count','attempts.pending_id','attempts.finished_id')
            ->join('mock_test_versions as v',function($join){
                $join->on('v.id','=','mock_tests.active_version_id')->on('v.mock_test_id','=','mock_tests.id')
                    ->on('v.exam_id','=','mock_tests.exam_id');
            })
            ->leftJoinSub($attempts,'attempts','attempts.mock_test_id','=','mock_tests.id')
            ->where('mock_tests.exam_id',$exam->id)->where('mock_tests.status','published')
            ->where('v.state','published')->with('schedule');
        if($type!=='')$query->where('v.test_type',$type);
        if(isset($filters['mode']))$query->where('v.test_type',$filters['mode']==='live'?'=':'!=','live');
        $query->where(function($q){
            $q->where('v.test_type','!=','live')->orWhereHas('schedule',fn($schedule)=>
                $schedule->where('status','scheduled')->whereColumn('mock_test_schedules.mock_test_version_id','v.id'));
        });
        if(isset($filters['q'])){
            $term='%'.trim($filters['q']).'%';
            $query->where(fn($q)=>$q->where('v.name_en','like',$term)->orWhere('v.name_hi','like',$term));
        }
        if(($filters['access']??'all')==='free')$query->where('v.test_type','!=','expert')
            ->whereRaw("JSON_EXTRACT(v.blueprint_snapshot, '$.is_free') = true");
        elseif(($filters['access']??'all')==='premium')$query->where(function($q){
            $q->where('v.test_type','expert')->orWhereRaw("COALESCE(JSON_EXTRACT(v.blueprint_snapshot, '$.is_free'), false) <> true");
        });
        if($subject){
            $query->whereExists(function($q)use($subject,$topic){
                $q->selectRaw('1')->from('mock_test_questions as mq')->whereColumn('mq.mock_test_version_id','v.id')
                    ->where('mq.exam_subject_id',$subject);
                if($topic)$q->join('exam_syllabus_version_items as node','node.source_id','=','mq.exam_micro_concept_id')
                    ->whereColumn('node.syllabus_version_id','v.syllabus_version_id')
                    ->where('node.node_type','concept')->where('node.parent_source_id',$topic);
            });
        }
        // Rank the complete result set before LIMIT. Republishing never changes mock_tests.id.
        $query->orderByRaw("CASE WHEN attempts.pending_id IS NOT NULL THEN 0
            WHEN attempts.finished_id IS NOT NULL THEN 3
            WHEN v.test_type <> 'expert' AND JSON_EXTRACT(v.blueprint_snapshot, '$.is_free') = true THEN 1
            ELSE 2 END");
        $query->orderBy('v.published_at',($filters['sort']??'newest')==='oldest'?'asc':'desc');
        $page=$query->orderBy('mock_tests.id')->paginate($filters['per_page']??12);
        $versions=\App\Models\MockTestVersion::whereIn('id',$page->getCollection()->pluck('active_version_id'))->get()->keyBy('id');
        $page->getCollection()->transform(function($row)use($versions){
            $version=$versions->get($row->active_version_id);
            abort_unless($version,409);
            return $this->card($row,$version)+[
                'can_retry'=>(int)$row->used_count < (int)($version->blueprint_snapshot['max_attempts']??1),
                'attempt_state'=>$row->pending_id?'resume':($row->finished_id?'completed':'new'),
                'attempt_id'=>$row->pending_id??$row->finished_id,
            ];
        });
        return response()->json(['ok'=>true,'data'=>$page])->header('Cache-Control','private, no-store');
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
            'total_marks'=>$bp['total_marks']??null,'published_at'=>$version->published_at?->toIso8601String(),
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
            'total_marks'=>$bp['total_marks']??null,'published_at'=>$version->published_at?->toIso8601String(),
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
