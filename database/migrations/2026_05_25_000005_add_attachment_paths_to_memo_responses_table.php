<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('memo_responses') && ! Schema::hasColumn('memo_responses', 'attachment_path')) {
            Schema::table('memo_responses', function (Blueprint $table) {
                $table->string('attachment_path')->nullable()->after('response_text');
                $table->json('attachment_paths')->nullable()->after('attachment_path');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('memo_responses') && Schema::hasColumn('memo_responses', 'attachment_path')) {
            Schema::table('memo_responses', function (Blueprint $table) {
                $table->dropColumn(['attachment_path', 'attachment_paths']);
            });
        }
    }
};
