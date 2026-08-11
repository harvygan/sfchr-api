<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('report_export_settings')) {
            return;
        }

        Schema::create('report_export_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('report_key', 80);
            $table->string('scope_key', 100)->unique();
            $table->unsignedBigInteger('branch_id')->nullable()->index();
            $table->json('settings')->nullable();
            $table->string('logo_path', 500)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
            $table->index(['report_key', 'branch_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('report_export_settings');
    }
};
