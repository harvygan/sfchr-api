<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (!Schema::hasTable('leave_print_settings')) {
            Schema::create('leave_print_settings', function (Blueprint $table) {
                $table->id();
                $table->string('company_name')->nullable();
                $table->string('company_address', 500)->nullable();
                $table->string('company_contact')->nullable();
                $table->string('company_email')->nullable();
                $table->boolean('show_logo')->default(true);
                $table->boolean('auto_print')->default(false);
                $table->string('approved_by_name')->nullable();
                $table->string('approved_by_position')->nullable();
                $table->string('president_name')->nullable();
                $table->string('president_position')->nullable();
                $table->text('footer_notes')->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();
            });
        }

        $now = now();
        $permissions = [
            [
                'name' => 'employee leave print',
                'fname' => 'Print Leave Request Form',
                'sub_name' => 'Leave',
                'group' => 'leave',
                'sub_group' => 'Permission',
                'guard_name' => 'web',
            ],
            [
                'name' => 'admin leave print',
                'fname' => 'Print Employee Leave Request Form',
                'sub_name' => 'Leave',
                'group' => 'leave',
                'sub_group' => 'Permission',
                'guard_name' => 'web',
            ],
            [
                'name' => 'employee leave print settings manage',
                'fname' => 'Manage Leave Print Settings',
                'sub_name' => 'Leave',
                'group' => 'leave',
                'sub_group' => 'Permission',
                'guard_name' => 'web',
            ],
        ];

        foreach ($permissions as $permission) {
            $query = DB::table('permissions')
                ->where('name', $permission['name'])
                ->where('guard_name', $permission['guard_name']);

            if ($query->exists()) {
                $query->update(array_merge($permission, ['updated_at' => $now]));
                continue;
            }

            DB::table('permissions')->insert(array_merge($permission, [
                'created_at' => $now,
                'updated_at' => $now,
            ]));
        }

        Cache::forget('spatie.permission.cache');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('leave_print_settings');

        DB::table('permissions')
            ->whereIn('name', [
                'employee leave print',
                'admin leave print',
                'employee leave print settings manage',
            ])
            ->where('guard_name', 'web')
            ->delete();

        Cache::forget('spatie.permission.cache');
    }
};
