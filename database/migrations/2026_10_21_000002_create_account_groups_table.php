<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const DEFAULTS = ['CYN', 'LPG', 'OXYGEN', 'BILLING'];

    public function up(): void
    {
        if (! Schema::hasTable('account_groups')) {
            Schema::create('account_groups', function (Blueprint $table): void {
                $table->id();
                $table->string('code', 20)->unique('account_groups_code_unique');
                $table->string('name', 100);
                $table->boolean('is_active')->default(true)->index('account_groups_active_idx');
                $table->timestamps();
            });
        }

        foreach (self::DEFAULTS as $code) {
            $exists = DB::table('account_groups')
                ->whereRaw('UPPER(code) = ?', [strtoupper($code)])
                ->exists();

            if (! $exists) {
                $now = now();

                DB::table('account_groups')->insert([
                    'code' => $code,
                    'name' => $code,
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('account_groups');
    }
};
