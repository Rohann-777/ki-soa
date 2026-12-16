<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('buildings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('farm_id')->constrained()->restrictOnDelete();
            $table->string('code', 20);
            $table->string('name', 120);
            $table->string('type', 30);                           // App\Enums\BuildingType
            $table->unsignedInteger('capacity');                  // nombre de places
            $table->string('location', 160)->nullable();
            $table->string('state', 20)->default('operational');  // App\Enums\BuildingState
            $table->date('commissioned_on')->nullable();
            $table->timestamps();

            // Un code n'est unique qu'à l'intérieur d'une même exploitation.
            $table->unique(['farm_id', 'code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('buildings');
    }
};
