<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('memos')) {
            return;
        }

        if (! Schema::hasColumn('memos', 'attachment_paths')) {
            Schema::table('memos', function (Blueprint $table) {
                $table->json('attachment_paths')->nullable()->after('attachment_path');
            });
        }

        DB::table('memos')
            ->whereNotNull('attachment_path')
            ->whereNull('attachment_paths')
            ->orderBy('id')
            ->chunkById(100, function ($memos) {
                foreach ($memos as $memo) {
                    $path = trim((string) ($memo->attachment_path ?? ''));

                    DB::table('memos')
                        ->where('id', $memo->id)
                        ->update([
                            'attachment_paths' => $path !== '' ? json_encode([$path], JSON_UNESCAPED_SLASHES) : null,
                        ]);
                }
            });
    }

    public function down(): void
    {
        if (! Schema::hasTable('memos') || ! Schema::hasColumn('memos', 'attachment_paths')) {
            return;
        }

        Schema::table('memos', function (Blueprint $table) {
            $table->dropColumn('attachment_paths');
        });
    }
};
