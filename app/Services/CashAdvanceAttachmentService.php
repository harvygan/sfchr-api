<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\CashAdvance;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

final class CashAdvanceAttachmentService
{
    public const DISK = 'local';
    public const DIRECTORY = 'private/cash-advances';
    public const MAX_KILOBYTES = 10240;

    /** @return array<int, string> */
    public function validationRules(): array
    {
        return ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:'.self::MAX_KILOBYTES];
    }

    /** @return array{path: string, original_name: string, mime_type: string, size_bytes: int, checksum_sha256: string} */
    public function store(CashAdvance $cashAdvance, UploadedFile $file): array
    {
        $realPath = $file->getRealPath();
        if (! is_string($realPath) || ! is_file($realPath)) {
            throw new RuntimeException('The Cash Advance letter could not be read.');
        }

        $checksum = hash_file('sha256', $realPath);
        if (! is_string($checksum) || $checksum === '') {
            throw new RuntimeException('The Cash Advance letter checksum could not be generated.');
        }

        $extension = strtolower((string) ($file->guessExtension() ?: $file->getClientOriginalExtension()));
        if ($extension === '') {
            throw new RuntimeException('The Cash Advance letter file type could not be determined.');
        }

        $path = $file->storeAs(
            self::DIRECTORY.'/'.(int) $cashAdvance->getKey(),
            $checksum.'.'.$extension,
            self::DISK,
        );

        if (! is_string($path) || $path === '') {
            throw new RuntimeException('The Cash Advance letter could not be stored.');
        }

        return [
            'path' => $path,
            'original_name' => $file->getClientOriginalName(),
            'mime_type' => $file->getMimeType() ?: 'application/octet-stream',
            'size_bytes' => (int) ($file->getSize() ?: 0),
            'checksum_sha256' => $checksum,
        ];
    }

    public function delete(?string $path): void
    {
        if (filled($path)) {
            Storage::disk(self::DISK)->delete($path);
        }
    }

    public function download(CashAdvance $cashAdvance, bool $inline = false)
    {
        $path = $cashAdvance->cash_advance_letter_path;
        abort_unless(filled($path) && Storage::disk(self::DISK)->exists($path), 404);

        $downloadName = $this->safeDownloadName($cashAdvance->cash_advance_letter_original_name);

        return $inline
            ? Storage::disk(self::DISK)->response($path, $downloadName)
            : Storage::disk(self::DISK)->download($path, $downloadName);
    }

    private function safeDownloadName(?string $originalName): string
    {
        $name = basename(str_replace('\\', '/', (string) $originalName));
        $name = preg_replace('/[\x00-\x1F\x7F]/u', '_', $name) ?: '';

        return $name !== '' ? $name : 'cash-advance-letter';
    }
}
