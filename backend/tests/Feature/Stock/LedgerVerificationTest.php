<?php

namespace Tests\Feature\Stock;

use App\Models\Farm;
use App\Models\Input;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\Stock\LedgerVerifier;
use App\Services\Stock\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Démonstration de la partie cryptographique : toute modification faite
 * directement en base (hors application) est détectée.
 */
class LedgerVerificationTest extends TestCase
{
    use RefreshDatabase;

    private Input $input;

    /** @var list<StockMovement> */
    private array $movements;

    protected function setUp(): void
    {
        parent::setUp();

        $manager = User::factory()->manager()->for(Farm::factory())->create();
        $this->input = Input::factory()->for($manager->farm)->create(['name' => 'Aliment croissance']);

        $stock = app(StockService::class);
        $this->movements = [
            $stock->receive($this->input, 500, 2600, $manager),
            $stock->withdraw($this->input, 30, $manager, 'Sacs moisis'),
            $stock->receive($this->input, 200, 2650, $manager),
            $stock->adjust($this->input, 668, $manager, 'Inventaire'),
        ];
    }

    private function verify(): array
    {
        return app(LedgerVerifier::class)->verify($this->input)->toArray();
    }

    public function test_un_journal_non_modifie_est_integre(): void
    {
        $report = $this->verify();

        $this->assertTrue($report['intact']);
        $this->assertSame(4, $report['movements_checked']);
    }

    public function test_modifier_la_quantite_dun_mouvement_en_sql_est_detecte(): void
    {
        // Le fraudeur modifie quantité ET solde pour rester cohérent…
        DB::table('stock_movements')->where('id', $this->movements[1]->id)
            ->update(['quantity' => '-3.000', 'stock_after' => '497.000']);

        $report = $this->verify();

        $this->assertFalse($report['intact']);
        // … mais le sceau du mouvement modifié ne correspond plus.
        $this->assertContains(
            ['movement_id' => $this->movements[1]->id, 'problem' => 'Sceau invalide : le contenu de ce mouvement a été modifié.'],
            $report['problems'],
        );
    }

    public function test_supprimer_un_mouvement_en_sql_casse_la_chaine(): void
    {
        DB::table('stock_movements')->where('id', $this->movements[1]->id)->delete();

        $problems = collect($this->verify()['problems']);

        $this->assertTrue($problems->contains(fn ($p) => $p['movement_id'] === $this->movements[2]->id
            && str_starts_with($p['problem'], 'Chaînage rompu')));
    }

    public function test_modifier_directement_le_stock_affiche_est_detecte(): void
    {
        DB::table('inputs')->where('id', $this->input->id)->update(['quantity_available' => '9000.000']);

        $problems = $this->verify()['problems'];

        $this->assertSame([[
            'movement_id' => null,
            'problem' => 'Le stock affiché (9000.000) ne correspond pas au journal (668.000).',
        ]], $problems);
    }

    public function test_recalculer_le_hash_sans_la_cle_ne_suffit_pas(): void
    {
        // Le fraudeur recalcule un "sceau" avec un simple SHA-256 (il n'a pas la clé).
        $id = $this->movements[3]->id;
        DB::table('stock_movements')->where('id', $id)->update(['reason' => 'Inventaire falsifié', 'hash' => hash('sha256', 'falsifié')]);

        $this->assertFalse($this->verify()['intact']);
    }

    public function test_la_commande_signale_lalteration_et_echoue(): void
    {
        $this->artisan('stock:verify')->assertSuccessful();

        DB::table('stock_movements')->where('id', $this->movements[0]->id)->update(['unit_price' => '1.00']);

        $this->artisan('stock:verify')
            ->expectsOutputToContain('Altération détectée — Aliment croissance')
            ->assertFailed();
    }
}
