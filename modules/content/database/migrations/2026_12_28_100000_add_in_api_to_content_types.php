<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Отдавать ли записи типа через REST API.
        Schema::table('content_types', fn (Blueprint $table) => $table->boolean('in_api')->default(false));
    }

    public function down(): void
    {
        Schema::table('content_types', fn (Blueprint $table) => $table->dropColumn('in_api'));
    }
};
