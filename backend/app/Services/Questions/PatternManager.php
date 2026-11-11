<?php
namespace App\Services\Questions;
use App\Domain\QuestionBank\ResponsePolicy;
use App\Models\Exam;
use App\Models\ExamQuestionPatternVersion;
use App\Services\AuditWriter;
use DomainException;
use Illuminate\Support\Facades\DB;
final class PatternManager {
    public function __construct(private readonly AuditWriter $audit){}
    public function current(Exam $exam):?ExamQuestionPatternVersion {
        return ExamQuestionPatternVersion::where('exam_id',$exam->id)->where('state','published')->orderByDesc('version')->first();
    }
    public function draft(Exam $exam,array $data,int $actor):ExamQuestionPatternVersion {
        return DB::transaction(function()use($exam,$data,$actor){
            $locked=Exam::whereKey($exam->id)->lockForUpdate()->firstOrFail();
            if($locked->status==='archived')throw new DomainException('EXAM_ARCHIVED');
            ResponsePolicy::validate($data['fifth_option_mode'],(int)$data['answer_choice_count']);
            foreach(['correct_marks','wrong_marks','explicit_skip_marks','blank_marks'] as $key){
                if(!isset($data[$key])||!is_numeric($data[$key])||abs((float)$data[$key])>10000
                    ||!preg_match('/^-?\d{1,5}(?:\.\d{1,3})?$/',(string)$data[$key]))
                    throw new DomainException('INVALID_MARKS_THREE_DECIMALS_MAX');
            }
            if((float)$data['correct_marks']<=0||(float)$data['wrong_marks']>0||(float)$data['blank_marks']>0||(float)$data['explicit_skip_marks']>0)throw new DomainException('INVALID_MARKING_SIGN');
            $last=ExamQuestionPatternVersion::where('exam_id',$exam->id)->orderByDesc('version')->first();
            if($last?->state==='draft')throw new DomainException('PUBLISH_OR_DISCARD_EXISTING_DRAFT');
            $pattern=ExamQuestionPatternVersion::create($data+['exam_id'=>$exam->id,'version'=>($last?->version??0)+1,'state'=>'draft']);
            $this->audit->record($actor,'question_pattern.draft','exam',(string)$exam->id,['version'=>$pattern->version]);
            return $pattern;
        },3);
    }
    public function discardDraft(Exam $exam,int $version,int $actor):void {
        DB::transaction(function()use($exam,$version,$actor){
            Exam::whereKey($exam->id)->lockForUpdate()->firstOrFail();
            $row=ExamQuestionPatternVersion::where('exam_id',$exam->id)->where('version',$version)->lockForUpdate()->firstOrFail();
            if($row->state!=='draft')throw new DomainException('PUBLISHED_POLICY_IMMUTABLE');
            $row->state='discarded';$row->save();
            $this->audit->record($actor,'question_pattern.discard','exam',(string)$exam->id,['version'=>$version]);
        },3);
    }
    public function publish(Exam $exam,int $version,int $actor):ExamQuestionPatternVersion {
        return DB::transaction(function()use($exam,$version,$actor){
            $locked=Exam::whereKey($exam->id)->lockForUpdate()->firstOrFail();
            if($locked->status==='archived')throw new DomainException('EXAM_ARCHIVED');
            $pattern=ExamQuestionPatternVersion::where('exam_id',$exam->id)->where('version',$version)->lockForUpdate()->firstOrFail();
            if($pattern->state!=='draft')throw new DomainException('ONLY_DRAFT_CAN_PUBLISH');
            ResponsePolicy::validate($pattern->fifth_option_mode,(int)$pattern->answer_choice_count);
            if(!is_string($pattern->source_reference) || trim($pattern->source_reference)==='')
                throw new DomainException('OFFICIAL_SOURCE_REFERENCE_REQUIRED');
            ExamQuestionPatternVersion::where('exam_id',$exam->id)->where('state','published')->update(['state'=>'superseded']);
            $pattern->state='published';$pattern->published_by=$actor;$pattern->published_at=now();$pattern->save();
            $this->audit->record($actor,'question_pattern.publish','exam',(string)$exam->id,['version'=>$version]);
            return $pattern;
        },3);
    }
}
