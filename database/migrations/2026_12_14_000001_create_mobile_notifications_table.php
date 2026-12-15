<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('mobile_notifications')) {
            return;
        }

        Schema::create('mobile_notifications', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('employee_id');
            $table->string('type', 40);
            $table->string('title', 180);
            $table->text('body');
            $table->json('target');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
            $table->index(['employee_id', 'read_at', 'created_at'], 'mobile_notifications_employee_read_created_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mobile_notifications');
    }
};
