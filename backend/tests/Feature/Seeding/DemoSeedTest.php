<?php

namespace Tests\Feature\Seeding;

use App\Enums\BatchStatus;
use App\Models\Batch;
use App\Models\Input;
use App\Models\User;
use App\Services\Stock\LedgerVerifier;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/**
 * Le jeu de démonstration est construit par les vrais services : ce test
 * vérifie qu'il respecte toutes les règles de l'application.
 */
#[Group('seed')]
class DemoSeedTest extends TestCase
{
    use RefreshDatabase;

    public function test_le_jeu_de_demonstration_est_coherent(): void
    {
        $this->seed(DatabaseSeeder::class);

        // Cryptographie : tous les journaux de stock sont intègres.
        foreach (Input::withoutGlobalScopes()->get() as $input) {
            $this->assertTrue(app(LedgerVerifier::class)->verify($input)->isIntact(), "Journal altéré : {$input->name}");
        }

        // Contrainte de l'affectation : aucun stock négatif.
        $this->assertSame(0, DB::table('inputs')->where('quantity_available', '<', 0)->count());

        // Les lots terminés n'ont plus d'animaux.
        $this->assertSame(0, (int) Batch::withoutGlobalScopes()->where('status', BatchStatus::Completed)->sum('current_headcount'));

        // Scénario : l'alerte de stock critique finale a été envoyée à la responsable.
        $haingo = User::where('email', 'haingo@soamiafara.test')->sole();
        $this->assertSame(1, $haingo->notifications()->count());

        // Comptes de démonstration et isolation entre les deux exploitations.
        $this->assertNull(User::where('email', 'admin@kisoa.test')->sole()->farm_id);

        $this->actingAs($haingo, 'sanctum')
            ->getJson('/api/batches?status=active')
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $this->actingAs(User::where('email', 'fanja@tsarahonenana.test')->sole(), 'sanctum')
            ->getJson('/api/batches')
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }
}
