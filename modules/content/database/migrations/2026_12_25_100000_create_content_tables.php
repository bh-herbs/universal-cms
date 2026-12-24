<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('content_types', function (Blueprint $table) {
            $table->id();
            $table->string('key', 50)->unique();
            $table->string('slug', 100)->unique();
            $table->string('title');
            $table->string('singular');
            $table->string('icon', 50);
            $table->boolean('has_archive')->default(true);
            $table->unsignedSmallInteger('per_page')->default(12);
            $table->json('fields');
            $table->unsignedInteger('schema_version')->default(1);
            $table->timestamps();
        });

        // Поля записи лежат в data (JSON), поэтому новое поле не меняет структуру базы.
        Schema::create('content_entries', function (Blueprint $table) {
            $table->id();
            $table->string('type', 50);
            $table->string('title');
            $table->string('slug', 191);
            $table->string('status', 20)->default('draft');
            $table->timestamp('published_at')->nullable();
            $table->json('data');
            // Обычный текст полей: в JSON кириллица может быть записана кодами, и поиск её не найдёт.
            $table->longText('search_text')->nullable();
            $table->string('meta_title')->nullable();
            $table->string('meta_description', 500)->nullable();
            $table->unsignedInteger('schema_version')->default(1);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();

            $table->unique(['type', 'slug']);
            $table->index(['type', 'status', 'published_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('content_entries');
        Schema::dropIfExists('content_types');
    }
};
