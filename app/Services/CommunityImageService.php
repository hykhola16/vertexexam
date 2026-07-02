<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CommunityImageService
{
    protected const TARGET_BYTES = 30720;

    protected const QUALITY_STEPS = [84, 76, 68, 60, 52, 44, 36, 30, 24, 18, 12];

    protected const MAX_DIMENSIONS = [1600, 1440, 1280, 1120, 960, 840, 720, 640, 560, 480, 420, 360];

    public function storeUploadedImage(UploadedFile $file, string $directory): string
    {
        if (! function_exists('imagecreatefromstring') || ! function_exists('imagewebp')) {
            throw ValidationException::withMessages([
                'image' => 'Image processing is not available on this server.',
            ]);
        }

        $sourceImage = $this->decodeUploadedImage($file);
        if (! $sourceImage) {
            throw ValidationException::withMessages([
                'image' => 'Image format is not supported.',
            ]);
        }

        $sourceImage = $this->applyOrientation($file, $sourceImage);
        $bestBinary = null;
        $bestSize = null;

        foreach (self::MAX_DIMENSIONS as $maxDimension) {
            $resized = $this->resizeImage($sourceImage, $maxDimension);

            foreach (self::QUALITY_STEPS as $quality) {
                $encoded = $this->encodeWebp($resized, $quality);
                $encodedSize = strlen($encoded);

                if ($bestBinary === null || $encodedSize < $bestSize) {
                    $bestBinary = $encoded;
                    $bestSize = $encodedSize;
                }

                if ($encodedSize <= self::TARGET_BYTES) {
                    $bestBinary = $encoded;
                    break 2;
                }
            }

            imagedestroy($resized);
        }

        imagedestroy($sourceImage);

        if ($bestBinary === null) {
            throw ValidationException::withMessages([
                'image' => 'Image could not be optimized.',
            ]);
        }

        $relativePath = trim($directory, '/').'/community-'.now()->format('YmdHis').'-'.Str::lower(Str::random(10)).'.webp';
        $disk = Storage::disk('s3');

        $disk->put($relativePath, $bestBinary, [
            'ContentType' => 'image/webp',
            'CacheControl' => 'public, max-age=31536000, immutable',
        ]);

        return $disk->url($relativePath);
    }

    public function deleteStoredImage(?string $storedPath): void
    {
        $relativePath = $this->normalizeStoredPath($storedPath);
        if (! $relativePath) {
            return;
        }

        Storage::disk('s3')->delete($relativePath);
    }

    protected function resizeImage($sourceImage, int $maxDimension)
    {
        $sourceWidth = imagesx($sourceImage);
        $sourceHeight = imagesy($sourceImage);
        $largestSide = max($sourceWidth, $sourceHeight);

        if ($largestSide <= 0) {
            throw ValidationException::withMessages([
                'image' => 'Image dimensions are invalid.',
            ]);
        }

        $scale = min(1, $maxDimension / $largestSide);
        $targetWidth = max(1, (int) round($sourceWidth * $scale));
        $targetHeight = max(1, (int) round($sourceHeight * $scale));

        $canvas = imagecreatetruecolor($targetWidth, $targetHeight);
        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        $transparent = imagecolorallocatealpha($canvas, 0, 0, 0, 127);
        imagefill($canvas, 0, 0, $transparent);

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
                'image' => 'Image could not be encoded.',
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
        if ($binary === false) {
            throw ValidationException::withMessages([
                'image' => 'Image file could not be read.',
            ]);
        }

        return @imagecreatefromstring($binary);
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
            2 => $this->flipImage($image, IMG_FLIP_HORIZONTAL),
            3 => imagerotate($image, 180, 0),
            4 => $this->flipImage($image, IMG_FLIP_VERTICAL),
            5 => $this->flipImage(imagerotate($image, -90, 0), IMG_FLIP_HORIZONTAL),
            6 => imagerotate($image, -90, 0),
            7 => $this->flipImage(imagerotate($image, 90, 0), IMG_FLIP_HORIZONTAL),
            8 => imagerotate($image, 90, 0),
            default => $image,
        };
    }

    protected function flipImage($image, int $mode)
    {
        if (function_exists('imageflip')) {
            imageflip($image, $mode);
        }

        return $image;
    }

    protected function detectMimeType(UploadedFile $file, string $realPath): string
    {
        $detectedMime = strtolower((string) (@getimagesize($realPath)['mime'] ?? ''));
        if ($detectedMime !== '') {
            return $detectedMime;
        }

        return strtolower((string) $file->getMimeType());
    }

    protected function normalizeStoredPath(?string $storedPath): ?string
    {
        $value = trim((string) $storedPath);
        if ($value === '') {
            return null;
        }

        if (Str::startsWith($value, ['http://', 'https://'])) {
            $path = (string) parse_url($value, PHP_URL_PATH);
            if ($path !== '') {
                $value = $path;
            }
        }

        if (Str::startsWith($value, '/storage/')) {
            return ltrim(Str::after($value, '/storage/'), '/');
        }

        return ltrim($value, '/');
    }
}
