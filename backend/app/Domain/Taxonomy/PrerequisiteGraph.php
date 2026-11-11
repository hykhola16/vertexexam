<?php
namespace App\Domain\Taxonomy;
use DomainException;
final class PrerequisiteGraph {
    /** $edges are pairs [concept_id, prerequisite_concept_id]. */
    public static function assertAcyclic(array $edges):void {
        $adj=[];
        foreach($edges as [$concept,$prereq]){
            $a=(int)$concept;$b=(int)$prereq;
            if($a===$b)throw new DomainException('Concept cannot be its own prerequisite.');
            $adj[$a][$b]=true;
        }
        $color=[];
        $visit=function($node)use(&$visit,&$adj,&$color):void {
            if(($color[$node]??0)===1) throw new DomainException('Circular concept prerequisite detected.');
            if(($color[$node]??0)===2)return;
            $color[$node]=1;
            foreach(array_keys($adj[$node]??[]) as $next)$visit($next);
            $color[$node]=2;
        };
        foreach(array_keys($adj) as $node)$visit($node);
    }
}
