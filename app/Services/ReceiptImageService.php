<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\ImageManager;

/**
 * Receipt photos (spec sections 3, 5, 10):
 * - compressed on the server to at most 1600 px wide, saved as JPEG (re-encoding also strips EXIF/GPS data)
 * - stored on the private "local" disk (storage/app/private), never in the public folder
 * - served only through TransactionController::receipt after a permission check
 */
class ReceiptImageService
{
    public const DISK = 'local';

    public const MAX_WIDTH = 1600;

    public const QUALITY = 80;

    public function store(UploadedFile $file): string
    {
        $image = (new ImageManager(new Driver))->read($file->getRealPath());
        $image->orient();                       // respect the phone's rotation flag
        $image->scaleDown(width: self::MAX_WIDTH);

        $path = 'receipts/'.now()->format('Y/m').'/'.Str::uuid().'.jpg';
        Storage::disk(self::DISK)->put($path, (string) $image->toJpeg(self::QUALITY));

        return $path;
    }

    public function delete(?string $path): void
    {
        if ($path) {
            Storage::disk(self::DISK)->delete($path);
        }
    }
}
