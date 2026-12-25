<?php
namespace App\Domain\Practice;
use DomainException;

/** Read only immutable published-syllabus tree, never live mutable taxonomy for question selection. */
final class PracticeSyllabus {
    public static function extract(string $snapshotJson):array {
        $tree=json_decode($snapshotJson,true,512,JSON_THROW_ON_ERROR);
        $nodes=[];$subjects=[];$topics=[];
        foreach(($tree['subjects']??[]) as $subject){
            $sid=(int)($subject['id']??0);if($sid<1)throw new DomainException('INVALID_PRACTICE_SYLLABUS');
            $subjects[$sid]=['id'=>$sid,'name_en'=>$subject['name_en']??'','name_hi'=>$subject['name_hi']??'',
                'easy_pct'=>(int)($subject['easy_pct']??35),
                'medium_pct'=>(int)($subject['medium_pct']??45),
                'hard_pct'=>(int)($subject['hard_pct']??20)];
            foreach(($subject['masters']??[]) as $master){
                $mid=(int)($master['id']??0);
                foreach(($master['categories']??[]) as $category){
                    $tid=(int)($category['id']??0);
                    if($tid<1||$mid<1)throw new DomainException('INVALID_PRACTICE_SYLLABUS');
                    $topics[$tid]=['id'=>$tid,'subject_id'=>$sid,'master_id'=>$mid,
                        'name_en'=>$category['name_en']??'','name_hi'=>$category['name_hi']??''];
                    foreach(($category['concepts']??[]) as $concept){
                        $cid=(int)($concept['id']??0);
                        if($cid<1||isset($nodes[$cid]))throw new DomainException('INVALID_PRACTICE_SYLLABUS');
                        $nodes[$cid]=['id'=>$cid,'subject_id'=>$sid,'master_id'=>$mid,'topic_id'=>$tid,
                            'name_en'=>$concept['name_en']??'','name_hi'=>$concept['name_hi']??'',
                            'weight_bps'=>(int)($concept['weight_bps']??0)];
                    }
                }
            }
        }
        if(!$nodes)throw new DomainException('EMPTY_PRACTICE_SYLLABUS');
        return ['nodes'=>$nodes,'subjects'=>$subjects,'topics'=>$topics];
    }
    public static function filter(array $tree,?int $subject,?int $topic,?int $concept):array {
        if($subject&&!isset($tree['subjects'][$subject]))throw new DomainException('SUBJECT_OUTSIDE_PUBLISHED_SYLLABUS');
        if($topic&&(!isset($tree['topics'][$topic])||$tree['topics'][$topic]['subject_id']!==$subject))
            throw new DomainException('TOPIC_OUTSIDE_PUBLISHED_SYLLABUS');
        if($concept&&(!isset($tree['nodes'][$concept])||($subject && $tree['nodes'][$concept]['subject_id']!==$subject)||
            ($topic&&$tree['nodes'][$concept]['topic_id']!==$topic)))
            throw new DomainException('CONCEPT_OUTSIDE_PUBLISHED_SYLLABUS');
        return array_filter($tree['nodes'],static fn($n)=>(!$subject||$n['subject_id']===$subject)&&
            (!$topic||$n['topic_id']===$topic)&&(!$concept||$n['id']===$concept));
    }
}
