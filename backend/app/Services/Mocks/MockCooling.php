<?php
namespace App\Services\Mocks;
use App\Models\{MockTest,MockTestVersion};
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/** Strict canonical exclusion from the last N published paper versions and D days.
 * PYQ/Expert papers are fixed editorial collections: they neither consume nor obey cooling.
 */
final class MockCooling {
    public function apply(Builder $pool,MockTest $mock,int $examId,int $lastMocks,int $days):Builder {
        if(in_array($mock->test_type,['pyq','expert','live'],true)||($lastMocks===0&&$days===0))return $pool;
        $scope=DB::table('mock_test_versions as v')
            ->join('mock_tests as m','m.id','=','v.mock_test_id')
            ->where('v.exam_id',$examId)->where('v.mock_test_id','!=',$mock->id)
            ->whereIn('v.state',['published','superseded'])
            ->whereNotIn('m.test_type',['pyq','expert','live']);
        $versionIds=[];
        if($lastMocks>0)$versionIds=(clone $scope)->orderByDesc('v.published_at')
            ->orderByDesc('v.id')->limit($lastMocks)->pluck('v.id')->map(fn($x)=>(int)$x)->all();
        if($days>0){
            $byDate=(clone $scope)->where('v.published_at','>=',now()->subDays($days))
                ->pluck('v.id')->map(fn($x)=>(int)$x)->all();
            $versionIds=array_values(array_unique(array_merge($versionIds,$byDate)));
        }
        if(!$versionIds)return $pool;
        // Exclude by canonical question ID, never just by exam-specific assignment ID.
        return $pool->whereNotIn('question_id',function($q)use($versionIds){
            $q->select('qa.question_id')->from('mock_test_questions as pq')
                ->join('question_exam_assignments as qa','qa.id','=','pq.assignment_id')
                ->whereIn('pq.mock_test_version_id',$versionIds);
        });
    }
}
