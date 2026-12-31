<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ig_automation_rules') && Schema::hasColumn('ig_automation_rules', 'scroll_cursor')) {
            Schema::table('ig_automation_rules', function (Blueprint $table): void {
                $table->text('scroll_cursor')->nullable()->change();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('ig_automation_rules') && Schema::hasColumn('ig_automation_rules', 'scroll_cursor')) {
            Schema::table('ig_automation_rules', function (Blueprint $table): void {
                $table->string('scroll_cursor', 255)->nullable()->change();
            });
        }
    }
};
