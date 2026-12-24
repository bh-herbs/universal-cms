<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Копия значений, по которым фильтруют и сортируют. Источник истины — content_entries.data, индекс всегда можно построить заново.
        Schema::create('content_entry_index', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entry_id')->constrained('content_entries')->cascadeOnDelete();
            $table->string('type', 50);
            $table->string('field', 50);
            $table->string('v_string', 191)->nullable();
            $table->decimal('v_number', 24, 6)->nullable();
            $table->dateTime('v_date')->nullable();

            $table->index(['entry_id', 'field']);
            $table->index(['type', 'field', 'v_string']);
            $table->index(['type', 'field', 'v_number']);
            $table->index(['type', 'field', 'v_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('content_entry_index');
    }
};
