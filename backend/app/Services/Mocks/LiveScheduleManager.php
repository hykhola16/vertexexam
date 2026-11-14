<?php
namespace App\Services\Mocks;
use App\Domain\Mocks\LiveScheduleRules;
use App\Models\{Exam,MockTest,MockTestSchedule,MockTestVersion,TestResultLiveWindow};
use App\Services\AuditWriter;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Support\Facades\DB;
final class LiveScheduleManager {
    public function __construct(private readonly MockManager $manager,private readonly AuditWriter $audit){}
    private function parse(string $date):CarbonImmutable {
        // Dates from Admin must include explicit timezone offset (or Z); store UTC.
        if(!preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:Z|[+-]\d{2}:\d{2})$/',$date))
            throw new DomainException('LIVE_DATE_REQUIRES_TIMEZONE');
        $parsed=CarbonImmutable::parse($date);
        $reformatted=$parsed->format('Y-m-d\TH:i:sP');
        $normalised=str_ends_with($date,'Z')?substr($date,0,-1).'+00:00':$date;
        if($reformatted!==$normalised)throw new DomainException('INVALID_LIVE_CALENDAR_DATE');
        // Persist operational time as IST wall-clock data. DATETIME avoids both
        // server timezone conversion and MariaDB's implicit ON UPDATE behavior.
        return $parsed->setTimezone(config('app.timezone','Asia/Kolkata'));
    }
    public function schedule(Exam $exam,MockTest $mock,array $data,int $actor,bool $reschedule=false):MockTestSchedule {
        return DB::transaction(function()use($exam,$mock,$data,$actor,$reschedule){
            $locked=MockTest::whereKey($mock->id)->lockForUpdate()->firstOrFail();$this->manager->owns($locked,$exam);
            if($locked->test_type!=='live'||$locked->status!=='published'||!$locked->active_version_id)throw new DomainException('PUBLISHED_LIVE_PAPER_REQUIRED');
            if((int)$locked->revision!==(int)$data['expected_revision'])throw new DomainException('STALE_MOCK_REVISION');
            $version=MockTestVersion::where('mock_test_id',$locked->id)->whereKey($locked->active_version_id)->firstOrFail();
            $existing=MockTestSchedule::where('mock_test_id',$locked->id)->lockForUpdate()->first();
            if($reschedule && (!$existing||$existing->status!=='scheduled'))throw new DomainException('NO_ACTIVE_SCHEDULE_TO_RESCHEDULE');
            if(!$reschedule&&$existing&&$existing->status!=='cancelled')throw new DomainException('LIVE_SCHEDULE_EXISTS');
            if($reschedule&&$existing->starts_at->isPast())throw new DomainException('LIVE_TEST_ALREADY_STARTED');
            $start=$this->parse($data['starts_at']);$join=$this->parse($data['join_closes_at']);
            $end=$this->parse($data['ends_at']);$result=isset($data['result_releases_at'])?$this->parse($data['result_releases_at']):null;
            if($start->lte(now()->addSeconds(30)))throw new DomainException('LIVE_START_MUST_BE_FUTURE');
            LiveScheduleRules::validate($start,$join,$end,$result,(int)$version->duration_seconds);
            if(!($data['allow_late_join']??true) && !$join->equalTo($start))
                throw new DomainException('LATE_JOIN_DISABLED_WINDOW_TOO_LONG');
            $fields=['mock_test_id'=>$locked->id,'exam_id'=>$locked->exam_id,
                'mock_test_version_id'=>$version->id,'starts_at'=>$start,'join_closes_at'=>$join,
                'ends_at'=>$end,'result_releases_at'=>$result,'allow_late_join'=>$data['allow_late_join']??true,
                'status'=>'scheduled','revision'=>($existing?->revision??0)+1];
            $previous=$existing?->only(['starts_at','join_closes_at','ends_at','result_releases_at']);
            if($existing){$existing->fill($fields)->save();$schedule=$existing;}
            else $schedule=MockTestSchedule::create($fields);
            // Keep release evidence keyed by the immutable paper version. A later schedule
            // for a new version must never hide an old participant's finished result.
            TestResultLiveWindow::updateOrCreate(['mock_test_version_id'=>$version->id],[
                'starts_at'=>$start,'ends_at'=>$end,'result_releases_at'=>$result,
                'status'=>'scheduled','schedule_revision'=>(int)$fields['revision']]);
            $locked->revision++;$locked->save();
            $this->manager->event($locked,$actor,$reschedule?'rescheduled':'scheduled',[
                'previous'=>$previous,'current'=>['starts_at'=>$start->toIso8601String(),
                    'join_closes_at'=>$join->toIso8601String(),'ends_at'=>$end->toIso8601String()],
                'version'=>$version->version]);
            $this->audit->record($actor,$reschedule?'mock.reschedule':'mock.schedule','mock',(string)$locked->id);
            return $schedule;
        },3);
    }
    public function cancel(Exam $exam,MockTest $mock,int $expectedRevision,int $actor,string $reason):MockTestSchedule {
        return DB::transaction(function()use($exam,$mock,$expectedRevision,$actor,$reason){
            $locked=MockTest::whereKey($mock->id)->lockForUpdate()->firstOrFail();$this->manager->owns($locked,$exam);
            if((int)$locked->revision!==$expectedRevision)throw new DomainException('STALE_MOCK_REVISION');
            $schedule=MockTestSchedule::where('mock_test_id',$locked->id)->lockForUpdate()->first();
            if(!$schedule||$schedule->status!=='scheduled')throw new DomainException('NO_ACTIVE_LIVE_SCHEDULE');
            if($schedule->starts_at->isPast())throw new DomainException('ACTIVE_LIVE_CANCELLATION_REQUIRES_INCIDENT_WORKFLOW');
            $schedule->status='cancelled';$schedule->revision++;$schedule->save();
            TestResultLiveWindow::where('mock_test_version_id',$schedule->mock_test_version_id)
                ->update(['status'=>'cancelled','schedule_revision'=>$schedule->revision]);
            $locked->revision++;$locked->save();
            $this->manager->event($locked,$actor,'schedule_cancelled',['reason'=>$reason]);
            $this->audit->record($actor,'mock.schedule_cancel','mock',(string)$locked->id,['reason'=>$reason]);
            return $schedule;
        },3);
    }
}
