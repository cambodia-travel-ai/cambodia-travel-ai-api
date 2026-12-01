<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (Schema::hasTable('trip_destinations')) {
            return;
        }

        Schema::create('trip_destinations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('trip_day_id');
            $table->unsignedBigInteger('destination_id');
            $table->unsignedInteger('visit_order');
            $table->time('arrival_time')->nullable();
            $table->time('departure_time')->nullable();
            $table->decimal('estimated_cost', 10, 2)->default(0);
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->foreign('trip_day_id')->references('id')->on('trip_days')->onDelete('cascade');
            $table->foreign('destination_id')->references('id')->on('destinations')->onDelete('cascade');
            $table->unique(['trip_day_id', 'visit_order']);
            $table->index('trip_day_id');
            $table->index('destination_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('trip_destinations');
    }
};
