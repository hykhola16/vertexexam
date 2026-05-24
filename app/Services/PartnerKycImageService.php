<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PartnerKycImageService
{
    protected const TARGET_MIN_BYTES = 30720;
    protected const TARGET_MAX_BYTES = 81920;
    protected const QUALITY_STEPS = [75, 72, 68, 64, 60, 56, 52];
    protected const MAX_DIMENSIONS = [1200, 1100, 1000, 900, 800];

    public function storeUploadedDocument(UploadedFile $file, string $directory, ?string $existingPath = null): string
    {
        if (! function_exists('imagecreatefromstring') || ! function_exists('imagewebp')) {
            throw ValidationException::withMessages([
                'kyc' => 'Image processing is not available on this server.',
            ]);
        }

        $sourceImage = $this->decodeUploadedImage($file);
        if (! $sourceImage) {
            throw ValidationException::withMessages([
                'kyc' => 'KYC image format is not supported.',
            ]);
        }

        $sourceImage = $this->applyOrientation($file, $sourceImage);

        $sourceWidth = imagesx($sourceImage);
        $sourceHeight = imagesy($sourceImage);
        if ($sourceWidth < 800 || $sourceHeight < 600) {
            imagedestroy($sourceImage);

            throw ValidationException::withMessages([
                'kyc' => 'KYC image must be at least 800x600 and clearly readable.',
            ]);
        }

        $bestBinary = null;
        $bestDistance = PHP_INT_MAX;

        foreach (self::MAX_DIMENSIONS as $maxDimension) {
            $resized = $this->resizeImage($sourceImage, $maxDimension);

            foreach (self::QUALITY_STEPS as $quality) {
                $encoded = $this->encodeWebp($resized, $quality);
                $size = strlen($encoded);
                $distance = $this->targetDistance($size);

                if ($bestBinary === null || $distance < $bestDistance) {
                    $bestBinary = $encoded;
                    $bestDistance = $distance;
                }

                if ($size >= self::TARGET_MIN_BYTES && $size <= self::TARGET_MAX_BYTES) {
                    $bestBinary = $encoded;
                    $bestDistance = 0;
                    break 2;
                }
            }

            imagedestroy($resized);
        }

        imagedestroy($sourceImage);

        if ($bestBinary === null) {
            throw ValidationException::withMessages([
                'kyc' => 'KYC image could not be optimized.',
            ]);
        }

        $relativePath = trim($directory, '/').'/partner-kyc-'.now()->format('YmdHis').'-'.Str::lower(Str::random(10)).'.webp';
        Storage::disk('public')->put($relativePath, $bestBinary);
        $this->deleteStoredDocument($existingPath);

        return '/storage/'.$relativePath;
    }

    public function deleteStoredDocument(?string $storedPath): void
    {
        $relativePath = $this->normalizeStoredPath($storedPath);

        if ($relativePath && Str::startsWith($relativePath, 'partner/')) {
            Storage::disk('public')->delete($relativePath);
        }
    }

    protected function resizeImage($sourceImage, int $maxDimension)
    {
        $sourceWidth = imagesx($sourceImage);
        $sourceHeight = imagesy($sourceImage);
        $largestSide = max($sourceWidth, $sourceHeight);
        $scale = min(1, $maxDimension / max(1, $largestSide));
        $targetWidth = max(1, (int) round($sourceWidth * $scale));
        $targetHeight = max(1, (int) round($sourceHeight * $scale));

        $canvas = imagecreatetruecolor($targetWidth, $targetHeight);
        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        $white = imagecolorallocate($canvas, 255, 255, 255);
        imagefill($canvas, 0, 0, $white);

        imagecopyresampled(
            $canvas,
            $sourceImage,
            0,
            0,
            0,
            0,
            $targetWidth,
            $targetHeight,
            $sourceWidth,
            $sourceHeight
        );

        return $canvas;
    }

    protected function encodeWebp($image, int $quality): string
    {
        ob_start();
        imagewebp($image, null, $quality);
        $binary = ob_get_clean();

        if (! is_string($binary) || $binary === '') {
            throw ValidationException::withMessages([
                'kyc' => 'KYC image could not be encoded.',
            ]);
        }

        return $binary;
    }

    protected function decodeUploadedImage(UploadedFile $file)
    {
        $realPath = $file->getRealPath();
        if (! $realPath) {
            return false;
        }

        $mime = $this->detectMimeType($file, $realPath);
        $decoder = match ($mime) {
            'image/jpeg', 'image/jpg', 'image/pjpeg' => 'imagecreatefromjpeg',
            'image/png', 'image/x-png' => 'imagecreatefrompng',
            'image/gif' => 'imagecreatefromgif',
            'image/webp' => 'imagecreatefromwebp',
            default => null,
        };

        if ($decoder && function_exists($decoder)) {
            return @$decoder($realPath);
        }

        $binary = @file_get_contents($realPath);

        return $binary !== false ? @imagecreatefromstring($binary) : false;
    }

    protected function applyOrientation(UploadedFile $file, $image)
    {
        if (! function_exists('exif_read_data')) {
            return $image;
        }

        $realPath = $file->getRealPath();
        if (! $realPath || ! in_array($this->detectMimeType($file, $realPath), ['image/jpeg', 'image/jpg', 'image/pjpeg'], true)) {
            return $image;
        }

        $exif = @exif_read_data($realPath);
        $orientation = (int) ($exif['Orientation'] ?? 1);

        return match ($orientation) {
            3 => imagerotate($image, 180, 0),
            6 => imagerotate($image, -90, 0),
            8 => imagerotate($image, 90, 0),
            default => $image,
        };
    }

    protected function detectMimeType(UploadedFile $file, string $realPath): string
    {
        return (string) ($file->getMimeType() ?: mime_content_type($realPath) ?: '');
    }

    protected function normalizeStoredPath(?string $storedPath): ?string
    {
        $value = trim((string) $storedPath);
        if ($value === '') {
            return null;
        }

        if (Str::startsWith($value, '/storage/')) {
            return ltrim(Str::after($value, '/storage/'), '/');
        }

        return ltrim($value, '/');
    }

    protected function targetDistance(int $size): int
    {
        if ($size < self::TARGET_MIN_BYTES) {
            return self::TARGET_MIN_BYTES - $size;
        }

        if ($size > self::TARGET_MAX_BYTES) {
            return $size - self::TARGET_MAX_BYTES;
        }

        return 0;
    }
}
