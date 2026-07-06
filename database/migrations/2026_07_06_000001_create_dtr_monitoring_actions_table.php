<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('dtr_monitoring_actions')) {
            return;
        }

        Schema::create('dtr_monitoring_actions', function (Blueprint $table) {
            $table->id();
            $table->string('dtrid', 50);
            $table->date('dtrdate');
            $table->string('issue_type', 50);
            $table->string('status', 20);
            $table->text('remarks')->nullable();
            $table->unsignedBigInteger('decided_by')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();

            $table->unique(['dtrid', 'dtrdate', 'issue_type'], 'dtr_monitoring_unique_issue');
            $table->index(['dtrdate', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dtr_monitoring_actions');
    }
};
