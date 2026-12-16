<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inputs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('farm_id')->constrained()->restrictOnDelete();
            $table->string('name', 120);
            $table->string('category', 30);                          // App\Enums\InputCategory
            $table->string('unit', 20);                              // kg, L, dose, unité…
            $table->decimal('quantity_available', 12, 3)->default(0);
            $table->decimal('alert_threshold', 12, 3)->default(0);   // seuil de stock critique
            $table->decimal('unit_price', 14, 2)->default(0);
            $table->decimal('package_size', 12, 3)->nullable();      // ex. sac de 50 kg
            $table->unsignedSmallInteger('lead_time_days')->default(7); // délai de réapprovisionnement
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['farm_id', 'name']);
        });

        // Dernier filet de sécurité : la base refuse elle-même un stock négatif,
        // même si une requête contournait le service métier.
        // SQLite (utilisé par les tests) ne permet pas d'ajouter une contrainte
        // CHECK après la création de la table.
        if (DB::getDriverName() !== 'sqlite') {
            DB::statement('ALTER TABLE inputs ADD CONSTRAINT inputs_quantity_available_non_negative CHECK (quantity_available >= 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('inputs');
    }
};
