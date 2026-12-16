<?php

namespace Tests\Feature\Inputs;

use App\Models\Expense;
use App\Models\Farm;
use App\Models\Input;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\Stock\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class InputApiTest extends TestCase
{
    use RefreshDatabase;

    private Farm $farm;

    private User $manager;

    private User $technician;

    protected function setUp(): void
    {
        parent::setUp();

        $this->farm = Farm::factory()->create();
        $this->manager = User::factory()->manager()->for($this->farm)->create();
        $this->technician = User::factory()->technician()->for($this->farm)->create();
    }

    /** Intrant avec du stock, créé hors requête HTTP. */
    private function feedWithStock(string $quantity = '400'): Input
    {
        $input = Input::factory()->for($this->farm)->create(['name' => 'Aliment croissance']);
        app(StockService::class)->receive($input, $quantity, 2600, $this->manager);

        return $input->fresh();
    }

    public function test_le_responsable_cree_un_aliment_avec_son_stock_initial(): void
    {
        $this->actingAs($this->manager, 'sanctum')
            ->postJson('/api/inputs', [
                'name' => 'Aliment démarrage 1er âge',
                'category' => 'feed',
                'unit' => 'kg',
                'alert_threshold' => 150,
                'unit_price' => 3100,
                'package_size' => 25,
                'initial_quantity' => 800,
            ])
            ->assertCreated()
            ->assertJsonPath('data.quantity_available', '800.000')
            ->assertJsonPath('data.stock_value', '2480000.00')
            ->assertJsonPath('data.is_critical', false);

        $this->assertDatabaseHas('stock_movements', ['type' => 'initial', 'quantity' => 800]);
    }

    public function test_un_aliment_doit_etre_gere_en_kg(): void
    {
        $this->actingAs($this->manager, 'sanctum')
            ->postJson('/api/inputs', ['name' => 'Aliment', 'category' => 'feed', 'unit' => 'sac'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('unit');
    }

    public function test_le_stock_ne_peut_pas_etre_modifie_par_la_fiche(): void
    {
        $input = $this->feedWithStock('400');

        $this->actingAs($this->manager, 'sanctum')
            ->patchJson("/api/inputs/{$input->id}", ['quantity_available' => 99999, 'alert_threshold' => 250])
            ->assertOk()
            ->assertJsonPath('data.quantity_available', '400.000')
            ->assertJsonPath('data.alert_threshold', '250.000');
    }

    public function test_lunite_ne_peut_plus_changer_apres_des_mouvements(): void
    {
        $input = Input::factory()->medicine()->for($this->farm)->create();
        app(StockService::class)->receive($input, 30, null, $this->manager);

        $this->actingAs($this->manager, 'sanctum')
            ->patchJson("/api/inputs/{$input->id}", ['unit' => 'flacon'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('unit');
    }

    public function test_le_responsable_enregistre_une_reception(): void
    {
        $input = $this->feedWithStock('400');

        $this->actingAs($this->manager, 'sanctum')
            ->postJson("/api/inputs/{$input->id}/movements", [
                'type' => 'entry', 'quantity' => 1000, 'unit_price' => 2750, 'reason' => 'Bon de livraison n° 4521',
            ])
            ->assertCreated()
            ->assertJsonPath('data.type.value', 'entry')
            ->assertJsonPath('data.stock_after', '1400.000');

        $this->assertSame('1400.000', $input->fresh()->quantity_available);
        $this->assertSame(2, Expense::count());  // réception initiale + celle-ci
    }

    public function test_une_sortie_superieure_au_stock_renvoie_422_avec_les_quantites(): void
    {
        $input = $this->feedWithStock('400');

        $this->actingAs($this->manager, 'sanctum')
            ->postJson("/api/inputs/{$input->id}/movements", ['type' => 'exit', 'quantity' => 450, 'reason' => 'Perte'])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Stock insuffisant pour « Aliment croissance » : 400,000 kg disponible(s), 450,000 kg demandé(s).')
            ->assertJsonPath('available', '400.000');

        $this->assertSame('400.000', $input->fresh()->quantity_available);
    }

    public function test_un_ajustement_exige_un_motif(): void
    {
        $input = $this->feedWithStock();

        $this->actingAs($this->manager, 'sanctum')
            ->postJson("/api/inputs/{$input->id}/movements", ['type' => 'adjustment', 'quantity' => 380])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('reason');
    }

    public function test_le_technicien_consulte_le_journal_mais_ne_saisit_pas_de_mouvement(): void
    {
        $input = $this->feedWithStock();

        $this->actingAs($this->technician, 'sanctum');

        $this->getJson("/api/inputs/{$input->id}/movements")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonStructure(['data' => [['seal' => ['previous_hash', 'hash']]]]);

        $this->postJson("/api/inputs/{$input->id}/movements", ['type' => 'entry', 'quantity' => 10])
            ->assertForbidden();
    }

    public function test_le_point_dacces_ledger_signale_une_falsification(): void
    {
        $input = $this->feedWithStock();

        $this->actingAs($this->manager, 'sanctum');

        $this->getJson("/api/inputs/{$input->id}/ledger")
            ->assertOk()
            ->assertJsonPath('data.intact', true)
            ->assertJsonPath('data.movements_checked', 1);

        DB::table('stock_movements')->update(['reason' => 'Modifié en base']);

        $this->getJson("/api/inputs/{$input->id}/ledger")
            ->assertOk()
            ->assertJsonPath('data.intact', false);
    }

    public function test_les_mouvements_dun_intrant_dune_autre_exploitation_sont_inaccessibles(): void
    {
        $otherManager = User::factory()->manager()->create();
        $otherInput = Input::factory()->for($otherManager->farm)->create();

        $this->actingAs($this->manager, 'sanctum');

        $this->getJson("/api/inputs/{$otherInput->id}/movements")->assertNotFound();
        $this->postJson("/api/inputs/{$otherInput->id}/movements", ['type' => 'entry', 'quantity' => 10])->assertNotFound();
        $this->assertSame(0, StockMovement::withoutGlobalScopes()->where('input_id', $otherInput->id)->count());
    }

    public function test_un_intrant_avec_historique_ne_peut_pas_etre_supprime(): void
    {
        $input = $this->feedWithStock();

        $this->actingAs($this->manager, 'sanctum')
            ->deleteJson("/api/inputs/{$input->id}")
            ->assertConflict();
    }

    public function test_la_liste_filtre_les_intrants_critiques(): void
    {
        $this->feedWithStock('150');  // seuil 200 → critique
        $ok = Input::factory()->for($this->farm)->create(['name' => 'Aliment finition']);
        app(StockService::class)->receive($ok, 900, null, $this->manager);

        $this->actingAs($this->manager, 'sanctum')
            ->getJson('/api/inputs?critical=1')
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Aliment croissance');
    }
}
