<?php
declare(strict_types=1);
require __DIR__.'/../app/Domain/Taxonomy/ExamIsolation.php';
require __DIR__.'/../app/Domain/Taxonomy/PrerequisiteGraph.php';
require __DIR__.'/../app/Domain/Taxonomy/SyllabusRules.php';
use App\Domain\Taxonomy\ExamIsolation;
use App\Domain\Taxonomy\PrerequisiteGraph;
use App\Domain\Taxonomy\SyllabusRules;
function shouldThrow(callable $f):void {try{$f();}catch(DomainException){return;}throw new RuntimeException('Expected DomainException');}
ExamIsolation::assertSameExam(1,1);
shouldThrow(fn()=>ExamIsolation::assertSameExam(1,2));
shouldThrow(fn()=>ExamIsolation::assertQuestionMappingApproved(false));
ExamIsolation::assertQuestionMappingApproved(true);
SyllabusRules::validateDifficulty(20,50,30,'police');
SyllabusRules::validateDifficulty(20,50,30,'group-d');
shouldThrow(fn()=>SyllabusRules::validateDifficulty(15,55,30,'invalid'));
SyllabusRules::validateBpsGroup([4000,6000],'siblings');
shouldThrow(fn()=>SyllabusRules::validateBpsGroup([6000,6000],'invalid'));
PrerequisiteGraph::assertAcyclic([[1,2],[2,3],[3,4]]);
shouldThrow(fn()=>PrerequisiteGraph::assertAcyclic([[1,2],[2,1]]));
shouldThrow(fn()=>PrerequisiteGraph::assertAcyclic([[1,1]]));
SyllabusRules::validateExamTree([['code'=>'maths','weight_bps'=>10000,
 'easy_pct'=>20,'medium_pct'=>50,'hard_pct'=>30,'masters'=>[['code'=>'arithmetic','weight_bps'=>10000,
 'categories'=>[['code'=>'percentage','weight_bps'=>10000,
 'concepts'=>[['code'=>'successive','weight_bps'=>10000]]]]]]]]);
echo "11 domain taxonomy assertions passed\n";
