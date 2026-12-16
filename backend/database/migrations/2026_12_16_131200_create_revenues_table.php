<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('revenues', function (Blueprint $table) {
            $table->id();
            $table->foreignId('farm_id')->constrained()->restrictOnDelete();
            $table->foreignId('batch_id')->nullable()->constrained()->restrictOnDelete();
            // Renseigné quand la recette provient d'une vente d'animaux.
            $table->foreignId('batch_output_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('category', 30);   // App\Enums\RevenueCategory
            $table->string('label', 160);
            $table->decimal('amount', 14, 2);
            $table->date('received_on');
            $table->timestamps();

            $table->index(['farm_id', 'received_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('revenues');
    }
};
