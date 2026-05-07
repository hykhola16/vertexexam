<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AvatarImageService
{
    protected const TARGET_BYTES = 51200;

    protected const QUALITY_STEPS = [82, 74, 66, 58, 50, 42, 36, 30, 24, 18, 12];

    protected const MAX_DIMENSIONS = [1080, 960, 840, 720, 640, 560, 480, 420, 360, 320, 280, 240, 200, 180];

    public function storeUploadedAvatar(UploadedFile $file, ?string $existingPath = null): string
    {
        if (! function_exists('imagecreatefromstring') || ! function_exists('imagewebp')) {
            throw ValidationException::withMessages([
                'avatar' => 'Avatar processing is not available on this server.',
            ]);
        }

        $sourceImage = $this->decodeUploadedImage($file);
        if (! $sourceImage) {
            throw ValidationException::withMessages([
                'avatar' => 'Avatar image format is not supported.',
            ]);
        }

        $sourceImage = $this->applyOrientation($file, $sourceImage);
        $sourceImage = $this->cropSquareImage($sourceImage);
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
                    $bestSize = $encodedSize;
                    break 2;
                }
            }

            imagedestroy($resized);
        }

        imagedestroy($sourceImage);

        if ($bestBinary === null) {
            throw ValidationException::withMessages([
                'avatar' => 'Avatar could not be optimized.',
            ]);
        }

        $relativePath = 'avatars/avatar-'.now()->format('YmdHis').'-'.Str::lower(Str::random(10)).'.webp';
        Storage::disk('public')->put($relativePath, $bestBinary);
        $this->deletePreviousAvatar($existingPath, $relativePath);

        return '/storage/'.$relativePath;
    }

    public function deleteStoredAvatar(?string $storedPath): void
    {
        $existingRelativePath = $this->normalizeStoredPath($storedPath);

        if ($existingRelativePath && Str::startsWith($existingRelativePath, 'avatars/')) {
            Storage::disk('public')->delete($existingRelativePath);
        }
    }

    protected function resizeImage($sourceImage, int $maxDimension)
    {
        $sourceWidth = imagesx($sourceImage);
        $sourceHeight = imagesy($sourceImage);
        $largestSide = max($sourceWidth, $sourceHeight);

        if ($largestSide <= 0) {
            throw ValidationException::withMessages([
                'avatar' => 'Avatar dimensions are invalid.',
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

    protected function cropSquareImage($sourceImage)
    {
        $sourceWidth = imagesx($sourceImage);
        $sourceHeight = imagesy($sourceImage);
        $squareSide = min($sourceWidth, $sourceHeight);

        if ($squareSide <= 0) {
            throw ValidationException::withMessages([
                'avatar' => 'Avatar dimensions are invalid.',
            ]);
        }

        if ($sourceWidth === $sourceHeight) {
            return $sourceImage;
        }

        $sourceX = max(0, (int) floor(($sourceWidth - $squareSide) / 2));
        $sourceY = max(0, (int) floor(($sourceHeight - $squareSide) / 2));
        $canvas = imagecreatetruecolor($squareSide, $squareSide);
        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        $transparent = imagecolorallocatealpha($canvas, 0, 0, 0, 127);
        imagefill($canvas, 0, 0, $transparent);

        imagecopyresampled(
            $canvas,
            $sourceImage,
            0,
            0,
            $sourceX,
            $sourceY,
            $squareSide,
            $squareSide,
            $squareSide,
            $squareSide
        );

        imagedestroy($sourceImage);

        return $canvas;
    }

    protected function encodeWebp($image, int $quality): string
    {
        ob_start();
        imagewebp($image, null, $quality);
        $binary = ob_get_clean();

        if (! is_string($binary) || $binary === '') {
            throw ValidationException::withMessages([
                'avatar' => 'Avatar image could not be encoded.',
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
                'avatar' => 'Avatar file could not be read.',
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

            return $image;
        }

        return $image;
    }

    protected function deletePreviousAvatar(?string $storedPath, string $newRelativePath): void
    {
        $existingRelativePath = $this->normalizeStoredPath($storedPath);
        if (! $existingRelativePath || $existingRelativePath === $newRelativePath) {
            return;
        }

        if (Str::startsWith($existingRelativePath, 'avatars/')) {
            Storage::disk('public')->delete($existingRelativePath);
        }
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

    protected function detectMimeType(UploadedFile $file, string $realPath): string
    {
        $detectedMime = strtolower((string) (@getimagesize($realPath)['mime'] ?? ''));
        if ($detectedMime !== '') {
            return $detectedMime;
        }

        return strtolower((string) $file->getMimeType());
    }
}
