<?php
require __DIR__.'/../backend/app/Services/Questions/CentralQuestionImportService.php';

final class TargetIdList {
    public function __construct(private array $items){}
    public function all():array{return $this->items;}
}
final class FakeTargetSet implements IteratorAggregate,Countable {
    public function __construct(private array $items){}
    public function getIterator():Traversable{return new ArrayIterator($this->items);}
    public function count():int{return count($this->items);}
    public function pluck(string $key):TargetIdList{return new TargetIdList(array_map(fn($x)=>$x->$key,$this->items));}
    public function filter(callable $fn):self{return new self(array_values(array_filter($this->items,$fn)));}
    public function values():self{return new self(array_values($this->items));}
    public function isEmpty():bool{return !$this->items;}
    public function ids():array{return array_map(fn($x)=>$x->id,$this->items);}
}
$targets=new FakeTargetSet([(object)['id'=>11,'slug'=>'hssc-group-d'],(object)['id'=>12,'slug'=>'haryana-police']]);
$service=(new ReflectionClass(\App\Services\Questions\CentralQuestionImportService::class))->newInstanceWithoutConstructor();
$call=fn($row)=> (new ReflectionMethod($service,'eligibleTargets'))->invoke($service,$row,$targets)->ids();
function verify(bool $condition,string $message):void {if(!$condition){fwrite(STDERR,"FAIL: $message\n");exit(1);}}
verify($call([])===[11,12],'default all batch targets');
verify($call(['exclude_exam_codes'=>'haryana-police'])===[11],'row can block Police');
verify($call(['target_exam_codes'=>'haryana-police'])===[12],'row can target Police only');
verify($call(['target_exam_codes'=>' hssc-group-d, haryana-police ','exclude_exam_codes'=>'haryana-police'])===[11],'inclusion then exclusion');
verify($call(['target_exam_ids'=>'11;12','exclude_exam_ids'=>'12'])===[11],'numeric batch IDs');
foreach([
    ['exclude_exam_codes'=>'hssc-group-d,haryana-police'],
    ['target_exam_codes'=>'other-exam'],
    ['exclude_exam_codes'=>'other-exam'],
] as $bad){
    $threw=false;
    try{$call($bad);}catch(DomainException $e){$threw=true;}
    verify($threw,'invalid/empty selected targets must be rejected');
}
echo "Part 15 per-row exam inclusion/exclusion portable runtime: 8 checks passed\n";
