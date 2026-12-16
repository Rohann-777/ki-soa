<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Résultats de production : toute sortie d'animaux d'un lot
 * (vente, mortalité, réforme). Diminue l'effectif courant du lot.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('batch_outputs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('farm_id')->constrained()->restrictOnDelete();
            $table->foreignId('batch_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('type', 20);                          // App\Enums\BatchOutputType
            $table->unsignedInteger('head_count');
            $table->decimal('total_weight_kg', 12, 3)->nullable();
            $table->date('occurred_on');
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('batch_outputs');
    }
};
