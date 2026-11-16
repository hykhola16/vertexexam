<?php
namespace App\Domain\Weakness;

use App\Domain\Taxonomy\PrerequisiteGraph;
use DomainException;

/** Deterministic, explainable per-exam/per-published-syllabus analysis; no AI claims.
 * Observations MUST be validated frozen current result items, never live authoring questions.
 * Repeated identical frozen question hashes contribute at most ONE independent answer.
 */
final class WeaknessEstimator {
    public const SCHEMA = 3;
    public const DEFAULTS = [
        'minimum_independent_questions'=>6, 'minimum_distinct_tests'=>2,
        'confidence_half_sample'=>12, 'recent_days'=>30, 'half_life_days'=>90,
        'critical_mastery_bps'=>3500, 'high_mastery_bps'=>5500,
        'moderate_mastery_bps'=>7500,
    ];
    public static function validateRules(array $rules):array {
        if(array_diff_key(self::DEFAULTS,$rules)||array_diff_key($rules,self::DEFAULTS))
            throw new DomainException('WEAKNESS_RULE_KEYS_INVALID');
        foreach($rules as $name=>$n){
            if(!is_int($n)||$n<1||$n>(str_ends_with($name,'_bps')?10000:3650))throw new DomainException('WEAKNESS_RULE_VALUE_INVALID:'.$name);
        }
        foreach(['critical_mastery_bps','high_mastery_bps','moderate_mastery_bps'] as $name){
            if($rules[$name]>10000)throw new DomainException('WEAKNESS_THRESHOLD_INVALID');
        }
        if($rules['minimum_distinct_tests']>$rules['minimum_independent_questions'])
            throw new DomainException('WEAKNESS_IMPOSSIBLE_SAMPLE_RULE');
        if(!($rules['critical_mastery_bps']<$rules['high_mastery_bps']&&
            $rules['high_mastery_bps']<$rules['moderate_mastery_bps']))
            throw new DomainException('WEAKNESS_THRESHOLDS_UNORDERED');
        return $rules;
    }
    /** @param array $nodes frozen version concept descriptors keyed by concept id
     * @param array $edges list of [dependent_concept_id, prerequisite_concept_id] from frozen snapshot
     * @param array $observations verified result-item evidence, each with distinct source revision and paper hash
     */
    public static function analyze(array $nodes,array $edges,array $observations,array $rules,int $asOf):array {
        self::validateRules($rules);
        if(!$nodes)throw new DomainException('EMPTY_PUBLISHED_CONCEPT_TREE');
        if($asOf<1)throw new DomainException('INVALID_ANALYSIS_AS_OF');
        // Reject malformed graph edges before dispatching to generic DFS; a bad
        // snapshot should produce a controlled DomainException, never a TypeError.
        foreach($edges as $edge){
            if(!is_array($edge)||count($edge)!==2||!is_numeric($edge[0])||!is_numeric($edge[1])||
                (int)$edge[0]<1||(int)$edge[1]<1)
                throw new DomainException('INVALID_PREREQUISITE_EDGE');
        }
        PrerequisiteGraph::assertAcyclic($edges);
        $normalized=[];
        foreach($nodes as $key=>$n){
            $id=(int)($n['id']??$key); $subject=(int)($n['subject_id']??0);
            if($id<1||$subject<1||isset($normalized[$id]))throw new DomainException('INVALID_FROZEN_CONCEPT');
            $weight=(int)($n['weight_bps']??0);
            if($weight<0||$weight>10000)throw new DomainException('INVALID_CONCEPT_WEIGHT');
            $normalized[$id]=['id'=>$id,'subject_id'=>$subject,
                'category_id'=>(int)($n['category_id']??0),'name_en'=>(string)($n['name_en']??''),
                'name_hi'=>(string)($n['name_hi']??''),'weight_bps'=>$weight];
        }
        foreach($edges as $edge){
            if(count($edge)!==2||!isset($normalized[(int)$edge[0]],$normalized[(int)$edge[1]]))
                throw new DomainException('CROSS_SYLLABUS_PREREQUISITE');
        }
        $buckets=[];$seenResultItems=[];
        foreach($observations as $o){
            $origin=(int)($o['result_item_id']??0);
            if($origin<1||isset($seenResultItems[$origin]))
                throw new DomainException('DUPLICATE_OR_INVALID_EVIDENCE_ORIGIN');
            $seenResultItems[$origin]=true;
            $id=(int)($o['concept_id']??0);
            if(!isset($normalized[$id])||$normalized[$id]['subject_id']!==(int)($o['subject_id']??0))
                throw new DomainException('CROSS_EXAM_CONCEPT_EVIDENCE');
            if(!in_array($o['classification']??null,['correct','wrong','explicit_skip','visited_blank','not_visited'],true))
                throw new DomainException('INVALID_WEAKNESS_EVIDENCE_CLASS');
            if(!in_array($o['difficulty']??null,['easy','medium','hard'],true))
                throw new DomainException('INVALID_WEAKNESS_DIFFICULTY');
            if(!preg_match('/^[0-9a-f]{64}$/D',(string)($o['question_sha256']??'')))
                throw new DomainException('INVALID_EVIDENCE_QUESTION_HASH');
            $ts=(int)($o['observed_at']??0);
            if($ts<1||$ts>$asOf+300)throw new DomainException('INVALID_EVIDENCE_TIME');
            if((int)($o['test_id']??0)<1||(int)($o['result_item_id']??0)<1)
                throw new DomainException('INVALID_EVIDENCE_ORIGIN');
            $buckets[$id][]=$o;
        }
        $profiles=[];
        foreach($normalized as $id=>$n){
            $all=$buckets[$id]??[];
            // Repetition is behavioural evidence only. The newest independent question wins.
            usort($all,static fn($a,$b)=>[$b['observed_at'],$b['result_item_id']]<=>[$a['observed_at'],$a['result_item_id']]);
            $distinct=[];$duplicates=0;$skipped=0;$blanks=0;$unvisited=0;
            foreach($all as $o){
                $class=$o['classification'];
                if($class==='explicit_skip'){$skipped++;continue;}
                if($class==='visited_blank'){$blanks++;continue;}
                if($class==='not_visited'){$unvisited++;continue;}
                if(isset($distinct[$o['question_sha256']])){$duplicates++;continue;}
                $distinct[$o['question_sha256']]=$o;
            }
            $unique=array_values($distinct);$trials=count($unique);
            $lastEvidenceAt=$unique?max(array_column($unique,'observed_at')):null;
            $tests=[];$correct=0;$wrong=0;$wCorrect=0.0;$wWrong=0.0;
            $recentC=0;$recentN=0;$olderC=0;$olderN=0;
            foreach($unique as $o){
                $tests[(int)$o['test_id']]=true;
                $isCorrect=$o['classification']==='correct';
                if($isCorrect)$correct++;else $wrong++;
                $age=max(0,($asOf-(int)$o['observed_at'])/86400);
                $recency=pow(0.5,$age/$rules['half_life_days']);
                $weight=($isCorrect?['easy'=>0.85,'medium'=>1.0,'hard'=>1.15]:
                    ['easy'=>1.15,'medium'=>1.0,'hard'=>0.85])[$o['difficulty']];
                $sourceMultiplier=\App\Domain\Learning\EvidencePolicy::weight((string)($o['source_type']??'full'));
                if($isCorrect)$wCorrect+=$weight*$recency*$sourceMultiplier;
                else $wWrong+=$weight*$recency*$sourceMultiplier;
                if($age<=$rules['recent_days']){$recentN++;$recentC+=(int)$isCorrect;}
                else {$olderN++;$olderC+=(int)$isCorrect;}
            }
            $testCount=count($tests);
            $sufficient=$trials>=$rules['minimum_independent_questions'] && $testCount>=$rules['minimum_distinct_tests'];
            // Mild symmetric Bayesian smoothing (prior alpha=beta=2).
            $mastery=(int)round(10000*(2+$wCorrect)/(4+$wCorrect+$wWrong));
            $confidence=(int)round(10000*($trials/($trials+$rules['confidence_half_sample']))
                *min(1.0,$testCount/max(1,$rules['minimum_distinct_tests'])));
            $severity='unknown';
            if($sufficient){
                $severity=$mastery<$rules['critical_mastery_bps']?'critical':
                    ($mastery<$rules['high_mastery_bps']?'high':
                    ($mastery<$rules['moderate_mastery_bps']?'moderate':'strong'));
            }
            $trend='insufficient_evidence';
            if($recentN>=3&&$olderN>=3){
                $diff=$recentC/$recentN-$olderC/$olderN;
                $trend=$diff>0.15?'improving':($diff< -0.15?'declining':'stable');
            }
            $profiles[$id]=[...$n,'severity'=>$severity,'mastery_bps'=>$mastery,
                'confidence_bps'=>$confidence,'independent_questions'=>$trials,'distinct_tests'=>$testCount,
                'correct'=>$correct,'wrong'=>$wrong,'explicit_skip'=>$skipped,'visited_blank'=>$blanks,
                'not_visited'=>$unvisited,'repeated_questions'=>$duplicates,'trend'=>$trend,
                'evidence_status'=>$sufficient?'sufficient':'insufficient',
                'last_evidence_at'=>$lastEvidenceAt,
                'priority_bps'=>0,'recommendation'=>'assessment','potential_prerequisites'=>[]];
        }
        foreach($profiles as $id=>&$p){
            $s=$p['severity'];$weakness=['critical'=>10000,'high'=>8000,'moderate'=>5500,'strong'=>1000,'unknown'=>4500][$s];
            // Confidence low -> assessment priority, not ungrounded weakness diagnosis.
            $p['priority_bps']=(int)round(min(10000,$weakness*(0.4+0.6*$p['confidence_bps']/10000)
                )); // Dynamic taxonomy weights must not alter student weakness priority.
            $p['recommendation']=$s==='unknown'?'assessment':($s==='strong'?'revision':'targeted_practice');
        }
        unset($p);
        foreach($edges as [$child,$pre]){
            $c=(int)$child;$p=(int)$pre;
            if(in_array($profiles[$c]['severity'],['critical','high','moderate'],true)
                && in_array($profiles[$p]['severity'],['critical','high','moderate','unknown'],true)){
                $profiles[$c]['potential_prerequisites'][]=[
                    'concept_id'=>$p,'severity'=>$profiles[$p]['severity'],
                    'basis'=>'published_prerequisite_edge_not_proven_causation'];
                $profiles[$p]['priority_bps']=min(10000,$profiles[$p]['priority_bps']+700);
            }
        }
        $total=count($profiles);$tested=count(array_filter($profiles,fn($p)=>$p['independent_questions']>0));
        $reliable=count(array_filter($profiles,fn($p)=>$p['evidence_status']==='sufficient'));
        uasort($profiles,fn($a,$b)=>[$b['priority_bps'],$a['id']]<=>[$a['priority_bps'],$b['id']]);
        return ['schema_version'=>self::SCHEMA,'as_of'=>$asOf,'concept_count'=>$total,
            'coverage_bps'=>(int)round(10000*$tested/$total),
            'assessed_coverage_bps'=>(int)round(10000*$reliable/$total),
            'profiles'=>array_values($profiles),'timing_status'=>'unavailable_without_verified_active_time',
            'method'=>'explainable_bayesian_weighted_evidence_not_proven_mastery'];
    }
}
