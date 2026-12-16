<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * La table users existe avant farms (migration fournie par Laravel), alors que
 * farms référence déjà users (manager_id). Le rattachement d'un utilisateur à
 * son exploitation est donc ajouté ici, une fois les deux tables créées.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Nul pour l'administrateur de la plateforme.
            $table->foreignId('farm_id')->nullable()->after('id')
                ->constrained()->restrictOnDelete();
            // Chiffré par le cast "encrypted" : le texte chiffré dépasse largement
            // la taille d'un numéro, d'où le type TEXT.
            $table->text('phone')->nullable()->after('email');
            $table->string('role', 20)->default('technician')->after('password'); // App\Enums\UserRole
            $table->boolean('is_active')->default(true)->after('role');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('farm_id');
            $table->dropColumn(['phone', 'role', 'is_active']);
        });
    }
};
