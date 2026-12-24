<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Переводы страниц, записей, меню и всего остального. Содержимое на основном языке остаётся в своих таблицах.
        Schema::create('content_translations', function (Blueprint $table) {
            $table->id();
            $table->string('translatable_type', 50);
            $table->unsignedBigInteger('translatable_id');
            $table->string('locale', 10);
            $table->string('status', 20)->default('draft');
            $table->string('title')->nullable();
            $table->string('slug')->nullable();
            $table->longText('data');
            $table->longText('search_text')->nullable();
            $table->timestamps();

            $table->unique(['translatable_type', 'translatable_id', 'locale'], 'content_translations_unique');
            $table->index(['translatable_type', 'locale', 'slug']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('content_translations');
    }
};
