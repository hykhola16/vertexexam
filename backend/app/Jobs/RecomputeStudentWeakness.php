<?php
namespace App\Jobs;
use App\Models\Exam;
use App\Services\Weakness\WeaknessAnalysisService;
use DomainException;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

final class RecomputeStudentWeakness implements ShouldQueue,ShouldBeUnique {
    use Dispatchable,InteractsWithQueue,Queueable,SerializesModels;
    public int $tries=20;
    public int $uniqueFor=180;
    public function __construct(public int $studentId,public int $examId){}
    public function uniqueId():string{return 'weakness:v2:'.$this->studentId.':'.$this->examId;}
    public function backoff():array{return [60,120,300];}
    public function retryUntil():\DateTime{return now('UTC')->addDay()->toDateTime();}
    public function handle(WeaknessAnalysisService $engine):void {
        $exam=Exam::find($this->examId);
        if(!$exam||!$exam->published_syllabus_version_id)return;
        try{$engine->recompute($this->studentId,$exam);}
        catch(DomainException $e){
            if(in_array($e->getMessage(),['WEAKNESS_CORRECTION_IN_PROGRESS',
                'WEAKNESS_CORRECTION_NOT_RECONCILED','WEAKNESS_SOURCE_CHANGED_DURING_COMPUTE'],true)){
                $this->release(120);return;
            }
            throw $e;
        }
    }
}
