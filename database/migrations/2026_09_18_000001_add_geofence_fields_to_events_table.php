<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('events')) {
            return;
        }

        Schema::table('events', function (Blueprint $table): void {
            if (! Schema::hasColumn('events', 'geofence_radius')) {
                $table->decimal('geofence_radius', 12, 3)->nullable()->after('longitude');
            }
            if (! Schema::hasColumn('events', 'geofence_unit')) {
                $table->string('geofence_unit', 16)->nullable()->after('geofence_radius');
            }
            if (! Schema::hasColumn('events', 'geofence_shape')) {
                $table->string('geofence_shape', 16)->nullable()->after('geofence_unit');
            }
            if (! Schema::hasColumn('events', 'geofence_polygon')) {
                $table->json('geofence_polygon')->nullable()->after('geofence_shape');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('events')) {
            return;
        }

        Schema::table('events', function (Blueprint $table): void {
            foreach (['geofence_polygon', 'geofence_shape', 'geofence_unit', 'geofence_radius'] as $column) {
                if (Schema::hasColumn('events', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
