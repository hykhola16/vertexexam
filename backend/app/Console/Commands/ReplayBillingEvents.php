<?php
namespace App\Console\Commands;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use App\Jobs\Billing\ProcessBillingEvent;
class ReplayBillingEvents extends Command {
    protected $signature='billing:replay-events {--limit=50}';
    protected $description='Requeue dead-letter or stuck billing events; safe idempotent purchase verification';
    public function handle():int {
        $rows=DB::table('billing_provider_events')->whereIn('status',['retry','dead_letter'])
            ->orderBy('id')->limit(max(1,min(200,(int)$this->option('limit'))))->get(['id']);
        foreach($rows as $row)ProcessBillingEvent::dispatch((int)$row->id)->onQueue('billing');
        $this->info('Requeued '.$rows->count().' billing events.');return 0;
    }
}
