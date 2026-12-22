<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('media_assets', function (Blueprint $table) {
            $table->string('storage_driver', 24)->default('local')->after('source_type')->index();
            $table->string('telegram_file_id', 255)->nullable()->after('storage_driver');
            $table->unsignedBigInteger('telegram_message_id')->nullable()->after('telegram_file_id');
            $table->string('telegram_chat_id', 120)->nullable()->after('telegram_message_id');
        });
    }

    public function down(): void
    {
        Schema::table('media_assets', function (Blueprint $table) {
            $table->dropIndex(['storage_driver']);
            $table->dropColumn([
                'storage_driver',
                'telegram_file_id',
                'telegram_message_id',
                'telegram_chat_id',
            ]);
        });
    }
};
