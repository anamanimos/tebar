<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('media_assets', function (Blueprint $table) {
            $table->id();
            $table->string('asset_id', 64)->nullable()->index();
            $table->string('stored_file', 120)->index();
            $table->string('disk_path', 255);
            $table->string('original_name', 255)->nullable();
            $table->string('renamed_name', 255)->nullable();
            $table->string('mime_type', 80)->default('image/png');
            $table->unsignedBigInteger('file_size')->default(0);
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->string('source_type', 40)->default('manual_single')->index();
            $table->string('tebar_media_id', 120)->nullable();
            $table->json('usages')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('media_assets');
    }
};
