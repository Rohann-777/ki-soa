<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Module spécialisé "Alimentation" : chaque distribution d'aliment à un lot
 * génère exactement un mouvement de stock de type "consumption".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('feed_distributions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('farm_id')->constrained()->restrictOnDelete();
            $table->foreignId('batch_id')->constrained()->restrictOnDelete();
            $table->foreignId('input_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('stock_movement_id')->unique()->constrained()->restrictOnDelete();
            $table->decimal('quantity_kg', 12, 3);
            $table->dateTime('distributed_at');
            $table->text('notes')->nullable();
            $table->timestamps();

            // Moyenne de consommation des 14 derniers jours (prévision de rupture).
            $table->index(['input_id', 'distributed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('feed_distributions');
    }
};
