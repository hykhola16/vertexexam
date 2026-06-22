<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class AdminBackupStorageService
{
    public function backupRoot(): string
    {
        return rtrim((string) config('backup.local_root'), DIRECTORY_SEPARATOR);
    }

    public function packagesRoot(): string
    {
        return $this->backupRoot().DIRECTORY_SEPARATOR.config('backup.package_directory', 'packages');
    }

    public function validatedRoot(): string
    {
        return $this->backupRoot().DIRECTORY_SEPARATOR.config('backup.validated_directory', 'validated');
    }

    public function restoreWorkspaceRoot(string $restorePublicId): string
    {
        $relative = trim((string) config('backup.restore.workspace_path', 'backups/restore-work'), '/\\');

        return storage_path('app'.DIRECTORY_SEPARATOR.$relative.DIRECTORY_SEPARATOR.$restorePublicId);
    }

    public function quarantineRoot(): string
    {
        return $this->backupRoot().DIRECTORY_SEPARATOR.config('backup.quarantine_directory', 'quarantine');
    }

    public function storeUploadToQuarantine(UploadedFile $file, string $publicId): array
    {
        $directory = $this->quarantineRoot().DIRECTORY_SEPARATOR.$publicId;
        File::ensureDirectoryExists($directory);

        $filename = $publicId.'-'.preg_replace('/[^A-Za-z0-9._-]/', '-', $file->getClientOriginalName() ?: 'backup.zip');
        $path = $directory.DIRECTORY_SEPARATOR.$filename;
        $file->move($directory, $filename);

        return [
            'path' => $path,
            'relative_path' => $this->relativeLocalPath($path),
            'filename' => $filename,
            'size_bytes' => File::size($path),
            'checksum_sha256' => hash_file('sha256', $path),
        ];
    }

    public function importFromDiskToQuarantine(string $disk, string $objectKey, string $publicId): array
    {
        $directory = $this->quarantineRoot().DIRECTORY_SEPARATOR.$publicId;
        File::ensureDirectoryExists($directory);

        $filename = $publicId.'-'.basename($objectKey);
        $path = $directory.DIRECTORY_SEPARATOR.$filename;

        $stream = Storage::disk($disk)->readStream($objectKey);

        if (! is_resource($stream)) {
            throw new RuntimeException('Unable to open the selected backup object from remote storage.');
        }

        $target = fopen($path, 'wb');

        if ($target === false) {
            throw new RuntimeException('Unable to write imported backup into quarantine storage.');
        }

        try {
            stream_copy_to_stream($stream, $target);
        } finally {
            fclose($target);
            fclose($stream);
        }

        return [
            'path' => $path,
            'relative_path' => $this->relativeLocalPath($path),
            'filename' => $filename,
            'size_bytes' => File::size($path),
            'checksum_sha256' => hash_file('sha256', $path),
        ];
    }

    public function moveToValidated(string $sourcePath, string $publicId): array
    {
        $directory = $this->validatedRoot();
        File::ensureDirectoryExists($directory);

        $targetPath = $directory.DIRECTORY_SEPARATOR.$publicId.'-validated.zip';
        File::move($sourcePath, $targetPath);

        return [
            'path' => $targetPath,
            'relative_path' => $this->relativeLocalPath($targetPath),
            'filename' => basename($targetPath),
            'size_bytes' => File::size($targetPath),
            'checksum_sha256' => hash_file('sha256', $targetPath),
        ];
    }

    public function uploadToRemoteDisk(string $localPackagePath, ?string $disk = null): ?array
    {
        $disk = $disk ?: config('backup.remote_disk', 's3');

        if (! $disk || ! config("filesystems.disks.{$disk}")) {
            return null;
        }

        $diskConfig = (array) config("filesystems.disks.{$disk}", []);
        $driver = (string) ($diskConfig['driver'] ?? '');

        if ($driver === 's3' && blank($diskConfig['bucket'] ?? null)) {
            return null;
        }

        $remotePath = 'backups/'.basename($localPackagePath);
        $stream = fopen($localPackagePath, 'rb');

        if ($stream === false) {
            throw new RuntimeException('Unable to read local package before remote upload.');
        }

        try {
            $stored = Storage::disk($disk)->put($remotePath, $stream);
        } finally {
            fclose($stream);
        }

        if (! $stored || ! Storage::disk($disk)->exists($remotePath)) {
            throw new RuntimeException(sprintf('Backup package upload verification failed for disk [%s].', $disk));
        }

        return [
            'disk' => $disk,
            'path' => $remotePath,
            'size_bytes' => Storage::disk($disk)->size($remotePath),
        ];
    }

    public function relativeLocalPath(string $absolutePath): string
    {
        $normalizedAbsolute = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $absolutePath);
        $normalizedBase = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, storage_path('app'));

        if (str_starts_with(strtolower($normalizedAbsolute), strtolower($normalizedBase))) {
            return ltrim(substr($normalizedAbsolute, strlen($normalizedBase)), DIRECTORY_SEPARATOR);
        }

        return ltrim($normalizedAbsolute, DIRECTORY_SEPARATOR);
    }

    public function absoluteLocalPath(string $path): string
    {
        if (preg_match('/^[A-Za-z]:[\\\\\\/]/', $path) === 1 || str_starts_with($path, DIRECTORY_SEPARATOR)) {
            return $path;
        }

        return storage_path('app'.DIRECTORY_SEPARATOR.ltrim($path, DIRECTORY_SEPARATOR));
    }
}
