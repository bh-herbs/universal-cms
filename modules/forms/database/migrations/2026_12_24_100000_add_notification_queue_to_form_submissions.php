<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('form_submissions', function (Blueprint $table) {
            // Каналы, по которым уведомление ещё не ушло. null: уведомления для формы не настроены.
            $table->json('notify_pending')->nullable();
            $table->unsignedTinyInteger('notify_attempts')->default(0);
            // Когда пробовать снова. null: больше не пробуем.
            $table->timestamp('notify_at')->nullable()->index();
            // До этого времени уведомление отправляет другой процесс.
            $table->timestamp('notify_locked_until')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('form_submissions', function (Blueprint $table) {
            $table->dropIndex(['notify_at']);
        });

        Schema::table('form_submissions', function (Blueprint $table) {
            $table->dropColumn(['notify_pending', 'notify_attempts', 'notify_at', 'notify_locked_until']);
        });
    }
};
