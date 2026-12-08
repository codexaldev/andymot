<?php

declare(strict_types=1);

namespace App\Services\Workshop;

use App\Exceptions\ServiceOrderConflictException;
use App\Exceptions\ServiceOrderException;
use App\Models\ServiceOrder;
use App\Models\ServiceOrderInspection;
use App\Models\ServiceOrderInspectionPhoto;
use App\Models\User;
use App\Services\AuditLogger;
use finfo;
use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Validates binary image signatures, re-encodes fresh JPEG pixels with GD (stripping EXIF/payloads),
 * and persists up to 4 reception photos strictly on the private local disk (R-TECH-02 / CA-06-02).
 */
final readonly class ServiceOrderPhotoService
{
    /** @var list<string> */
    private const array ALLOWED_MIMES = [
        'image/jpeg',
        'image/png',
        'image/webp',
    ];

    public function __construct(
        private AuditLogger $auditLogger,
    ) {}

    /**
     * Stores multiple uploaded photos inside an already-open transaction during reception.
     *
     * @param  list<UploadedFile>  $files
     * @param  array<int, string|null>  $captions
     * @return list<ServiceOrderInspectionPhoto>
     */
    public function storeManyWithinTransaction(
        User $actor,
        ServiceOrder $serviceOrder,
        ServiceOrderInspection $inspection,
        array $files,
        array $captions = [],
    ): array {
        if ($files === []) {
            return [];
        }

        $maxCount = $this->maxCount();
        $existingCount = ServiceOrderInspectionPhoto::query()
            ->withoutBranchScope()
            ->where('service_order_id', $serviceOrder->id)
            ->count();

        if (($existingCount + count($files)) > $maxCount) {
            throw ValidationException::withMessages([
                'photos' => ServiceOrderException::photoLimitExceeded($maxCount)->getMessage(),
            ]);
        }

        $storedPaths = [];
        $created = [];
        $disk = $this->diskName();

        try {
            foreach ($files as $index => $file) {
                $fieldKey = 'photos.'.$index;
                $encoded = $this->validateAndReencode($file, $fieldKey);
                $sortOrder = $existingCount + $index + 1;
                $path = $this->buildPrivatePath($serviceOrder->branch_id, $serviceOrder->id);

                Storage::disk($disk)->put($path, $encoded['bytes']);
                $storedPaths[] = $path;

                $caption = $captions[$index] ?? null;
                $cleanCaption = is_string($caption) && trim($caption) !== '' ? trim($caption) : null;

                $created[] = ServiceOrderInspectionPhoto::query()->create([
                    'branch_id' => $serviceOrder->branch_id,
                    'service_order_id' => $serviceOrder->id,
                    'inspection_id' => $inspection->id,
                    'disk' => $disk,
                    'path' => $path,
                    'mime_type' => 'image/jpeg',
                    'size_bytes' => $encoded['size_bytes'],
                    'width' => $encoded['width'],
                    'height' => $encoded['height'],
                    'caption' => $cleanCaption,
                    'sort_order' => $sortOrder,
                    'uploaded_by' => $actor->id,
                ]);
            }
        } catch (Throwable $exception) {
            foreach ($storedPaths as $orphanPath) {
                Storage::disk($disk)->delete($orphanPath);
            }

            throw $exception;
        }

        $this->auditLogger->log(
            logName: 'service_orders',
            event: 'service_order_photos_uploaded',
            description: sprintf('Se adjuntaron %d foto(s) re-codificadas a la orden %s.', count($created), $serviceOrder->order_code),
            subject: $serviceOrder,
            causer: $actor,
            properties: [
                'order_code' => $serviceOrder->order_code,
                'count' => count($created),
                'total_bytes' => array_sum(array_map(static fn (ServiceOrderInspectionPhoto $p): int => $p->size_bytes, $created)),
            ],
            branchId: $serviceOrder->branch_id,
        );

        return $created;
    }

    /**
     * Uploads one additional photo to an existing open service order with optimistic lock verification.
     */
    public function addPhoto(
        User $actor,
        ServiceOrder $serviceOrder,
        UploadedFile $file,
        int $expectedLockVersion,
        ?string $caption = null,
    ): ServiceOrderInspectionPhoto {
        $encoded = $this->validateAndReencode($file, 'photo');
        $disk = $this->diskName();
        $maxCount = $this->maxCount();

        $path = $this->buildPrivatePath($serviceOrder->branch_id, $serviceOrder->id);
        $fileWritten = false;

        try {
            return DB::transaction(function () use (
                $actor,
                $serviceOrder,
                $expectedLockVersion,
                $caption,
                $encoded,
                $disk,
                $maxCount,
                $path,
                &$fileWritten,
            ): ServiceOrderInspectionPhoto {
                $locked = ServiceOrder::query()
                    ->withoutBranchScope()
                    ->whereKey($serviceOrder->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $locked->assertSameBranch($serviceOrder->branch_id);

                if ($locked->lock_version !== $expectedLockVersion) {
                    throw ServiceOrderConflictException::staleVersion($expectedLockVersion, $locked->lock_version);
                }

                if ($locked->status->isTerminal()) {
                    throw ValidationException::withMessages([
                        'photo' => ServiceOrderException::terminalOrderCannotBeEdited($locked->status)->getMessage(),
                    ]);
                }

                $inspection = ServiceOrderInspection::query()
                    ->withoutBranchScope()
                    ->where('service_order_id', $locked->id)
                    ->first();

                if (! $inspection instanceof ServiceOrderInspection) {
                    $inspection = ServiceOrderInspection::query()->create([
                        'branch_id' => $locked->branch_id,
                        'service_order_id' => $locked->id,
                        'inspected_by' => $actor->id,
                        'inspected_at' => now(),
                    ]);
                }

                $existingCount = ServiceOrderInspectionPhoto::query()
                    ->withoutBranchScope()
                    ->where('service_order_id', $locked->id)
                    ->count();

                if ($existingCount >= $maxCount) {
                    throw ValidationException::withMessages([
                        'photo' => ServiceOrderException::photoLimitExceeded($maxCount)->getMessage(),
                    ]);
                }

                Storage::disk($disk)->put($path, $encoded['bytes']);
                $fileWritten = true;

                $cleanCaption = is_string($caption) && trim($caption) !== '' ? trim($caption) : null;

                $photo = ServiceOrderInspectionPhoto::query()->create([
                    'branch_id' => $locked->branch_id,
                    'service_order_id' => $locked->id,
                    'inspection_id' => $inspection->id,
                    'disk' => $disk,
                    'path' => $path,
                    'mime_type' => 'image/jpeg',
                    'size_bytes' => $encoded['size_bytes'],
                    'width' => $encoded['width'],
                    'height' => $encoded['height'],
                    'caption' => $cleanCaption,
                    'sort_order' => $existingCount + 1,
                    'uploaded_by' => $actor->id,
                ]);

                $locked->lock_version = $locked->lock_version + 1;
                $locked->save();

                $this->auditLogger->log(
                    logName: 'service_orders',
                    event: 'service_order_photos_uploaded',
                    description: "Fotografía adjuntada a la orden {$locked->order_code}.",
                    subject: $locked,
                    causer: $actor,
                    properties: [
                        'order_code' => $locked->order_code,
                        'photo_id' => $photo->id,
                        'size_bytes' => $photo->size_bytes,
                    ],
                    branchId: $locked->branch_id,
                );

                return $photo;
            });
        } catch (Throwable $exception) {
            if ($fileWritten) {
                Storage::disk($disk)->delete($path);
            }

            throw $exception;
        }
    }

    public function deletePhoto(
        User $actor,
        ServiceOrder $serviceOrder,
        ServiceOrderInspectionPhoto $photo,
        int $expectedLockVersion,
    ): ServiceOrder {
        $disk = $photo->disk;
        $path = $photo->path;

        $updatedOrder = DB::transaction(function () use ($actor, $serviceOrder, $photo, $expectedLockVersion): ServiceOrder {
            $locked = ServiceOrder::query()
                ->withoutBranchScope()
                ->whereKey($serviceOrder->id)
                ->lockForUpdate()
                ->firstOrFail();

            $locked->assertSameBranch($serviceOrder->branch_id);

            if ($locked->lock_version !== $expectedLockVersion) {
                throw ServiceOrderConflictException::staleVersion($expectedLockVersion, $locked->lock_version);
            }

            if ($locked->status->isTerminal()) {
                throw ValidationException::withMessages([
                    'photo' => ServiceOrderException::terminalOrderCannotBeEdited($locked->status)->getMessage(),
                ]);
            }

            $lockedPhoto = ServiceOrderInspectionPhoto::query()
                ->withoutBranchScope()
                ->whereKey($photo->id)
                ->where('service_order_id', $locked->id)
                ->where('branch_id', $locked->branch_id)
                ->firstOrFail();

            $photoId = $lockedPhoto->id;
            $lockedPhoto->delete();

            // Compact sort_order sequentially (1..N) after deletion.
            $remaining = ServiceOrderInspectionPhoto::query()
                ->withoutBranchScope()
                ->where('service_order_id', $locked->id)
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get();

            foreach ($remaining as $index => $item) {
                $item->sort_order = $index + 1;
                $item->save();
            }

            $locked->lock_version = $locked->lock_version + 1;
            $locked->save();

            $this->auditLogger->log(
                logName: 'service_orders',
                event: 'service_order_photo_deleted',
                description: "Fotografía #{$photoId} eliminada de la orden {$locked->order_code}.",
                subject: $locked,
                causer: $actor,
                properties: [
                    'order_code' => $locked->order_code,
                    'photo_id' => $photoId,
                ],
                branchId: $locked->branch_id,
            );

            return $locked->refresh();
        });

        Storage::disk($disk)->delete($path);

        return $updatedOrder;
    }

    /**
     * Validates binary magic bytes (rejecting spoofed MIME types) and re-encodes fresh JPEG pixels with GD.
     *
     * @return array{bytes: string, size_bytes: int, width: int, height: int}
     */
    private function validateAndReencode(UploadedFile $file, string $errorKey): array
    {
        $realPath = $file->getRealPath();

        if ($realPath === false || ! is_file($realPath)) {
            throw ValidationException::withMessages([
                $errorKey => 'No se pudo leer el archivo fotográfico enviado.',
            ]);
        }

        $rawBytes = file_get_contents($realPath);

        if ($rawBytes === false || $rawBytes === '') {
            throw ValidationException::withMessages([
                $errorKey => 'El archivo fotográfico está vacío o no pudo leerse.',
            ]);
        }

        $maxBytes = $this->maxKb() * 1024;
        if (strlen($rawBytes) > $maxBytes) {
            throw ValidationException::withMessages([
                $errorKey => "Cada fotografía debe pesar como máximo {$this->maxKb()} KB.",
            ]);
        }

        // Strict binary inspection independent of file extension or HTTP Content-Type (CA-06-02).
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $detectedMime = $finfo->buffer($rawBytes);

        if (! is_string($detectedMime) || ! in_array($detectedMime, self::ALLOWED_MIMES, true)) {
            throw ValidationException::withMessages([
                $errorKey => 'El archivo enviado tiene un formato o tipo MIME inválido o falsificado. Solo se permiten imágenes JPEG, PNG o WebP reales.',
            ]);
        }

        $imageInfo = @getimagesizefromstring($rawBytes);

        if (! is_array($imageInfo) || ! in_array($imageInfo['mime'], self::ALLOWED_MIMES, true)) {
            throw ValidationException::withMessages([
                $errorKey => 'El contenido binario no corresponde a una imagen válida.',
            ]);
        }

        $source = @imagecreatefromstring($rawBytes);

        if (! $source instanceof GdImage) {
            throw ValidationException::withMessages([
                $errorKey => 'No se pudo decodificar la imagen seleccionada; el archivo podría estar dañado.',
            ]);
        }

        if ($detectedMime === 'image/jpeg') {
            $source = $this->applyExifOrientation($source, $realPath);
        }

        $srcWidth = imagesx($source);
        $srcHeight = imagesy($source);

        $maxDimension = $this->maxDimension();
        $targetWidth = $srcWidth;
        $targetHeight = $srcHeight;

        if ($srcWidth > $maxDimension || $srcHeight > $maxDimension) {
            if ($srcWidth >= $srcHeight) {
                $targetWidth = $maxDimension;
                $targetHeight = max(1, intdiv($srcHeight * $maxDimension, $srcWidth));
            } else {
                $targetHeight = $maxDimension;
                $targetWidth = max(1, intdiv($srcWidth * $maxDimension, $srcHeight));
            }
        }

        $safeWidth = max(1, $targetWidth);
        $safeHeight = max(1, $targetHeight);

        $canvas = imagecreatetruecolor($safeWidth, $safeHeight);

        if (! $canvas instanceof GdImage) {
            imagedestroy($source);

            throw ValidationException::withMessages([
                $errorKey => 'No se pudo inicializar el lienzo de re-codificación en el servidor.',
            ]);
        }

        // Fill opaque white background so transparent PNG/WebP images re-encode cleanly to JPEG.
        $white = imagecolorallocate($canvas, 255, 255, 255);
        if ($white !== false) {
            imagefilledrectangle($canvas, 0, 0, $targetWidth, $targetHeight, $white);
        }

        imagecopyresampled(
            $canvas,
            $source,
            0,
            0,
            0,
            0,
            $targetWidth,
            $targetHeight,
            $srcWidth,
            $srcHeight,
        );

        imagedestroy($source);

        $quality = $this->jpegQuality();
        $jpegBytes = $this->encodeJpegWithCap($canvas, $quality, $maxBytes);
        imagedestroy($canvas);

        if ($jpegBytes === null || $jpegBytes === '') {
            throw ValidationException::withMessages([
                $errorKey => 'No se pudo re-codificar la fotografía en el servidor.',
            ]);
        }

        return [
            'bytes' => $jpegBytes,
            'size_bytes' => strlen($jpegBytes),
            'width' => $targetWidth,
            'height' => $targetHeight,
        ];
    }

    private function applyExifOrientation(GdImage $image, string $realPath): GdImage
    {
        if (! function_exists('exif_read_data')) {
            return $image;
        }

        $exif = @exif_read_data($realPath);
        if (! is_array($exif) || ! isset($exif['Orientation']) || ! is_numeric($exif['Orientation'])) {
            return $image;
        }

        $orientation = (int) $exif['Orientation'];
        $angle = match ($orientation) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };

        if ($angle === 0) {
            return $image;
        }

        $rotated = imagerotate($image, $angle, 0);
        if ($rotated instanceof GdImage) {
            imagedestroy($image);

            return $rotated;
        }

        return $image;
    }

    private function encodeJpegWithCap(GdImage $canvas, int $initialQuality, int $maxBytes): ?string
    {
        $qualities = array_values(array_unique([$initialQuality, 70, 58, 45]));

        foreach ($qualities as $quality) {
            ob_start();
            imagejpeg($canvas, null, max(35, min(92, $quality)));
            $bytes = ob_get_clean();

            if (is_string($bytes) && $bytes !== '' && strlen($bytes) <= $maxBytes) {
                return $bytes;
            }
        }

        ob_start();
        imagejpeg($canvas, null, 40);
        $fallback = ob_get_clean();

        return is_string($fallback) && $fallback !== '' ? $fallback : null;
    }

    private function buildPrivatePath(int $branchId, int $serviceOrderId): string
    {
        return sprintf('branch-%d/service-orders/%d/%s.jpg', $branchId, $serviceOrderId, Str::uuid()->toString());
    }

    private function diskName(): string
    {
        return (string) config('codexal.inspection_photos.disk', 'local');
    }

    private function maxCount(): int
    {
        return max(1, (int) config('codexal.inspection_photos.max_count', 4));
    }

    private function maxKb(): int
    {
        return max(50, (int) config('codexal.inspection_photos.max_kb', 300));
    }

    private function maxDimension(): int
    {
        return max(320, (int) config('codexal.inspection_photos.max_dimension', 1280));
    }

    private function jpegQuality(): int
    {
        return max(40, min(92, (int) config('codexal.inspection_photos.jpeg_quality', 80)));
    }
}
