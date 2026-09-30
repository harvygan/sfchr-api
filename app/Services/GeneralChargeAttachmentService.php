<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\EmployeeChargeAuthorizationAttachment;
use App\Models\EmployeeChargeAuthorizationRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

final class GeneralChargeAttachmentService
{
    public const DISK = 'local';
    public const DIRECTORY = 'private/account-charges';
    public const MAX_KILOBYTES = 10240;

    /** @return array<int, string> */
    public function validationRules(): array
    {
        return ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:'.self::MAX_KILOBYTES];
    }

    public function store(EmployeeChargeAuthorizationRequest $request, UploadedFile $file, ?int $userId): EmployeeChargeAuthorizationAttachment
    {
        $realPath = $file->getRealPath();
        if (! is_string($realPath) || ! is_file($realPath)) {
            throw new RuntimeException('The Account Charge supporting document could not be read.');
        }

        $checksum = hash_file('sha256', $realPath);
        if (! is_string($checksum) || $checksum === '') {
            throw new RuntimeException('The Account Charge supporting document checksum could not be generated.');
        }

        $extension = strtolower((string) ($file->guessExtension() ?: $file->getClientOriginalExtension()));
        if ($extension === '') {
            throw new RuntimeException('The Account Charge supporting document file type could not be determined.');
        }

        $path = self::DIRECTORY.'/'.(int) $request->getKey().'/'.$checksum.'.'.$extension;
        $alreadyStored = Storage::disk(self::DISK)->exists($path);
        if (! $alreadyStored && ! Storage::disk(self::DISK)->putFileAs(dirname($path), $file, basename($path))) {
            throw new RuntimeException('The Account Charge supporting document could not be stored.');
        }

        try {
            return $request->supportingDocument()->create([
                'storage_path' => $path,
                'original_filename' => $file->getClientOriginalName(),
                'mime_type' => $file->getMimeType() ?: 'application/octet-stream',
                'size_bytes' => (int) ($file->getSize() ?: 0),
                'checksum_sha256' => $checksum,
                'uploaded_by_user_id' => $userId,
            ]);
        } catch (Throwable $exception) {
            if (! $alreadyStored) {
                Storage::disk(self::DISK)->delete($path);
            }
            throw $exception;
        }
    }

    public function deletePath(?string $path): void
    {
        if (filled($path)) {
            Storage::disk(self::DISK)->delete($path);
        }
    }

    public function download(EmployeeChargeAuthorizationAttachment $attachment)
    {
        abort_unless(Storage::disk(self::DISK)->exists($attachment->storage_path), 404);

        return Storage::disk(self::DISK)->download(
            $attachment->storage_path,
            $this->safeDownloadName($attachment->original_filename),
        );
    }

    private function safeDownloadName(?string $originalName): string
    {
        $name = basename(str_replace('\\', '/', (string) $originalName));
        $name = preg_replace('/[\x00-\x1F\x7F]/u', '_', $name) ?: '';

        return $name !== '' ? $name : 'account-charge-supporting-document';
    }
}
