<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
final class MockFixedPaperSession extends Model {
    protected $guarded=[];
    protected function casts():array{return ['reviewed_at'=>'datetime'];}
    public function items(){return $this->hasMany(MockFixedPaperItem::class,'session_id')->orderBy('position');}
    public function batch(){return $this->belongsTo(CentralQuestionImportBatch::class,'central_import_batch_id');}
    public function mock(){return $this->belongsTo(MockTest::class,'mock_test_id');}
}
