<?php

use App\Jobs\QueueHeartbeatJob;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schedule;
use App\Domain\Auth\PhoneNormalizer;

// Website CMS uses immutable, separately approved scheduled snapshots.
Schedule::call(function():void {
    try {app(\App\Services\WebsiteCms::class)->releaseDue();}
    catch(\Throwable $e) {\Illuminate\Support\Facades\Log::error('WEBSITE_CMS_SCHEDULE_FAILED',['type'=>get_class($e)]);}
})->name('website-cms:publish-scheduled')->everyMinute()->withoutOverlapping(3);
Artisan::command('website-cms:publish-due',function():int {
    $count=app(\App\Services\WebsiteCms::class)->releaseDue();
    $this->info('Website CMS snapshots published: '.$count);
    return 0;
})->purpose('Publish an authorized scheduled Website CMS snapshot safely');


Schedule::call(function (): void {
    Cache::put('foundation:scheduler-heartbeat',now()->toIso8601String(),180);
})->name('foundation:scheduler-heartbeat')->everyMinute()->withoutOverlapping(2);
Schedule::job(new QueueHeartbeatJob, 'diagnostics')->everyFiveMinutes();

Artisan::command('foundation:queue-probe', function (): void {
    QueueHeartbeatJob::dispatch();
    $this->info('Dispatched queue probe. Run worker with --queue=diagnostics,otp,default.');
})->purpose('Dispatch a real diagnostic queue job');

// Bootstrap from a trusted server console ONLY. The operator must PERSONALLY verify
// phone possession before this irreversible trust decision; the CLI does not send OTP.
// Never expose this command to a web or user-facing API.
Artisan::command('vertex:admin:create {phone} {name} {--confirm-phone-ownership : Trusted operator attests to independently verifying phone possession}', function (string $phone, string $name): int {
    try { $phone = PhoneNormalizer::indianMobile($phone); }
    catch (\InvalidArgumentException $e) { $this->error($e->getMessage()); return 1; }
    if (!$this->option('confirm-phone-ownership')) {
        $this->error('Phone ownership must be independently verified before privileged bootstrap. Use --confirm-phone-ownership only after checking.');
        return 1;
    }
    if (!$this->confirm('Trusted bootstrap: confirm mobile ownership and super-admin privilege for this account?', false)) {
        $this->warn('Cancelled.'); return 1;
    }
    $password = $this->secret('Choose a unique admin password (min 12 chars)');
    if (!is_string($password) || strlen($password) < 12) {
        $this->error('Password must contain at least 12 characters.'); return 1;
    }
    $role = Role::query()->where('slug','super_admin')->first();
    if (!$role) {
        $this->error('Seed roles first: php artisan db:seed --class=RolePermissionSeeder'); return 1;
    }
    if (User::query()->where('phone_e164',$phone)->exists()) {
        $this->error('This mobile number already exists; no privilege escalation performed.'); return 1;
    }
    $user=\Illuminate\Support\Facades\DB::transaction(function () use ($phone,$name,$password,$role) {
        $user = User::query()->create([
            'phone_e164'=>$phone,'name'=>$name,'password'=>Hash::make($password),
            'status'=>'active','locale'=>'hi','phone_verified_at'=>now(),
        ]);
        $user->roles()->attach($role->id);
        app(\App\Services\AuditWriter::class)->record(null,'admin.trusted_bootstrap','user',(string)$user->id,
            ['operator_attested_phone_ownership'=>true,'role'=>'super_admin']);
        return $user;
    });
    $this->info('Super admin #'.$user->id.' created. Mobile ownership was TRUSTED-OPERATOR attested (not verified via MSG91).');
    return 0;
})->purpose('Create an initial super admin through trusted shell, with explicit phone ownership attestation');

// Part 07: expire by server deadline even when the student never reconnects.
Schedule::call(function ():void {
    app(\App\Services\Attempts\AttemptEngine::class)->finalizeExpired(100);
})->name('attempts:finalize-expired')->everyMinute()->withoutOverlapping(2);

Artisan::command('attempts:finalize-expired {--batch=100}',function():int {
    $number=app(\App\Services\Attempts\AttemptEngine::class)->finalizeExpired((int)$this->option('batch'));
    $this->info('Finalized expired attempts: '.$number);
    return 0;
})->purpose('Finalize expired mock/live attempts using UTC server deadlines');

// Part 08: score finalized submissions from immutable evidence. A failure is logged and retried,
// never converted into a success or silently overwritten.
Schedule::call(function():void {
    $pending=\App\Models\TestAttempt::whereIn('status',['submitted','auto_submitted'])
        ->whereDoesntHave('result')->orderBy('id')->limit(100)->pluck('id');
    foreach($pending as $id){
        try{app(\App\Services\Results\ResultEngine::class)->ensure((int)$id);}
        catch(\Throwable $e){\Illuminate\Support\Facades\Log::error('RESULT_CALCULATION_FAILED',
            ['attempt_id'=>(int)$id,'type'=>get_class($e)]);}
    }
})->name('results:calculate-pending')->everyMinute()->withoutOverlapping(2);
Artisan::command('results:calculate-pending {--limit=100}',function():int {
    $count=0;$failures=0;$limit=max(1,min(500,(int)$this->option('limit')));
    $ids=\App\Models\TestAttempt::whereIn('status',['submitted','auto_submitted'])
        ->whereDoesntHave('result')->orderBy('id')->limit($limit)->pluck('id');
    foreach($ids as $id){try{app(\App\Services\Results\ResultEngine::class)->ensure((int)$id);$count++;}
    catch(\Throwable $e){$failures++;$this->error('Failed attempt ID: '.$id.' ('.get_class($e).')');}}
    $this->info('Results calculated: '.$count.'; failures: '.$failures);
    return $failures?1:0;
})->purpose('Idempotently calculate immutable mock results from submitted evidence');

