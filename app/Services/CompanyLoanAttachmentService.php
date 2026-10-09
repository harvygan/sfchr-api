<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\CompanyLoanRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

final class CompanyLoanAttachmentService
{
    private const DISK = 'local';
    private const DIRECTORY = 'private/company-loans';

    public function validationRules(): array
    {
        return ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'];
    }

    public function store(CompanyLoanRequest $loan, UploadedFile $file): array
    {
        $realPath = $file->getRealPath();
        if (! is_string($realPath) || ! is_file($realPath)) throw new RuntimeException('The Company Loan letter could not be read.');
        $checksum = hash_file('sha256', $realPath);
        if (! is_string($checksum) || $checksum === '') throw new RuntimeException('The Company Loan letter checksum could not be generated.');
        $extension = strtolower((string) ($file->guessExtension() ?: $file->getClientOriginalExtension()));
        if ($extension === '') throw new RuntimeException('The Company Loan letter type could not be determined.');
        $path = $file->storeAs(self::DIRECTORY.'/'.(int) $loan->id, $checksum.'.'.$extension, self::DISK);
        if (! is_string($path) || $path === '') throw new RuntimeException('The Company Loan letter could not be stored.');

        return [
            'path' => $path,
            'original_name' => $file->getClientOriginalName(),
            'mime_type' => $file->getMimeType() ?: 'application/octet-stream',
            'size_bytes' => (int) ($file->getSize() ?: 0),
            'checksum_sha256' => $checksum,
        ];
    }

    public function download(CompanyLoanRequest $loan, bool $inline = false)
    {
        $path = $loan->company_loan_letter_path;
        abort_unless(filled($path) && Storage::disk(self::DISK)->exists($path), 404);
        $name = basename(str_replace('\\', '/', (string) $loan->company_loan_letter_original_name));
        $name = preg_replace('/[\x00-\x1F\x7F]/u', '_', $name) ?: 'company-loan-letter';
        return $inline ? Storage::disk(self::DISK)->response($path, $name) : Storage::disk(self::DISK)->download($path, $name);
    }

    public function delete(?string $path): void
    {
        if (filled($path)) Storage::disk(self::DISK)->delete($path);
    }
}
