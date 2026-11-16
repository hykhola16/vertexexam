<?php
namespace Tests\Unit;

use App\Domain\Taxonomy\AutomaticTaxonomyWeights;
use DomainException;
use PHPUnit\Framework\TestCase;

final class AutomaticTaxonomyWeightsTest extends TestCase {
    public function test_exact_10000_for_large_active_groups():void {
        foreach([1,7,41,445,9999,10000] as $n){
            $rows=array_map(static fn($id)=>['id'=>$id,'weight_bps'=>0],range(1,$n));
            $actual=AutomaticTaxonomyWeights::allocate($rows);
            self::assertCount($n,$actual);
            self::assertSame(10000,array_sum($actual));
            self::assertLessThanOrEqual(1,max($actual)-min($actual));
        }
    }
    public function test_rounding_deterministic_even_when_sort_changes():void {
        $x=[['id'=>12],['id'=>3],['id'=>7]];
        $a=array_combine(array_column($x,'id'),AutomaticTaxonomyWeights::allocate($x));
        $x=array_reverse($x);
        $b=array_combine(array_column($x,'id'),AutomaticTaxonomyWeights::allocate($x));
        ksort($a);ksort($b);self::assertSame($a,$b);
    }
    public function test_invalid_or_duplicate_child_is_rejected():void {
        $this->expectException(DomainException::class);
        AutomaticTaxonomyWeights::allocate([['id'=>3],['id'=>3]]);
    }
    public function test_subject_weight_remains_official():void {
        $subjects=[['id'=>1,'weight_bps'=>6500,'masters'=>[['id'=>10,'weight_bps'=>0,'categories'=>[
            ['id'=>20,'weight_bps'=>0,'concepts'=>[['id'=>30,'weight_bps'=>0]]]]]]]];
        $res=AutomaticTaxonomyWeights::normalizeSubjects($subjects);
        self::assertSame(6500,$res[0]['weight_bps']);
        self::assertSame(10000,$res[0]['masters'][0]['categories'][0]['concepts'][0]['weight_bps']);
    }
}
