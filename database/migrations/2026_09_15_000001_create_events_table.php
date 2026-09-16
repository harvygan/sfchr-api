<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('events')) {
            Schema::create('events', function (Blueprint $table): void {
                $table->id();
                $table->string('title');
                $table->text('description')->nullable();
                $table->date('event_date');
                $table->time('event_time');
                $table->string('address', 1000)->nullable();
                $table->decimal('latitude', 10, 7)->nullable();
                $table->decimal('longitude', 10, 7)->nullable();
                $table->timestamps();
            });
        }

        if (Schema::hasTable('permissions')) {
            foreach ([
                'view events' => 'Events',
                'create events' => 'Create Events',
                'update events' => 'Update Events',
                'delete events' => 'Delete Events',
            ] as $name => $label) {
                DB::table('permissions')->updateOrInsert(
                    ['name' => $name, 'guard_name' => 'web'],
                    ['fname' => $label, 'group' => 'setup', 'sub_group' => $name === 'view events' ? 'Page' : 'Permission', 'sub_name' => 'Events', 'permission_context' => 'admin', 'updated_at' => now(), 'created_at' => now()]
                );
            }

            if (Schema::hasTable('roles') && Schema::hasTable('role_has_permissions')) {
                $roleIds = DB::table('roles')->whereIn('name', ['admin', 'administrator'])->where('guard_name', 'web')->pluck('id');
                $permissionIds = DB::table('permissions')->whereIn('name', ['view events', 'create events', 'update events', 'delete events'])->where('guard_name', 'web')->pluck('id');
                foreach ($roleIds as $roleId) {
                    foreach ($permissionIds as $permissionId) {
                        DB::table('role_has_permissions')->updateOrInsert(['permission_id' => $permissionId, 'role_id' => $roleId], []);
                    }
                }
            }

            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('role_has_permissions') && Schema::hasTable('permissions')) {
            $ids = DB::table('permissions')->whereIn('name', ['view events', 'create events', 'update events', 'delete events'])->pluck('id');
            DB::table('role_has_permissions')->whereIn('permission_id', $ids)->delete();
            DB::table('permissions')->whereIn('id', $ids)->delete();
        }
        Schema::dropIfExists('events');
    }
};
