<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
final class MockTest extends Model {
    protected $guarded=[];
    protected function casts():array{return ['revision'=>'integer','active_version_id'=>'integer'];}
    public function blueprint(){return $this->hasOne(MockBlueprint::class);}
    public function allocations(){return $this->hasMany(MockBlueprintAllocation::class);}
    public function manualQuestions(){return $this->hasMany(MockManualQuestion::class)->orderBy('position');}
    public function versions(){return $this->hasMany(MockTestVersion::class);}
    public function schedule(){return $this->hasOne(MockTestSchedule::class);}
    public function getRouteKeyName():string{return 'id';}
}
