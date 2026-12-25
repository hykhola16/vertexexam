<?php
namespace App\Domain\Recovery;
use DateTimeImmutable;
use DateTimeInterface;

/** The UI and start API share one ordered four-stage revision gate. No skipping days. */
final class RecoveryRevisionPlan {
    public static function nextScheduled(array $stages,string $state,bool $stale,DateTimeInterface $now):?array {
        if($state!=='provisional'||$stale)return null;
        $byDay=[];
        foreach($stages as $item){
            $stage=is_array($item)?$item:(array)$item;
            $day=(int)($stage['day_offset']??0);
            if(!in_array($day,[1,3,7,15],true)||isset($byDay[$day]))return null;
            $byDay[$day]=$stage;
        }
        foreach([1,3,7,15] as $day){
            if(!isset($byDay[$day]))return null; // incomplete/corrupted schedule
            $s=$byDay[$day];
            if(($s['status']??'')==='completed')continue;
            if(($s['status']??'')!=='pending')return null;
            try{
                if(!is_string($s['due_at']??null)||trim($s['due_at'])==='')return null;
                $due=new DateTimeImmutable($s['due_at'],new \DateTimeZone('UTC'));
            }
            catch(\Throwable){return null;}
            return ['day_offset'=>$day,'mode'=>$day===15?'recovery':'revision',
                'due_at'=>$s['due_at'],'schedule_id'=>(int)($s['id']??0),
                'due_now'=>$due<=$now,'status'=>'pending'];
        }
        return null;
    }
    public static function nextDue(array $stages,string $state,bool $stale,DateTimeInterface $now):?array {
        $next=self::nextScheduled($stages,$state,$stale,$now);
        return $next && $next['due_now']?$next:null;
    }
}
