<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Прежние версии страниц, записей и их переводов, а также черновики рядом с опубликованной версией.
        Schema::create('content_revisions', function (Blueprint $table) {
            $table->id();
            $table->string('revisable_type', 50);
            $table->unsignedBigInteger('revisable_id');
            // Класс модели: публикация по времени находит по нему запись.
            $table->string('model');
            // Пусто: основной язык.
            $table->string('locale', 10)->default('');
            // version или draft.
            $table->string('kind', 10)->default('version');
            $table->string('reason', 20);
            $table->longText('data');
            $table->text('changed')->nullable();
            // Имя копируем: пользователя могут удалить, а история останется.
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('user_name')->nullable();
            // У черновика: от какой версии он сделан, когда его опубликовать и почему не получилось.
            $table->unsignedBigInteger('base_id')->nullable();
            $table->timestamp('publish_at')->nullable();
            $table->string('problem', 500)->nullable();
            $table->timestamps();

            $table->index(['revisable_type', 'revisable_id', 'locale', 'kind'], 'content_revisions_record');
            $table->index(['kind', 'publish_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('content_revisions');
    }
};
