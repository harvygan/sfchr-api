<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employee_charge_authorization_attachments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('employee_charge_authorization_request_id');
            $table->foreign('employee_charge_authorization_request_id', 'ecaa_request_fk')
                ->references('id')
                ->on('employee_charge_authorization_requests')
                ->cascadeOnDelete();
            $table->string('storage_path', 500);
            $table->string('original_filename', 255);
            $table->string('mime_type', 120);
            $table->unsignedBigInteger('size_bytes');
            $table->string('checksum_sha256', 64);
            $table->unsignedInteger('uploaded_by_user_id')->nullable();
            $table->timestamps();

            $table->index('uploaded_by_user_id', 'ecaa_uploader_idx');
            $table->unique('employee_charge_authorization_request_id', 'ecaa_request_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_charge_authorization_attachments');
    }
};
