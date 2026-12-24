<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Сколько последних записей показывать на главной. Ноль: блока нет.
        Schema::table('content_types', fn (Blueprint $table) => $table->unsignedTinyInteger('home_count')->default(0));
    }

    public function down(): void
    {
        Schema::table('content_types', fn (Blueprint $table) => $table->dropColumn('home_count'));
    }
};
