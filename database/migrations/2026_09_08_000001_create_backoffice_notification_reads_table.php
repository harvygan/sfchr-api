<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('backoffice_notification_reads')) {
            return;
        }

        Schema::create('backoffice_notification_reads', function (Blueprint $table): void {
            $table->id();
            // muser is a legacy table whose primary key is a signed INT.
            $table->integer('user_id');
            $table->string('notification_key', 80);
            $table->json('read_item_keys')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'notification_key'], 'backoffice_notification_reads_user_key_unique');
            $table->foreign('user_id', 'backoffice_notification_reads_user_fk')
                ->references('id')
                ->on('muser')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('backoffice_notification_reads');
    }
};
