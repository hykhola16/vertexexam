<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class TaxonomyQuestionDiagramService
{
    protected const TARGET_BYTES = 51200;

    protected const QUALITY_STEPS = [86, 78, 70, 62, 54, 46, 38, 30, 24, 18, 12];

    protected const MAX_DIMENSIONS = [2000, 1800, 1600, 1440, 1280, 1120, 960, 840, 720, 640, 560, 480];

    /**
     * @return array<string, int|string>
     */
    public function storeUploadedDiagram(UploadedFile $file, ?string $existingPath = null): array
    {
        if (! function_exists('imagecreatefromstring') || ! function_exists('imagewebp')) {
            throw ValidationException::withMessages([
                'diagram' => 'Diagram processing is not available on this server.',
            ]);
        }

        $sourceImage = $this->decodeUploadedImage($file);
        if (! $sourceImage) {
            throw ValidationException::withMessages([
                'diagram' => 'Diagram image format is not supported.',
            ]);
        }

        $sourceImage = $this->applyOrientation($file, $sourceImage);
        $bestBinary = null;
        $bestSize = null;
        $bestWidth = 0;
        $bestHeight = 0;

        foreach (self::MAX_DIMENSIONS as $maxDimension) {
            $resized = $this->resizeImage($sourceImage, $maxDimension);

            foreach (self::QUALITY_STEPS as $quality) {
                $encoded = $this->encodeWebp($resized, $quality);
                $encodedSize = strlen($encoded);

                if ($bestBinary === null || $encodedSize < $bestSize) {
                    $bestBinary = $encoded;
                    $bestSize = $encodedSize;
                    $bestWidth = imagesx($resized);
                    $bestHeight = imagesy($resized);
                }

                if ($encodedSize <= self::TARGET_BYTES) {
                    $bestBinary = $encoded;
                    $bestSize = $encodedSize;
                    $bestWidth = imagesx($resized);
                    $bestHeight = imagesy($resized);

                    break 2;
                }
            }

            imagedestroy($resized);
        }

        imagedestroy($sourceImage);

        if ($bestBinary === null || $bestSize === null) {
            throw ValidationException::withMessages([
                'diagram' => 'Diagram could not be optimized.',
            ]);
        }

        $relativePath = 'question-diagrams/question-diagram-'.now()->format('YmdHis').'-'.Str::lower(Str::random(10)).'.webp';
        Storage::disk('public')->put($relativePath, $bestBinary);
        $this->deleteStoredDiagram($existingPath, $relativePath);

        return [
            'diagram_path' => $relativePath,
            'diagram_mime_type' => 'image/webp',
            'diagram_size_bytes' => $bestSize,
            'diagram_width' => $bestWidth,
            'diagram_height' => $bestHeight,
        ];
    }

    public function publicUrl(?string $storedPath): ?string
    {
        $relativePath = $this->normalizeStoredPath($storedPath);

        if (! $relativePath) {
            return null;
        }

        $storageUrl = Storage::disk('public')->url($relativePath);
        if ($storageUrl === '') {
            return null;
        }

        if (Str::startsWith($storageUrl, ['http://', 'https://'])) {
            return $storageUrl;
        }

        $request = request();
        $baseUrl = null;

        if ($request) {
            $requestRoot = trim((string) $request->root());
            if ($requestRoot !== '') {
                $baseUrl = rtrim($requestRoot, '/');
            }
        }

        if (! $baseUrl) {
            $configuredAppUrl = trim((string) config('app.url'));
            if ($configuredAppUrl !== '') {
                $baseUrl = rtrim($configuredAppUrl, '/');
            }
        }

        if (! $baseUrl) {
            return '/'.ltrim($storageUrl, '/');
        }

        return rtrim($baseUrl, '/').'/'.ltrim($storageUrl, '/');
    }

    public function deleteStoredDiagram(?string $storedPath, ?string $skipPath = null): void
    {
        $relativePath = $this->normalizeStoredPath($storedPath);
        $skipRelativePath = $this->normalizeStoredPath($skipPath);

        if (! $relativePath || $relativePath === $skipRelativePath) {
            return;
        }

        if (Str::startsWith($relativePath, 'question-diagrams/')) {
            Storage::disk('public')->delete($relativePath);
        }
    }

    /**
     * @return array<int, string>
     */
    public static function payloadKeys(): array
    {
        return [
            'diagram_path',
            'diagram_mime_type',
            'diagram_size_bytes',
            'diagram_width',
            'diagram_height',
        ];
    }

    protected function resizeImage($sourceImage, int $maxDimension)
    {
        $sourceWidth = imagesx($sourceImage);
        $sourceHeight = imagesy($sourceImage);
        $largestSide = max($sourceWidth, $sourceHeight);

        if ($largestSide <= 0) {
            throw ValidationException::withMessages([
                'diagram' => 'Diagram dimensions are invalid.',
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
                'diagram' => 'Diagram image could not be encoded.',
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
                'diagram' => 'Diagram file could not be read.',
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
