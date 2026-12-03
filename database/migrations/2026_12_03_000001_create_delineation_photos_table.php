<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Field photos attached to a delineation (DelineationPhoto). The location comes from the photo's own GPS
 * (EXIF), or is placed on the map by hand; the stored files are re-encoded copies without the EXIF data.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('delineation_photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('delineation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('path');
            $table->string('thumb_path');
            $table->unsignedInteger('width');
            $table->unsignedInteger('height');
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            // gps (from the photo), device (the phone's position when taken) or manual (placed on the map); null while the photo has no location.
            $table->string('location_source', 16)->nullable();
            $table->timestamp('taken_at')->nullable();
            $table->string('caption', 500)->nullable();
            $table->timestamps();

            $table->index(['delineation_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('delineation_photos');
    }
};
