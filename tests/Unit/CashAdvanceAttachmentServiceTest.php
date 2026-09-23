<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\CashAdvance;
use App\Services\CashAdvanceAttachmentService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

final class CashAdvanceAttachmentServiceTest extends TestCase
{
    public function test_missing_letter_is_rejected_by_the_server_rule(): void
    {
        $validator = Validator::make([], [
            'cash_advance_letter' => app(CashAdvanceAttachmentService::class)->validationRules(),
        ]);

        self::assertTrue($validator->fails());
        self::assertArrayHasKey('cash_advance_letter', $validator->errors()->toArray());
    }

    public function test_supported_letter_formats_are_accepted(): void
    {
        $service = app(CashAdvanceAttachmentService::class);

        foreach ([
            ['letter.pdf', 'application/pdf'],
            ['letter.jpg', 'image/jpeg'],
            ['letter.jpeg', 'image/jpeg'],
            ['letter.png', 'image/png'],
        ] as [$name, $mime]) {
            $validator = Validator::make([
                'cash_advance_letter' => UploadedFile::fake()->create($name, 10, $mime),
            ], [
                'cash_advance_letter' => $service->validationRules(),
            ]);

            self::assertFalse($validator->fails(), $name.' should be accepted.');
        }
    }

    public function test_unsupported_and_oversized_letters_are_rejected(): void
    {
        $service = app(CashAdvanceAttachmentService::class);

        $unsupported = Validator::make([
            'cash_advance_letter' => UploadedFile::fake()->create('letter.docx', 10, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'),
        ], ['cash_advance_letter' => $service->validationRules()]);
        self::assertTrue($unsupported->fails());

        $oversized = Validator::make([
            'cash_advance_letter' => UploadedFile::fake()->create('letter.pdf', 10241, 'application/pdf'),
        ], ['cash_advance_letter' => $service->validationRules()]);
        self::assertTrue($oversized->fails());
    }

    public function test_storage_uses_private_generated_path_and_persists_integrity_metadata(): void
    {
        Storage::fake(CashAdvanceAttachmentService::DISK);

        $file = UploadedFile::fake()->create('employee-cash-advance-letter.pdf', 10, 'application/pdf');
        $cashAdvance = (new CashAdvance())->forceFill(['id' => 123]);
        $metadata = app(CashAdvanceAttachmentService::class)->store($cashAdvance, $file);

        self::assertStringStartsWith('private/cash-advances/123/', $metadata['path']);
        self::assertStringNotContainsString($file->getClientOriginalName(), $metadata['path']);
        self::assertSame($file->getClientOriginalName(), $metadata['original_name']);
        self::assertSame('application/pdf', $metadata['mime_type']);
        self::assertSame((int) $file->getSize(), $metadata['size_bytes']);
        self::assertSame(hash_file('sha256', $file->getRealPath()), $metadata['checksum_sha256']);
        Storage::disk(CashAdvanceAttachmentService::DISK)->assertExists($metadata['path']);

        app(CashAdvanceAttachmentService::class)->delete($metadata['path']);
        Storage::disk(CashAdvanceAttachmentService::DISK)->assertMissing($metadata['path']);
    }

    public function test_inline_letter_response_is_available_for_secure_viewing(): void
    {
        Storage::fake(CashAdvanceAttachmentService::DISK);

        $path = 'private/cash-advances/123/checksum.pdf';
        Storage::disk(CashAdvanceAttachmentService::DISK)->put($path, '%PDF-synthetic%');

        $cashAdvance = (new CashAdvance())->forceFill([
            'id' => 123,
            'cash_advance_letter_path' => $path,
            'cash_advance_letter_original_name' => 'cash-advance-letter.pdf',
        ]);

        $response = app(CashAdvanceAttachmentService::class)->download($cashAdvance, true);

        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('inline', strtolower((string) $response->headers->get('Content-Disposition')));
    }
}
