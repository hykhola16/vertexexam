<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
final class MockFixedPaperItem extends Model {
    protected $guarded=[];
    public function uploadRow(){return $this->belongsTo(CentralQuestionImportRow::class,'import_row_id');}
    public function assignment(){return $this->belongsTo(QuestionExamAssignment::class,'assignment_id');}
}
