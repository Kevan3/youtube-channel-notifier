<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('videos', function (Blueprint $table) {
            $table->foreignId('channel_id')->nullable()->change();
            $table->string('author_name')->nullable()->comment('Uploader name, used for videos added manually without a tracked channel');
        });
    }

    public function down(): void
    {
        // Videos without a channel can't exist in the old schema.
        DB::table('videos')->whereNull('channel_id')->delete();

        Schema::table('videos', function (Blueprint $table) {
            $table->dropColumn('author_name');
            $table->foreignId('channel_id')->nullable(false)->change();
        });
    }
};
