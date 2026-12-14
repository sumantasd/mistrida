<?php

namespace App\Services\Media;

use App\Models\CmsHomepageSection;
use App\Models\CmsMediaAsset;
use App\Models\CmsPage;
use App\Models\PromotionalBanner;
use App\Models\ReviewImage;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class MediaStorageService
{
    /**
     * @var array<string, array{dir: string, max_w: int, max_h: int, quality: int, allow_svg?: bool}>
     */
    public const PROFILES = [
        'category' => ['dir' => 'categories', 'max_w' => 1000, 'max_h' => 1000, 'quality' => 82],
        'subcategory' => ['dir' => 'subcategories', 'max_w' => 1000, 'max_h' => 1000, 'quality' => 82],
        'service' => ['dir' => 'services', 'max_w' => 1200, 'max_h' => 1200, 'quality' => 84],
        'banner' => ['dir' => 'banners', 'max_w' => 1920, 'max_h' => 1080, 'quality' => 84],
        'homepage' => ['dir' => 'homepage', 'max_w' => 1920, 'max_h' => 1080, 'quality' => 84],
        'portfolio' => ['dir' => 'portfolio', 'max_w' => 1200, 'max_h' => 1200, 'quality' => 82],
        'review' => ['dir' => 'reviews', 'max_w' => 1200, 'max_h' => 1200, 'quality' => 82],
        'profile' => ['dir' => 'profiles', 'max_w' => 600, 'max_h' => 600, 'quality' => 82, 'allow_svg' => true],
        'media' => ['dir' => 'homepage', 'max_w' => 1600, 'max_h' => 1600, 'quality' => 84],
    ];

    private const RASTER_MIME = ['image/jpeg', 'image/png', 'image/webp'];

    public function publicDisk(): string
    {
        return (string) config('filesystems.public_disk', 'public');
    }

    public function privateDisk(): string
    {
        return (string) config('filesystems.private_disk', 'local');
    }

    /**
     * Validate, auto-orient, resize, and WebP-compress an uploaded image onto public storage.
     *
     * @return array{path: string, mime: string, size: int, disk: string}
     */
    public function storeOptimizedImage(UploadedFile $file, string $profile = 'service', ?string $customDir = null): array
    {
        $spec = self::PROFILES[$profile] ?? self::PROFILES['service'];
        $dir = trim((string) ($customDir ?? $spec['dir']), '/');
        $disk = $this->publicDisk();

        $mime = strtolower((string) ($file->getMimeType() ?? ''));
        $allowSvg = (bool) ($spec['allow_svg'] ?? false);

        if ($allowSvg && $mime === 'image/svg+xml') {
            $svgName = Str::uuid()->toString().'.svg';
            $stored = Storage::disk($disk)->putFileAs($dir, $file, $svgName);
            if ($stored === false) {
                throw ValidationException::withMessages(['image' => 'Failed to store SVG image.']);
            }

            return [
                'path' => $stored,
                'mime' => 'image/svg+xml',
                'size' => (int) ($file->getSize() ?? 0),
                'disk' => $disk,
            ];
        }

        if (! in_array($mime, self::RASTER_MIME, true)) {
            throw ValidationException::withMessages(['image' => 'Only JPG, PNG, and WEBP images are allowed.']);
        }

        $encoded = $this->compressToBinary($file, $mime, $spec['max_w'], $spec['max_h'], $spec['quality']);
        $relativePath = "{$dir}/".Str::uuid()->toString().'.'.$encoded['ext'];

        if (! Storage::disk($disk)->put($relativePath, $encoded['binary'])) {
            throw ValidationException::withMessages(['image' => 'Failed to store optimized image.']);
        }

        return [
            'path' => $relativePath,
            'mime' => $encoded['mime'],
            'size' => strlen($encoded['binary']),
            'disk' => $disk,
        ];
    }

    /**
     * Store an unchanged original file on the private disk.
     */
    public function storePrivateOriginal(UploadedFile $file, string $directory): string
    {
        $disk = $this->privateDisk();
        $ext = strtolower($file->getClientOriginalExtension() ?: 'bin');
        $filename = Str::uuid()->toString().'.'.$ext;
        $stored = Storage::disk($disk)->putFileAs(trim($directory, '/'), $file, $filename);

        if ($stored === false) {
            throw ValidationException::withMessages(['documentFile' => 'Failed to store private document securely.']);
        }

        return $stored;
    }

    /**
     * Generate an optimized private WebP preview copy for Admin KYC viewing without modifying the original.
     */
    public function storePrivatePreview(UploadedFile $file, string $directory, int $maxWidth = 1400, int $maxHeight = 1400): ?string
    {
        $mime = strtolower((string) ($file->getMimeType() ?? ''));
        if (! in_array($mime, self::RASTER_MIME, true)) {
            return null;
        }

        try {
            $encoded = $this->compressToBinary($file, $mime, $maxWidth, $maxHeight, 88);
            $previewPath = trim($directory, '/').'/'.Str::uuid()->toString().'.'.$encoded['ext'];
            if (Storage::disk($this->privateDisk())->put($previewPath, $encoded['binary'])) {
                return $previewPath;
            }
        } catch (\Throwable) {
            return null;
        }

        return null;
    }

    /**
     * Resolve a public URL dynamically from relative paths or legacy URLs, with missing-file fallback.
     */
    public function publicUrl(?string $path, ?string $fallback = null, ?string $disk = null): ?string
    {
        $trimmed = trim((string) ($path ?? ''));
        if ($trimmed === '') {
            return $fallback;
        }

        // Normalize legacy hardcoded localhost/127.0.0.1 storage URLs to relative storage paths
        if (preg_match('#^https?://(?:localhost|127\.0\.0\.1)(?::\d+)?/(storage/.+)$#i', $trimmed, $m) === 1) {
            $trimmed = substr($m[1], strlen('storage/'));
        } elseif (str_starts_with($trimmed, 'http://') || str_starts_with($trimmed, 'https://')) {
            return $trimmed;
        }

        // Bundled static public/images/... assets
        if (str_starts_with($trimmed, 'images/')) {
            return file_exists(public_path($trimmed)) ? asset($trimmed) : $fallback;
        }

        $targetDisk = $disk ?: $this->publicDisk();
        if (! Storage::disk($targetDisk)->exists($trimmed)) {
            return $fallback;
        }

        $driver = (string) config("filesystems.disks.{$targetDisk}.driver", 'local');
        if ($driver === 'local') {
            return '/storage/'.ltrim($trimmed, '/');
        }

        return Storage::disk($targetDisk)->url($trimmed);
    }

    /**
     * Delete a stored file only when no other database record references it.
     */
    public function deleteIfUnreferenced(?string $path, ?string $disk = null): bool
    {
        $trimmed = trim((string) ($path ?? ''));
        if ($trimmed === '' || str_starts_with($trimmed, 'images/') || str_starts_with($trimmed, 'http')) {
            return false;
        }

        if ($this->isPathReferenced($trimmed)) {
            return false;
        }

        $targetDisk = $disk ?: $this->publicDisk();
        if (Storage::disk($targetDisk)->exists($trimmed)) {
            return Storage::disk($targetDisk)->delete($trimmed);
        }

        return false;
    }

    private function isPathReferenced(string $path): bool
    {
        if (ServiceCategory::query()->where('icon_path', $path)->exists()) {
            return true;
        }
        if (Service::query()->where('image_path', $path)->exists()) {
            return true;
        }
        if (PromotionalBanner::query()->where('image_path', $path)->orWhere('mobile_image_path', $path)->exists()) {
            return true;
        }
        if (CmsMediaAsset::query()->where('file_path', $path)->exists()) {
            return true;
        }
        if (CmsPage::query()->where('featured_image_path', $path)->orWhere('og_image_path', $path)->exists()) {
            return true;
        }
        if (CmsHomepageSection::query()->where('image_path', $path)->exists()) {
            return true;
        }
        if (SystemSetting::query()->where('group', 'website')->where('value', $path)->exists()) {
            return true;
        }
        if (User::query()->where('avatar_path', $path)->exists()) {
            return true;
        }
        if (Schema::hasTable('review_images') && ReviewImage::query()->where('image_path', $path)->exists()) {
            return true;
        }

        return false;
    }

    /**
     * @return array{binary: string, ext: string, mime: string}
     */
    private function compressToBinary(UploadedFile $file, string $mime, int $maxW, int $maxH, int $quality): array
    {
        $raw = @file_get_contents($file->getRealPath());
        if ($raw === false || $raw === '') {
            throw ValidationException::withMessages(['image' => 'Uploaded image file could not be read.']);
        }

        $src = @imagecreatefromstring($raw);
        if (! $src) {
            throw ValidationException::withMessages(['image' => 'Invalid or corrupted image file.']);
        }

        try {
            if ($mime === 'image/jpeg' && function_exists('exif_read_data')) {
                $exif = @exif_read_data($file->getRealPath());
                $orientation = (int) ($exif['Orientation'] ?? 1);
                $src = match ($orientation) {
                    3 => imagerotate($src, 180, 0) ?: $src,
                    6 => imagerotate($src, -90, 0) ?: $src,
                    8 => imagerotate($src, 90, 0) ?: $src,
                    default => $src,
                };
            }

            $srcW = imagesx($src);
            $srcH = imagesy($src);

            if ($srcW <= 0 || $srcH <= 0) {
                throw ValidationException::withMessages(['image' => 'Invalid image dimensions.']);
            }

            $scale = min(1.0, $maxW / $srcW, $maxH / $srcH);
            $destW = max(1, (int) round($srcW * $scale));
            $destH = max(1, (int) round($srcH * $scale));

            $dest = imagecreatetruecolor($destW, $destH);
            imagealphablending($dest, false);
            imagesavealpha($dest, true);
            $transparent = imagecolorallocatealpha($dest, 0, 0, 0, 127);
            imagefilledrectangle($dest, 0, 0, $destW, $destH, $transparent);
            imagecopyresampled($dest, $src, 0, 0, 0, 0, $destW, $destH, $srcW, $srcH);

            ob_start();
            if (function_exists('imagewebp')) {
                imagewebp($dest, null, $quality);
                $binary = (string) ob_get_clean();
                $ext = 'webp';
                $outMime = 'image/webp';
            } else {
                imagejpeg($dest, null, $quality);
                $binary = (string) ob_get_clean();
                $ext = 'jpg';
                $outMime = 'image/jpeg';
            }

            imagedestroy($dest);

            if ($binary === '') {
                throw ValidationException::withMessages(['image' => 'Image compression produced empty output.']);
            }

            return ['binary' => $binary, 'ext' => $ext, 'mime' => $outMime];
        } finally {
            imagedestroy($src);
        }
    }
}
