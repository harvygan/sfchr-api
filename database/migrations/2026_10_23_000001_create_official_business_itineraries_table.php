<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('official_business_itineraries')) {
            return;
        }

        Schema::create('official_business_itineraries', function (Blueprint $table): void {
            $table->id();
            // obtime is a legacy table, so keep this relationship without a DB foreign key.
            $table->unsignedBigInteger('official_business_id');
            $table->date('travel_date');
            $table->string('origin', 500);
            $table->string('destination', 500);
            $table->unsignedInteger('sequence')->default(0);
            $table->timestamps();

            $table->index(['official_business_id', 'travel_date'], 'ob_itinerary_parent_date_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('official_business_itineraries');
    }
};
