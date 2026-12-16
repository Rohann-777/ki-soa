<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Module personnel : dernière prévision de rupture calculée pour chaque intrant.
 * Donnée dérivée, recalculée par un Job : elle peut être supprimée avec l'intrant.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_forecasts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('farm_id')->constrained()->restrictOnDelete();
            $table->foreignId('input_id')->unique()->constrained()->cascadeOnDelete();
            $table->decimal('avg_daily_consumption', 12, 3);
            $table->string('method', 20);                       // App\Enums\ForecastMethod
            $table->decimal('days_remaining', 8, 1)->nullable(); // nul : aucune consommation prévue
            $table->date('stockout_on')->nullable();
            $table->date('order_deadline_on')->nullable();
            $table->decimal('suggested_order_quantity', 12, 3)->default(0);
            $table->dateTime('computed_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_forecasts');
    }
};
