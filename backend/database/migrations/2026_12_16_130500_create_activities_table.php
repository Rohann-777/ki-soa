<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('farm_id')->constrained()->restrictOnDelete();
            $table->foreignId('batch_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete(); // responsable de l'activité
            $table->string('type', 30);                     // App\Enums\ActivityType
            $table->dateTime('performed_at');
            $table->text('description')->nullable();
            $table->decimal('cost', 14, 2)->default(0);
            $table->timestamps();

            // Liste filtrée par période (section 15 du cahier des charges).
            $table->index(['farm_id', 'performed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activities');
    }
};
