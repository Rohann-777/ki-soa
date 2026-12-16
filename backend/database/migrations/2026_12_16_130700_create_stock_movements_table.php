<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Journal des mouvements de stock : immuable, chaîné et scellé par HMAC-SHA256.
 * Voir docs/MCD.md, section "Cryptographie".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('farm_id')->constrained()->restrictOnDelete();
            $table->foreignId('input_id')->constrained()->restrictOnDelete();
            $table->foreignId('batch_id')->nullable()->constrained()->restrictOnDelete();
            // restrict et non nullOnDelete : mettre user_id à NULL modifierait
            // une ligne scellée et casserait son HMAC. On désactive un compte,
            // on ne le supprime pas.
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('type', 20);                       // App\Enums\StockMovementType
            $table->decimal('quantity', 12, 3);               // variation signée (+ entrée, - sortie)
            $table->decimal('stock_before', 12, 3);
            $table->decimal('stock_after', 12, 3);
            $table->decimal('unit_price', 14, 2)->nullable(); // prix d'achat pour une entrée
            $table->string('reason', 255)->nullable();
            $table->dateTime('moved_at');
            $table->char('previous_hash', 64);                // sceau du mouvement précédent (ou genèse)
            $table->char('hash', 64)->unique();               // HMAC-SHA256 de ce mouvement
            $table->timestamp('created_at')->nullable()->useCurrent(); // pas d'updated_at : ligne immuable

            // Une chaîne ne peut pas se diviser : un seul successeur par mouvement.
            $table->unique(['input_id', 'previous_hash']);
            $table->index(['farm_id', 'moved_at']);
        });

        if (DB::getDriverName() !== 'sqlite') {
            DB::statement('ALTER TABLE stock_movements ADD CONSTRAINT stock_movements_balance CHECK (stock_after = stock_before + quantity)');
            DB::statement('ALTER TABLE stock_movements ADD CONSTRAINT stock_movements_non_negative CHECK (stock_after >= 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_movements');
    }
};
