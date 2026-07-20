<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ovtimereq_segments')) {
            return;
        }

        Schema::create('ovtimereq_segments', function (Blueprint $table) {
            $table->id();
            $table->integer('ovtimereq_id');
            $table->dateTime('ot_start_at');
            $table->dateTime('ot_end_at');
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['ovtimereq_id', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ovtimereq_segments');
    }
};
