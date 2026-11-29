<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A suitability per recommended genus ({"Rhizophora": "highly_suitable", "Nypa": "moderately_suitable"}).
 * Null on older recommendations: every genus then takes the area's overall suitability.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('planting_recommendations', function (Blueprint $table) {
            $table->json('genus_suitability')->nullable()->after('recommended_genera');
        });
    }

    public function down(): void
    {
        Schema::table('planting_recommendations', function (Blueprint $table) {
            $table->dropColumn('genus_suitability');
        });
    }
};
