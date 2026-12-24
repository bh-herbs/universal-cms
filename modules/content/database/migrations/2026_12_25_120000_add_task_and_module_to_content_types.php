<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('content_types', function (Blueprint $table) {
            // Работа с записями, которая не закончена: перестройка индекса, смена вида поля, удаление данных.
            $table->json('task')->nullable();
            // Модуль, который принёс этот тип.
            $table->string('module', 100)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('content_types', fn (Blueprint $table) => $table->dropColumn(['task', 'module']));
    }
};