// Part 08 hardening: batched globally-scoped answer-key correction reconciliation.
// Never release a mixed leaderboard or partially-corrected results while a batch is open.
Schedule::call(function():void {
    $ids=\App\Models\MockAnswerKeyCorrection::where('status','processing')->orderBy('id')->limit(4)->pluck('id');
    foreach($ids as $id){try{app(\App\Services\Results\ResultEngine::class)->processPaperCorrection((int)$id,100);}
    catch(\Throwable $e){\Illuminate\Support\Facades\Log::error('RESULT_KEY_RECONCILIATION_FAILED',
        ['batch_id'=>(int)$id,'exception'=>get_class($e)]);}}
})->name('results:reconcile-paper-keys')->everyMinute()->withoutOverlapping(3);
Artisan::command('results:reconcile-paper-keys {--limit=100}',function():int {
    $ids=\App\Models\MockAnswerKeyCorrection::where('status','processing')->orderBy('id')->limit(10)->pluck('id');
    $failures=0;
    foreach($ids as $id){try{$out=app(\App\Services\Results\ResultEngine::class)
        ->processPaperCorrection((int)$id,max(1,min(500,(int)$this->option('limit'))));
        $this->info('Batch '.$id.': '.$out['status'].', remaining '.$out['remaining']);
        if(count($out['failed_attempt_ids']??[])>0)$failures++;
    }catch(\Throwable $e){$failures++;$this->error('Batch '.$id.': '.get_class($e));}}
    return $failures?1:0;
})->purpose('Reconcile all finalized students after a published mock answer-key correction');


// Part 09 — targeted recomputation plus periodic queue-failure recovery.
Artisan::command('weakness:recompute {student_id} {exam_id}', function():int {
    $student=(int)$this->argument('student_id');$exam=\App\Models\Exam::find((int)$this->argument('exam_id'));
    if(!$exam||!\App\Models\User::whereKey($student)->exists()){
        $this->error('Unknown student or exam');return 1;
    }
    try{$run=app(\App\Services\Weakness\WeaknessAnalysisService::class)->recompute($student,$exam);
        $this->info('Weakness run #'.$run->id.' status='.$run->status);return 0;}
    catch(\Throwable $e){$this->error(get_class($e).': '.$e->getMessage());return 1;}
})->purpose('Recompute an exam-isolated weakness snapshot from released verified result revisions');

Schedule::call(function():void {
    // Recovery scan for missing/failed dispatch, bounded per minute; cache lock suppresses floods.
    $latest=\App\Models\TestResult::query()->where('updated_at','>=',now('UTC')->subDay())
        ->orderByDesc('id')->limit(40)->get(['user_id','exam_id']);
    foreach($latest->unique(fn($r)=>$r->user_id.':'.$r->exam_id) as $r){
        $key='weakness:recovery:'.$r->user_id.':'.$r->exam_id;
        if(\Illuminate\Support\Facades\Cache::add($key,1,300))
            \App\Jobs\RecomputeStudentWeakness::dispatch((int)$r->user_id,(int)$r->exam_id)->onQueue('learning');
    }
})->name('weakness:recovery-scan')->everyFiveMinutes()->withoutOverlapping(2);


// Part 10: finalize expired practice without user reconnect. UTC deadline is authoritative.
Schedule::call(function():void {
    try{app(\App\Services\Practice\PracticeSessionService::class)->expireBatch(100);}
    catch(\Throwable $e){\Illuminate\Support\Facades\Log::error('PRACTICE_EXPIRATION_FAILED',
        ['exception'=>get_class($e)]);}
})->name('practice:expire')->everyMinute()->withoutOverlapping(2);
Artisan::command('practice:expire {--limit=100}',function():int {
    $count=app(\App\Services\Practice\PracticeSessionService::class)->expireBatch(
        max(1,min(500,(int)$this->option('limit'))));
    $this->info('Expired practice sessions: '.$count);return 0;
})->purpose('Finalize expired adaptive-practice sessions from server deadline');

// Part 11: idempotent recovery/revision expiry; due stages remain visible until completed.
Schedule::call(function():void {
    try{app(\App\Services\Recovery\RecoverySessionService::class)->expireBatch(100);}
    catch(\Throwable $e){\Illuminate\Support\Facades\Log::error('RECOVERY_EXPIRATION_FAILED',[
        'exception'=>get_class($e)]);}
})->name('recovery:expire')->everyMinute()->withoutOverlapping(2);
Artisan::command('recovery:expire {--limit=100}',function():int {
    $count=app(\App\Services\Recovery\RecoverySessionService::class)->expireBatch(
        max(1,min(500,(int)$this->option('limit'))));
    $this->info('Expired recovery/revision sessions: '.$count);return 0;
})->purpose('Finalize expired recovery/revision sessions using server UTC deadlines');

// Part 15 — bounded provider reconciliation and retry queue; never treat callbacks as payment proof.
\Illuminate\Support\Facades\Schedule::command('billing:reconcile --limit=50')
    ->everyFifteenMinutes()->withoutOverlapping(10)->name('billing:provider-reconcile');

// Vertex Connect isolated module
require __DIR__.'/vertex-connect-console.php';
