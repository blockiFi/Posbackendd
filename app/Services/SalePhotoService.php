<?php

namespace App\Services;

use App\Models\Sale;
use App\Models\SalePhoto;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Keeps the meter photo a sale was read from, on the public disk, linked by sale_id.
 * A photo that can't be stored never undoes the sale: failures are logged and skipped.
 */
class SalePhotoService
{
    private const DIR = 'sale-photos';

    public function storeUpload(Sale $sale, UploadedFile $file, string $kind, ?int $userId, string $source = 'web'): ?SalePhoto
    {
        try {
            $path = $file->store($this->dirFor($sale), 'public');
            if (! $path) {
                return null;
            }

            return $this->record($sale, $path, $kind, $userId, $source);
        } catch (\Throwable $e) {
            Log::warning('Could not store sale photo', ['sale_id' => $sale->id, 'error' => $e->getMessage()]);

            return null;
        }
    }

    /** Move a local file (e.g. a downloaded WhatsApp image) into storage and link it. */
    public function storeLocalFile(Sale $sale, string $localPath, string $kind, ?int $userId, string $source = 'whatsapp'): ?SalePhoto
    {
        try {
            if (! is_file($localPath)) {
                return null;
            }
            $ext = strtolower(pathinfo($localPath, PATHINFO_EXTENSION)) ?: 'jpg';
            $path = $this->dirFor($sale).'/'.Str::random(40).'.'.$ext;
            $stream = fopen($localPath, 'r');
            Storage::disk('public')->put($path, $stream);
            if (is_resource($stream)) {
                fclose($stream);
            }
            @unlink($localPath);

            return $this->record($sale, $path, $kind, $userId, $source);
        } catch (\Throwable $e) {
            Log::warning('Could not store sale photo', ['sale_id' => $sale->id, 'error' => $e->getMessage()]);

            return null;
        }
    }

    public function deleteForSale(Sale|int|string $sale): void
    {
        $saleId = $sale instanceof Sale ? $sale->id : $sale;
        foreach (SalePhoto::where('sale_id', $saleId)->get() as $photo) {
            if ($photo->image_path) {
                Storage::disk('public')->delete($photo->image_path);
            }
            $photo->delete();
        }
    }

    private function dirFor(Sale $sale): string
    {
        return self::DIR.'/'.$sale->business_id;
    }

    private function record(Sale $sale, string $path, string $kind, ?int $userId, string $source): SalePhoto
    {
        return SalePhoto::create([
            'sale_id' => $sale->id,
            'kind' => $kind === SalePhoto::KIND_OPENING ? SalePhoto::KIND_OPENING : SalePhoto::KIND_CLOSING,
            'image_path' => $path,
            'source' => $source,
            'uploaded_by' => $userId,
        ]);
    }
}
