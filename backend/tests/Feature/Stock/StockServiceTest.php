<?php

namespace Tests\Feature\Stock;

use App\Enums\ExpenseCategory;
use App\Enums\StockMovementType;
use App\Exceptions\BusinessRuleException;
use App\Exceptions\InsufficientStockException;
use App\Models\Expense;
use App\Models\Farm;
use App\Models\Input;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\Stock\LedgerSigner;
use App\Services\Stock\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class StockServiceTest extends TestCase
{
    use RefreshDatabase;

    private StockService $stock;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();

        $this->stock = app(StockService::class);
        $this->manager = User::factory()->manager()->for(Farm::factory())->create();
    }

    private function feed(): Input
    {
        return Input::factory()->for($this->manager->farm)->create(['name' => 'Aliment croissance', 'unit_price' => 2600]);
    }

    public function test_creer_un_intrant_avec_stock_initial_enregistre_un_mouvement_scelle(): void
    {
        $input = $this->stock->createInput([
            'name' => 'Aliment finition', 'category' => 'feed', 'unit' => 'kg', 'unit_price' => 2500,
        ], 1000, $this->manager);

        $this->assertSame('1000.000', $input->quantity_available);

        $movement = $input->stockMovements()->sole();
        $this->assertSame(StockMovementType::Initial, $movement->type);
        $this->assertSame(StockMovement::GENESIS_HASH, $movement->previous_hash);
        $this->assertTrue(app(LedgerSigner::class)->isAuthentic($movement));
    }

    public function test_une_reception_augmente_le_stock_et_cree_la_depense_dachat(): void
    {
        $input = $this->feed();

        $movement = $this->stock->receive($input, '500', '2800', $this->manager, 'Livraison Provenderie Vakinankaratra');

        $this->assertSame('500.000', $input->fresh()->quantity_available);
        $this->assertSame('2800.00', $input->fresh()->unit_price);   // dernier prix d'achat

        $expense = Expense::sole();
        $this->assertSame($movement->id, $expense->stock_movement_id);
        $this->assertSame(ExpenseCategory::Feed, $expense->category);
        $this->assertSame('1400000.00', $expense->amount);           // 500 kg × 2 800 Ar
    }

    public function test_les_mouvements_dun_intrant_forment_une_chaine(): void
    {
        $input = $this->feed();

        $m1 = $this->stock->receive($input, 300, null, $this->manager);
        $m2 = $this->stock->withdraw($input, 20, $this->manager, 'Sacs abîmés par l\'humidité');
        $m3 = $this->stock->adjust($input, 275, $this->manager, 'Inventaire mensuel');

        $this->assertSame(StockMovement::GENESIS_HASH, $m1->previous_hash);
        $this->assertSame($m1->hash, $m2->previous_hash);
        $this->assertSame($m2->hash, $m3->previous_hash);

        $this->assertSame('-20.000', $m2->quantity);
        $this->assertSame('-5.000', $m3->quantity);    // 280 en théorie, 275 comptés
        $this->assertSame('275.000', $input->fresh()->quantity_available);
    }

    public function test_une_sortie_superieure_au_stock_est_refusee_et_rien_nest_ecrit(): void
    {
        $input = $this->feed();
        $this->stock->receive($input, 100, null, $this->manager);

        try {
            $this->stock->withdraw($input, '100.001', $this->manager, 'Test');
            $this->fail('Une exception InsufficientStockException était attendue.');
        } catch (InsufficientStockException $e) {
            $this->assertSame('100.000', $e->available);
            $this->assertSame('100.001', $e->requested);
        }

        $this->assertSame('100.000', $input->fresh()->quantity_available);
        $this->assertSame(1, StockMovement::count());
    }

    public function test_une_panne_en_cours_doperation_annule_toute_la_transaction(): void
    {
        $input = $this->feed();

        // Panne simulée APRÈS la création du mouvement et la mise à jour du
        // stock, au moment d'enregistrer la dépense.
        Expense::creating(fn () => throw new RuntimeException('Panne simulée'));

        try {
            $this->stock->receive($input, 500, null, $this->manager);
            $this->fail('La panne simulée aurait dû interrompre l\'opération.');
        } catch (RuntimeException) {
        }

        $this->assertSame('0.000', $input->fresh()->quantity_available);
        $this->assertSame(0, StockMovement::count());
        $this->assertSame(0, Expense::count());
    }

    public function test_les_quantites_nulles_ou_negatives_sont_refusees(): void
    {
        $input = $this->feed();

        $this->expectException(BusinessRuleException::class);
        $this->stock->receive($input, 0, null, $this->manager);
    }

    public function test_un_ajustement_sans_ecart_est_refuse(): void
    {
        $input = $this->feed();
        $this->stock->receive($input, 50, null, $this->manager);

        $this->expectException(BusinessRuleException::class);
        $this->stock->adjust($input, '50.000', $this->manager, 'Inventaire');
    }
}
