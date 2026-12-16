<?php

namespace Tests\Feature\Finance;

use App\Models\Expense;
use App\Models\User;
use App\Support\FarmStatsCache;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class FarmStatsCacheTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();

        $this->manager = User::factory()->manager()->create();
    }

    private function addExpense(string $amount): void
    {
        $expense = new Expense(['category' => 'labor', 'label' => 'Main-d\'œuvre', 'amount' => $amount, 'spent_on' => today()]);
        $expense->forceFill(['farm_id' => $this->manager->farm_id, 'user_id' => $this->manager->id])->save();
    }

    public function test_le_resume_est_servi_depuis_le_cache_puis_invalide_par_une_ecriture(): void
    {
        $this->addExpense('100000');
        $this->actingAs($this->manager, 'sanctum');

        $this->getJson('/api/finance/summary')->assertJsonPath('data.expenses.total', '100000.00');

        // Écriture SQL directe : aucun événement Eloquent, donc pas d'invalidation.
        // La réponse vient du cache (elle ignore cette ligne).
        DB::table('expenses')->insert([
            'farm_id' => $this->manager->farm_id, 'user_id' => $this->manager->id, 'category' => 'labor',
            'label' => 'Hors application', 'amount' => 999, 'spent_on' => today(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->getJson('/api/finance/summary')->assertJsonPath('data.expenses.total', '100000.00');

        // Écriture par l'application : la version change, le résumé est recalculé.
        $this->addExpense('50000');
        $this->getJson('/api/finance/summary')->assertJsonPath('data.expenses.total', '150999.00');
    }

    public function test_linvalidation_attend_le_commit_et_disparait_en_cas_de_rollback(): void
    {
        $cache = app(FarmStatsCache::class);
        $farmId = $this->manager->farm_id;
        $before = $cache->version($farmId);

        DB::transaction(function () use ($cache, $farmId, $before) {
            $this->addExpense('1000');
            $this->assertSame($before, $cache->version($farmId), 'Pas d\'invalidation avant le commit.');
        });
        $this->assertSame($before + 1, $cache->version($farmId));

        try {
            DB::transaction(function () {
                $this->addExpense('2000');
                throw new RuntimeException('Annulation');
            });
        } catch (RuntimeException) {
        }
        $this->assertSame($before + 1, $cache->version($farmId), 'Pas d\'invalidation après un rollback.');
    }

    public function test_le_cache_dune_exploitation_nest_pas_partage_avec_une_autre(): void
    {
        $cache = app(FarmStatsCache::class);
        $other = User::factory()->manager()->create();

        $cache->remember($this->manager->farm_id, 'x', fn () => 'A');

        $this->assertSame('B', $cache->remember($other->farm_id, 'x', fn () => 'B'));
    }

    /**
     * Régression : Laravel 13 refuse de recréer des objets PHP lus dans le cache
     * (cache.serializable_classes = false, protection contre les "gadget chains").
     * Une Collection mise en cache revenait en __PHP_Incomplete_Class et vidait
     * les listes du tableau de bord dès la deuxième lecture.
     */
    public function test_une_valeur_relue_depuis_un_cache_serialise_est_identique_au_calcul(): void
    {
        // Le store "array" des tests ne sérialise pas : on le fait sérialiser
        // comme le store "database" de production.
        config(['cache.stores.array.serialize' => true]);
        Cache::forgetDriver('array');
        $this->app->forgetInstance('cache.store');

        $cache = app(FarmStatsCache::class);
        $farmId = $this->manager->farm_id;
        $compute = fn () => [
            'items' => collect([['name' => 'Provende croissance', 'quantity' => '12.500']]),
            'computed_at' => Carbon::parse('2026-12-16 08:00:00'),
        ];

        $first = $cache->remember($farmId, 'regression', $compute);
        $second = $cache->remember($farmId, 'regression', fn () => $this->fail('La seconde lecture doit venir du cache.'));

        $this->assertSame($first, $second);
        $this->assertSame([['name' => 'Provende croissance', 'quantity' => '12.500']], $second['items']);
    }
}
