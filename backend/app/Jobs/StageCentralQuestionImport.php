<?php
namespace App\Jobs;
use App\Services\Questions\CentralQuestionImportService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** Bounded 60-row stage preparation with resumable, row-idempotent progress. */
final class StageCentralQuestionImport implements ShouldQueue {
    use Dispatchable,InteractsWithQueue,Queueable,SerializesModels;
    public int $tries=3;
    public int $timeout=240;
    public function __construct(public int $batchId,public int $actorId){}
    public function handle(CentralQuestionImportService $service):void {
        $service->prepareStagingChunk($this->batchId,$this->actorId);
    }
    public function failed(\Throwable $e):void {
        \App\Models\CentralQuestionImportBatch::whereKey($this->batchId)
            ->where('status','preparing')->update([
                'status'=>'failed','last_error'=>substr($e->getMessage(),0,250),
            ]);
    }
}
