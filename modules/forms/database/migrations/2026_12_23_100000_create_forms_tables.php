<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('forms', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->json('fields');
            $table->string('submit_label')->nullable();
            $table->string('success_message', 500)->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('on_home')->default(false);
            $table->string('notify_emails', 500)->nullable();
            $table->text('telegram_token')->nullable();
            $table->string('telegram_chat_id')->nullable();
            $table->timestamps();
        });

        Schema::create('form_submissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('form_id')->constrained('forms')->cascadeOnDelete();
            $table->json('data');
            $table->string('page_url', 500)->nullable();
            $table->text('notify_error')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
            $table->index(['form_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('form_submissions');
        Schema::dropIfExists('forms');
    }
};
