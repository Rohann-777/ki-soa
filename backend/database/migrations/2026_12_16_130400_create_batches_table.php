<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Un lot (bande) est la "campagne" de l'élevage porcin : un groupe d'animaux
 * suivi dans un bâtiment entre une date d'entrée et une date de sortie.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('farm_id')->constrained()->restrictOnDelete();
            $table->foreignId('building_id')->constrained()->restrictOnDelete();
            $table->foreignId('production_id')->constrained()->restrictOnDelete();
            $table->string('code', 30);                        // ex. LOT-2026-02
            $table->date('started_on');
            $table->date('expected_end_on');
            $table->date('ended_on')->nullable();
            $table->string('status', 20)->default('planned');  // App\Enums\BatchStatus
            $table->unsignedInteger('initial_headcount');
            $table->unsignedInteger('current_headcount');      // initial - sorties (ventes, mortalités…)
            $table->decimal('initial_avg_weight_kg', 8, 2)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['farm_id', 'code']);
            $table->index(['farm_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('batches');
    }
};
