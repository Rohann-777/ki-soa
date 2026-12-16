<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Ration prévue pour un lot sur une période (change avec le stade :
 * démarrage, croissance, finition). Sert de base théorique à la prévision
 * de rupture quand l'historique de distribution est insuffisant.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('farm_id')->constrained()->restrictOnDelete();
            $table->foreignId('batch_id')->constrained()->restrictOnDelete();
            $table->foreignId('input_id')->constrained()->restrictOnDelete();
            $table->decimal('kg_per_head_per_day', 8, 3);
            $table->date('starts_on');
            $table->date('ends_on')->nullable();  // nul : ration toujours en vigueur
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rations');
    }
};
