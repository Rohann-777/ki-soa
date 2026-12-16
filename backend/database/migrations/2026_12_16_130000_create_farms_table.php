<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('farms', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('location', 160);
            $table->string('type', 30);                       // App\Enums\FarmType
            $table->unsignedInteger('capacity');              // nombre de places
            $table->foreignId('manager_id')->nullable()
                ->constrained('users')->nullOnDelete();       // responsable d'exploitation
            $table->string('status', 20)->default('active');  // App\Enums\FarmStatus
            $table->unsignedSmallInteger('target_coverage_days')->default(30);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('farms');
    }
};
