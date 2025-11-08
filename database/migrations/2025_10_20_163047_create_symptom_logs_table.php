<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('symptom_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->date('date');
            $table->enum('symptom_type', ['mood', 'cramps', 'headache', 'fatigue', 'bloating', 'cravings', 'tender', 'acne']);
            $table->integer('severity')->nullable(); // 1-10 scale
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'date', 'symptom_type']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('symptom_logs');
    }
};
