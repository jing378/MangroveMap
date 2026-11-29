<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Drops the early demo tables nothing uses any more: `analysis` and `mangrove_data` (replaced by delineations and
 * drone imagery), `genera` (replaced by App\Support\MangroveGenera) and `roles` (roles live in users.role).
 * Activity log entries about an analysis keep their text but lose the link to the dropped row.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('user_activities')
            ->where('subject_type', 'App\\Models\\Analysis')
            ->update(['subject_type' => null, 'subject_id' => null]);

        Schema::dropIfExists('analysis');
        Schema::dropIfExists('mangrove_data');
        Schema::dropIfExists('genera');
        Schema::dropIfExists('roles');
    }

    public function down(): void
    {
        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->text('description')->nullable();
            $table->timestamps();
        });

        Schema::create('genera', function (Blueprint $table) {
            $table->id();
            $table->string('common_name');
            $table->string('scientific_name')->unique();
            $table->string('genus');
            $table->string('family');
            $table->text('description')->nullable();
            $table->enum('conservation_status', ['Least Concern', 'Vulnerable', 'Endangered', 'Critically Endangered'])->default('Least Concern');
            $table->text('geographical_distribution')->nullable();
            $table->string('salinity_tolerance')->nullable();
            $table->timestamps();
        });

        Schema::create('mangrove_data', function (Blueprint $table) {
            $table->id();
            $table->string('region');
            $table->decimal('latitude', 10, 8);
            $table->decimal('longitude', 11, 8);
            $table->decimal('coverage_area_km2', 15, 4);
            $table->foreignId('genus_id')->nullable()->constrained('genera')->onDelete('set null');
            $table->enum('health_status', ['healthy', 'degraded', 'recovering'])->default('healthy');
            $table->integer('degradation_level')->nullable();
            $table->string('satellite_image_url')->nullable();
            $table->timestamp('observation_date')->useCurrent();
            $table->string('data_source')->nullable();
            $table->decimal('confidence_score', 5, 4)->nullable();
            $table->timestamps();

            $table->index('region');
            $table->index('observation_date');
        });

        Schema::create('analysis', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
            $table->foreignId('mangrove_data_id')->nullable()->constrained('mangrove_data')->onDelete('set null');
            $table->enum('analysis_type', ['classification', 'change_detection', 'damage_assessment']);
            $table->string('image_url')->nullable();
            $table->string('species_detected')->nullable();
            $table->decimal('classification_confidence', 5, 4)->nullable();
            $table->boolean('detected_damage')->default(false);
            $table->text('recommendations')->nullable();
            $table->enum('status', ['pending', 'processing', 'completed', 'failed'])->default('pending');
            $table->json('results')->nullable();
            $table->timestamps();

            $table->index('status');
        });
    }
};
