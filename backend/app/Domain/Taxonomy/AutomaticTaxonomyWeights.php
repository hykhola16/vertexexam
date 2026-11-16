<?php
namespace App\Domain\Taxonomy;

use DomainException;

/**
 * Read-time effective weights for non-subject taxonomy levels.
 * Database draft weights and immutable prior published snapshots are untouched.
 * The official subject distribution stays operator-owned and must sum to 10,000.
 */
final class AutomaticTaxonomyWeights {
    public static function allocate(array $children):array {
        $count=count($children);
        if($count===0)throw new DomainException('AUTO_WEIGHT_EMPTY_ACTIVE_CHILDREN');
        if($count>10000)throw new DomainException('AUTO_WEIGHT_TOO_MANY_ACTIVE_CHILDREN');
        $ids=[];
        foreach($children as $i=>$child){
            $id=(int)($child['id']??0);
            if($id<1||isset($ids[$id]))throw new DomainException('AUTO_WEIGHT_DUPLICATE_OR_INVALID_NODE');
            $ids[$id]=$i;
        }
        // Stable IDs, not incoming display order, determine rounding assignments.
        ksort($ids,SORT_NUMERIC);
        $base=intdiv(10000,$count);$extra=10000%$count;
        $weights=array_fill(0,$count,0);
        foreach($ids as $i){$weights[$i]=$base+($extra-->0?1:0);}
        if(array_sum($weights)!==10000)throw new DomainException('AUTO_WEIGHT_INVARIANT_FAILED');
        return $weights;
    }

    /** Effective weights are normalized at publish/readiness snapshot creation. */
    public static function normalizeSubjects(array $subjects):array {
        foreach($subjects as &$s){
            $masters=$s['masters']??[];
            if($masters===[])continue; // Publisher validates empty hierarchy separately.
            $masterWeights=self::allocate($masters);
            foreach($masters as $mi=>&$master){
                $master['weight_bps']=$masterWeights[$mi];
                $categories=$master['categories']??[];
                if($categories===[])continue;
                $catWeights=self::allocate($categories);
                foreach($categories as $ci=>&$category){
                    $category['weight_bps']=$catWeights[$ci];
                    $concepts=$category['concepts']??[];
                    if($concepts===[])continue;
                    $conceptWeights=self::allocate($concepts);
                    foreach($concepts as $ki=>&$concept)$concept['weight_bps']=$conceptWeights[$ki];
                    unset($concept);
                    $category['concepts']=$concepts;
                }
                unset($category);
                $master['categories']=$categories;
            }
            unset($master);
            $s['masters']=$masters;
        }
        unset($s);
        return $subjects;
    }
}
