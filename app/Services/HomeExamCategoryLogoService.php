<?php

namespace App\Services;

use App\Models\HomeExamCategory;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class HomeExamCategoryLogoService
{
    protected const TARGET_BYTES = 10240;

    protected const QUALITY_STEPS = [88, 80, 72, 64, 56, 48, 40, 32, 24, 18, 12];

    protected const MAX_DIMENSIONS = [512, 448, 384, 320, 256, 224, 192, 160, 144, 128, 112, 96, 80, 64];

    public function storeUploadedLogo(HomeExamCategory $category, UploadedFile $file, ?string $existingPath = null): string
    {
        $mime = $this->detectMimeType($file);

        $relativePath = $mime === 'image/svg+xml'
            ? $this->storeUploadedSvg($category, $file)
            : $this->storeUploadedRaster($category, $file);

        $this->deleteStoredLogo($existingPath, $relativePath);

        return $relativePath;
    }

    public function deleteStoredLogo(?string $storedPath, ?string $skipPath = null): void
    {
        $relativePath = $this->normalizeStoredPath($storedPath);
        $skipRelativePath = $this->normalizeStoredPath($skipPath);

        if (! $relativePath || $relativePath === $skipRelativePath) {
            return;
        }

        if (Str::startsWith($relativePath, 'exam-category-logos/')) {
            Storage::disk('public')->delete($relativePath);
        }
    }

    protected function storeUploadedRaster(HomeExamCategory $category, UploadedFile $file): string
    {
        if (! function_exists('imagecreatefromstring') || ! function_exists('imagewebp')) {
            throw ValidationException::withMessages([
                'logo_image' => 'Logo processing is not available on this server.',
            ]);
        }

        $sourceImage = $this->decodeUploadedRasterImage($file);
        if (! $sourceImage) {
            throw ValidationException::withMessages([
                'logo_image' => 'Logo image format is not supported.',
            ]);
        }

        $sourceImage = $this->applyOrientation($file, $sourceImage);
        $optimized = $this->optimizeRasterImage($sourceImage);
        imagedestroy($sourceImage);

        $relativePath = $this->buildStoragePath($category, 'webp');
        $stored = Storage::disk('public')->put($relativePath, $optimized);

        if (! $stored || ! Storage::disk('public')->exists($relativePath)) {
            throw ValidationException::withMessages([
                'logo_image' => 'Logo could not be saved to public storage. Check storage permissions and public storage configuration.',
            ]);
        }

        return $relativePath;
    }

    protected function storeUploadedSvg(HomeExamCategory $category, UploadedFile $file): string
    {
        $optimized = $this->optimizeSvgWithImagick($file);

        if (! $optimized) {
            throw ValidationException::withMessages([
                'logo_image' => 'SVG logos are auto-converted in the admin browser. If this keeps failing, upload JPG or PNG instead.',
            ]);
        }

        $relativePath = $this->buildStoragePath($category, 'webp');
        $stored = Storage::disk('public')->put($relativePath, $optimized);

        if (! $stored || ! Storage::disk('public')->exists($relativePath)) {
            throw ValidationException::withMessages([
                'logo_image' => 'Logo could not be saved to public storage. Check storage permissions and public storage configuration.',
            ]);
        }

        return $relativePath;
    }

    protected function optimizeRasterImage($sourceImage): string
    {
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
                    imagedestroy($resized);

                    return $encoded;
                }
            }

            imagedestroy($resized);
        }

        if ($bestBinary !== null && strlen($bestBinary) <= self::TARGET_BYTES) {
            return $bestBinary;
        }

        throw ValidationException::withMessages([
            'logo_image' => 'Logo could not be optimized below 10 KB. Use a simpler square logo.',
        ]);
    }

    protected function optimizeSvgWithImagick(UploadedFile $file): ?string
    {
        if (! class_exists(\Imagick::class) || ! class_exists(\ImagickPixel::class)) {
            return null;
        }

        $svg = @file_get_contents($file->getRealPath() ?: '');
        if (! is_string($svg) || trim($svg) === '') {
            throw ValidationException::withMessages([
                'logo_image' => 'SVG file could not be read.',
            ]);
        }

        $bestBinary = null;
        $bestSize = null;

        foreach (self::MAX_DIMENSIONS as $maxDimension) {
            foreach (self::QUALITY_STEPS as $quality) {
                try {
                    $image = new \Imagick();
                    $image->setBackgroundColor(new \ImagickPixel('transparent'));
                    $image->readImageBlob($svg);
                    $image->setImageBackgroundColor(new \ImagickPixel('transparent'));
                    $image->setImageAlphaChannel(\Imagick::ALPHACHANNEL_SET);
                    $image->thumbnailImage($maxDimension, $maxDimension, true, true);
                    $image->setImageFormat('webp');
                    $image->setImageCompressionQuality($quality);
                    $image->stripImage();
                    $binary = $image->getImagesBlob();
                    $image->clear();
                    $image->destroy();
                } catch (\Throwable) {
                    return null;
                }

                if (! is_string($binary) || $binary === '') {
                    continue;
                }

                $binarySize = strlen($binary);

                if ($bestBinary === null || $binarySize < $bestSize) {
                    $bestBinary = $binary;
                    $bestSize = $binarySize;
                }

                if ($binarySize <= self::TARGET_BYTES) {
                    return $binary;
                }
            }
        }

        if ($bestBinary !== null && strlen($bestBinary) <= self::TARGET_BYTES) {
            return $bestBinary;
        }

        throw ValidationException::withMessages([
            'logo_image' => 'SVG logo could not be optimized below 10 KB. Use a simpler SVG, JPG, or PNG.',
        ]);
    }

    protected function resizeImage($sourceImage, int $maxDimension)
    {
        $sourceWidth = imagesx($sourceImage);
        $sourceHeight = imagesy($sourceImage);
        $largestSide = max($sourceWidth, $sourceHeight);

        if ($largestSide <= 0) {
            throw ValidationException::withMessages([
                'logo_image' => 'Logo dimensions are invalid.',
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
                'logo_image' => 'Logo image could not be encoded.',
            ]);
        }

        return $binary;
    }

    protected function decodeUploadedRasterImage(UploadedFile $file)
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
                'logo_image' => 'Logo file could not be read.',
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

    protected function buildStoragePath(HomeExamCategory $category, string $extension): string
    {
        $slug = Str::slug($category->name) ?: 'exam-category';

        return sprintf(
            'exam-category-logos/exam-category-%d-%s-%s.%s',
            (int) $category->id,
            $slug,
            Str::lower((string) Str::uuid()),
            $extension
        );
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

    protected function detectMimeType(UploadedFile $file, ?string $realPath = null): string
    {
        $resolvedPath = $realPath ?: $file->getRealPath();

        if ($resolvedPath) {
            $detectedMime = strtolower((string) (@getimagesize($resolvedPath)['mime'] ?? ''));
            if ($detectedMime !== '') {
                return $detectedMime;
            }

            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            if ($finfo !== false) {
                $finfoMime = strtolower((string) finfo_file($finfo, $resolvedPath));
                finfo_close($finfo);

                if ($finfoMime !== '') {
                    return $finfoMime;
                }
            }
        }

        return strtolower((string) $file->getMimeType());
    }
}

