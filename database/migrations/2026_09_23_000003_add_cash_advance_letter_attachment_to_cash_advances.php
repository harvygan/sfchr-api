<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cash_advances', function (Blueprint $table): void {
            $table->string('cash_advance_letter_path', 500)->nullable();
            $table->string('cash_advance_letter_original_name', 255)->nullable();
            $table->string('cash_advance_letter_mime_type', 120)->nullable();
            $table->unsignedBigInteger('cash_advance_letter_size_bytes')->nullable();
            $table->string('cash_advance_letter_checksum_sha256', 64)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('cash_advances', function (Blueprint $table): void {
            $table->dropColumn([
                'cash_advance_letter_path',
                'cash_advance_letter_original_name',
                'cash_advance_letter_mime_type',
                'cash_advance_letter_size_bytes',
                'cash_advance_letter_checksum_sha256',
            ]);
        });
    }
};
