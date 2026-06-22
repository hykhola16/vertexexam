<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminBackup;
use App\Models\AdminBackupRestore;
use App\Services\AdminBackupRestoreLockService;
use App\Services\AdminBackupRestoreReadinessService;
use App\Services\AdminBackupRestoreService;
use App\Services\AdminBackupRestoreTargetService;
use App\Services\RestoreWriteGuardService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class AdminBackupRestoreController extends Controller
{
    public function index(
        Request $request,
        AdminBackupRestoreLockService $lockService,
        RestoreWriteGuardService $writeGuardService,
    ): View {
        $this->authorize('viewBackupRestoreCenter');

        $restores = AdminBackupRestore::query()
            ->with(['backup', 'requestedBy', 'approvedBy', 'preRestoreBackup'])
            ->latest('created_at')
            ->paginate(15);

        return view('admin.backups-restores-index', [
            'restores' => $restores,
            'lockReadiness' => $lockService->readiness(),
            'writePause' => $writeGuardService->payload(),
            'focusRestoreId' => $request->query('restore'),
            'currentRestoreEnabled' => (bool) config('backup.restore.current_database_enabled', false),
        ]);
    }

    public function create(
        Request $request,
        AdminBackup $backup,
        AdminBackupRestoreTargetService $targetService,
    ): View {
        $this->authorize('createBackupRestore');

        $allowedConnections = collect($targetService->allowedConnections())
            ->map(function (string $connectionName) use ($targetService): array {
                try {
                    $identity = $targetService->inspect($connectionName);

                    return [
                        'name' => $connectionName,
                        'status' => 'configured',
                        'host_masked' => $identity['host_masked'],
                        'database_masked' => $identity['database_masked'],
                        'username_configured' => $identity['username_configured'],
                        'password_configured' => $identity['password_configured'],
                    ];
                } catch (Throwable $exception) {
                    return [
                        'name' => $connectionName,
                        'status' => 'misconfigured',
                        'error' => $this->sanitizeError($exception->getMessage()),
                        'host_masked' => 'unavailable',
                        'database_masked' => 'unavailable',
                        'username_configured' => false,
                        'password_configured' => false,
                    ];
                }
            })
            ->all();

        return view('admin.backups-restores-create', [
            'backup' => $backup->load('creator', 'restores'),
            'allowedConnections' => $allowedConnections,
            'currentIdentity' => $targetService->currentIdentity(),
            'defaultMode' => old('restore_mode', $request->query('restore_mode', AdminBackupRestore::MODE_NEW_DATABASE)),
            'readinessReport' => session('restore_readiness_preview'),
            'restoreFeatures' => [
                'enabled' => (bool) config('backup.restore.enabled', true),
                'new_database_enabled' => (bool) config('backup.restore.new_database_enabled', true),
                'current_database_enabled' => (bool) config('backup.restore.current_database_enabled', false),
                'require_pre_backup' => (bool) config('backup.restore.require_pre_backup', true),
                'require_dry_run' => (bool) config('backup.restore.require_dry_run', true),
                'emergency_feature_message' => (string) config('backup.restore.emergency_feature_message'),
            ],
        ]);
    }

    public function readiness(
        Request $request,
        AdminBackup $backup,
        AdminBackupRestoreService $restoreService,
    ): RedirectResponse {
        $this->authorize('createBackupRestore');

        $payload = $this->validatedRestorePayload($request, checkConfirmations: false);

        try {
            $report = $restoreService->readiness($backup, $payload);
        } catch (Throwable $exception) {
            return back()
                ->withInput()
                ->withErrors(['restore_readiness' => $this->sanitizeError($exception->getMessage())]);
        }

        return redirect()
            ->route('admin.backups.restores.create', $backup)
            ->withInput()
            ->with('restore_readiness_preview', $report)
            ->with('status', 'Restore readiness checks completed for '.$backup->public_id.'.');
    }

    public function store(
        Request $request,
        AdminBackup $backup,
        AdminBackupRestoreService $restoreService,
    ): RedirectResponse {
        $this->authorize('createBackupRestore');

        $payload = $this->validatedRestorePayload($request, checkConfirmations: true);

        try {
            $restore = $restoreService->requestRestore($backup, $request->user(), $payload);
        } catch (Throwable $exception) {
            return back()
                ->withInput()
                ->withErrors(['restore_request' => $this->sanitizeError($exception->getMessage())]);
        }

        return redirect()
            ->route('admin.backups.restores.show', $restore)
            ->with('status', 'Restore request created: '.$restore->public_id.'. Review and approve before execution.');
    }

    public function show(AdminBackupRestore $restore): View
    {
        $this->authorize('viewBackupRestoreAudit');

        $restore->load(['backup', 'requestedBy', 'approvedBy', 'preRestoreBackup', 'steps']);
        $activeStatuses = [
            AdminBackupRestore::STATUS_PENDING,
            AdminBackupRestore::STATUS_VALIDATING,
            AdminBackupRestore::STATUS_WAITING_FOR_PRE_BACKUP,
            AdminBackupRestore::STATUS_PRE_BACKUP_RUNNING,
            AdminBackupRestore::STATUS_READY,
            AdminBackupRestore::STATUS_QUEUED,
            AdminBackupRestore::STATUS_RESTORING,
            AdminBackupRestore::STATUS_IMPORTING,
            AdminBackupRestore::STATUS_VALIDATING_RESTORED_DATABASE,
            AdminBackupRestore::STATUS_RUNNING_SMOKE_CHECKS,
        ];

        return view('admin.backups-restores-show', [
            'restore' => $restore,
            'canPoll' => in_array($restore->status, $activeStatuses, true),
            'readinessChecks' => data_get($restore->validation_report, 'checks', data_get($restore->metadata, 'readiness_report.checks', [])),
        ]);
    }

    public function approve(Request $request, AdminBackupRestore $restore, AdminBackupRestoreService $restoreService): RedirectResponse
    {
        $this->authorize('approveBackupRestore');

        try {
            $restoreService->approve($restore, $request->user());
        } catch (Throwable $exception) {
            return back()->withErrors(['restore_approve' => $this->sanitizeError($exception->getMessage())]);
        }

        return redirect()
            ->route('admin.backups.restores.show', $restore)
            ->with('status', 'Restore approved: '.$restore->public_id.'.');
    }

    public function execute(Request $request, AdminBackupRestore $restore, AdminBackupRestoreService $restoreService): RedirectResponse
    {
        $this->authorize('executeBackupRestore');

        try {
            $restore = $restoreService->queueExecution($restore, $request->user());
        } catch (Throwable $exception) {
            return back()->withErrors(['restore_execute' => $this->sanitizeError($exception->getMessage())]);
        }

        return redirect()
            ->route('admin.backups.restores.show', $restore)
            ->with('status', 'Restore queued on the backups queue: '.$restore->public_id.'.');
    }

    public function cancel(Request $request, AdminBackupRestore $restore, AdminBackupRestoreService $restoreService): RedirectResponse
    {
        $this->authorize('cancelBackupRestore');

        try {
            $restore = $restoreService->cancel($restore, $request->user());
        } catch (Throwable $exception) {
            return back()->withErrors(['restore_cancel' => $this->sanitizeError($exception->getMessage())]);
        }

        return redirect()
            ->route('admin.backups.restores.show', $restore)
            ->with('status', 'Restore cancelled: '.$restore->public_id.'.');
    }

    public function report(AdminBackupRestore $restore): StreamedResponse
    {
        $this->authorize('viewBackupRestoreAudit');

        $restore->load(['backup', 'requestedBy', 'approvedBy', 'preRestoreBackup', 'steps']);

        $payload = [
            'restore' => Arr::only($restore->toArray(), [
                'public_id',
                'restore_mode',
                'status',
                'target_environment',
                'target_connection_name',
                'target_database_name_masked',
                'target_host_masked',
                'started_at',
                'completed_at',
                'failed_at',
                'failure_stage',
                'failure_message',
                'rollback_status',
                'created_at',
                'updated_at',
            ]),
            'backup' => [
                'public_id' => $restore->backup?->public_id,
                'label' => $restore->backup?->label,
                'status' => $restore->backup?->status,
            ],
            'requested_by' => $restore->requestedBy?->only(['id', 'name', 'email']),
            'approved_by' => $restore->approvedBy?->only(['id', 'name', 'email']),
            'pre_restore_backup' => $restore->preRestoreBackup?->only(['public_id', 'status', 'label']),
            'dry_run_report' => $restore->dry_run_report,
            'validation_report' => $restore->validation_report,
            'smoke_test_report' => $restore->smoke_test_report,
            'cutover_report' => $restore->cutover_report,
            'metadata' => $restore->metadata,
            'steps' => $restore->steps->map(fn ($step) => Arr::only($step->toArray(), [
                'step_key',
                'step_label',
                'status',
                'started_at',
                'completed_at',
                'duration_ms',
                'message',
                'details',
            ]))->values()->all(),
        ];

        $filename = strtolower($restore->public_id).'-restore-report.json';

        return response()->streamDownload(function () use ($payload): void {
            echo json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        }, $filename, [
            'Content-Type' => 'application/json',
        ]);
    }

    private function validatedRestorePayload(Request $request, bool $checkConfirmations): array
    {
        $allowedModes = [AdminBackupRestore::MODE_NEW_DATABASE, AdminBackupRestore::MODE_REPLACE_CURRENT];
        $allowedConnections = app(AdminBackupRestoreTargetService::class)->allowedConnections();

        return $request->validate([
            'restore_mode' => ['required', 'string', Rule::in($allowedModes)],
            'target_connection_name' => [
                Rule::requiredIf(fn () => $request->input('restore_mode') === AdminBackupRestore::MODE_NEW_DATABASE),
                'nullable',
                'string',
                Rule::in($allowedConnections),
            ],
            'typed_confirmation' => [$checkConfirmations ? 'required' : 'nullable', 'string', 'max:120'],
            'danger_confirmation' => [
                Rule::requiredIf(fn () => $checkConfirmations && $request->input('restore_mode') === AdminBackupRestore::MODE_REPLACE_CURRENT),
                'nullable',
                'string',
                'max:160',
            ],
            'understand_restore_scope' => [$checkConfirmations ? 'accepted' : 'nullable'],
            'understand_no_auto_env_switch' => [$checkConfirmations ? 'accepted' : 'nullable'],
        ]);
    }

    private function sanitizeError(string $message): string
    {
        return preg_replace('/(password|pwd|secret|token|key)=([^\\s]+)/i', '$1=[redacted]', $message) ?: 'Restore request failed.';
    }
}
