<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminBackup;
use App\Services\AdminBackupService;
use App\Services\AdminBackupStatusService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdminBackupController extends Controller
{
    public function index(AdminBackupStatusService $backupStatusService): View
    {
        return view('admin.backups.index', [
            'backupCenter' => $backupStatusService->build(request()->user()),
            'focusSection' => request('section'),
        ]);
    }

    public function upload(AdminBackupStatusService $backupStatusService): View
    {
        return view('admin.backups.index', [
            'backupCenter' => $backupStatusService->build(request()->user()),
            'focusSection' => 'upload',
        ]);
    }

    public function store(Request $request, AdminBackupService $backupService): RedirectResponse
    {
        $data = $request->validate([
            'label' => ['nullable', 'string', 'max:190'],
            'storage_disk' => ['nullable', 'string', 'max:60'],
            'include_media_copy' => ['nullable', 'boolean'],
        ]);

        $backup = $backupService->queueFullSystemBackup($request->user(), [
            'label' => $data['label'] ?? null,
            'storage_disk' => $data['storage_disk'] ?? null,
            'include_media_copy' => $request->boolean('include_media_copy'),
            'trigger' => 'admin_ui',
        ]);

        return redirect()
            ->route('admin.backups.index', ['section' => 'create'])
            ->with('status', 'Full backup queued successfully: '.$backup->public_id);
    }

    public function storeUpload(Request $request, AdminBackupService $backupService): RedirectResponse
    {
        $data = $request->validate([
            'label' => ['nullable', 'string', 'max:190'],
            'expected_checksum' => ['nullable', 'regex:/^[A-Fa-f0-9]{64}$/'],
            'package' => [
                'required',
                'file',
                'extensions:zip',
                'mimetypes:application/zip,application/x-zip-compressed,application/octet-stream',
                'max:'.(int) ceil(((int) config('backup.max_upload_bytes', 536870912)) / 1024),
            ],
        ]);

        $backup = $backupService->handleUpload($request->user(), $request->file('package'), $data);

        return redirect()
            ->route('admin.backups.upload')
            ->with('status', 'Backup package uploaded: '.$backup->public_id.' ['.$backup->status.']');
    }

    public function import(Request $request, AdminBackupService $backupService): RedirectResponse
    {
        $availableDisks = collect(array_keys((array) config('filesystems.disks')))
            ->filter(fn (string $disk) => in_array($disk, ['s3', 'local', 'public'], true))
            ->values()
            ->all();

        $data = $request->validate([
            'disk' => ['required', 'string', Rule::in($availableDisks)],
            'object_key' => ['required', 'string', 'max:1024'],
            'expected_checksum' => ['nullable', 'regex:/^[A-Fa-f0-9]{64}$/'],
        ]);

        $backup = $backupService->importExistingBackup(
            $request->user(),
            $data['disk'],
            $data['object_key'],
            $data['expected_checksum'] ?? null,
        );

        return redirect()
            ->route('admin.backups.index', ['section' => 'upload'])
            ->with('status', 'Existing backup imported: '.$backup->public_id.' ['.$backup->status.']');
    }

    public function validatePackage(AdminBackup $backup, AdminBackupService $backupService): RedirectResponse
    {
        $report = $backupService->validate($backup);

        return redirect()
            ->route('admin.backups.index', ['section' => 'history'])
            ->with('status', 'Backup validation complete for '.$backup->public_id.': '.$report['status']);
    }

    public function dryRun(AdminBackup $backup, AdminBackupService $backupService): RedirectResponse
    {
        $report = $backupService->dryRun($backup);

        return redirect()
            ->route('admin.backups.index', ['section' => 'restore'])
            ->with('status', 'Dry-run restore complete for '.$backup->public_id.': '.$report['status']);
    }
}
