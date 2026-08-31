<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\GovernmentLoan;
use App\Models\GovernmentLoanAttachment;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

final class GovernmentLoanAttachmentService
{
    public function store(GovernmentLoan $loan, UploadedFile $file, string $category, ?int $userId): GovernmentLoanAttachment
    {
        if (! in_array($category, GovernmentLoanAttachment::CATEGORIES, true)) {
            throw new \InvalidArgumentException('Invalid Government Loan attachment category.');
        }
        $checksum = hash_file('sha256', $file->getRealPath());
        $path = $file->storeAs('private/government-loans/'.$loan->id, $checksum.'.'.$file->guessExtension(), 'local');

        return $loan->attachments()->create([
            'category' => $category, 'storage_path' => $path, 'original_filename' => $file->getClientOriginalName(),
            'mime_type' => $file->getMimeType() ?: 'application/octet-stream', 'size_bytes' => $file->getSize(),
            'checksum_sha256' => $checksum, 'uploaded_by_user_id' => $userId,
        ]);
    }

    public function download(GovernmentLoanAttachment $attachment)
    {
        abort_unless(Storage::disk('local')->exists($attachment->storage_path), 404);
        return Storage::disk('local')->download($attachment->storage_path, $attachment->original_filename);
    }
}
