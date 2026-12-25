<?php
namespace App\Domain\Practice;

/** Practice recommendations never change an assessment's confidence or severity. */
final class PracticePlan {
    public static function lane(array $profile):string {
        if(PracticePolicy::eligibleProfile($profile,'weakness'))return 'weakness';
        if(($profile['evidence_status']??'insufficient')!=='sufficient'){
            if(($profile['wrong']??0)>0)return 'mistakes';
            if(($profile['explicit_skip']??0)+($profile['visited_blank']??0)>0)return 'skipped';
            if(empty($profile['independent_questions']))return 'coverage';
        }
        return 'revision';
    }
    public static function priority(array $p):bool {
        return in_array(self::lane($p),['weakness','mistakes','skipped'],true);
    }
    public static function stage(array $profiles,int $results):string {
        if(!$results)return 'syllabus';
        foreach($profiles as $p)if(($p['evidence_status']??null)==='sufficient')return 'assessed';
        return 'initial';
    }
    public static function initialBudgets(int $count,int $weaknessBps):array {
        // Default 20-item first session aims for 10 mistakes, 4 skips, 4 gaps, 2 revision.
        // Scale the targeted share with the admin mix and round cumulative boundaries.
        $target=(int)round($count*min(1,$weaknessBps/6500*0.70));
        $wrong=(int)round($target*5/7);
        $gap=(int)round(($count-$target)*2/3);
        return ['mistakes'=>$wrong,'skipped'=>$target-$wrong,'coverage'=>$gap,'revision'=>$count-$target-$gap];
    }
}
