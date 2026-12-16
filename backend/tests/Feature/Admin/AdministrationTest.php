<?php

namespace Tests\Feature\Admin;

use App\Models\Farm;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

class AdministrationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
    }

    public function test_ladministrateur_cree_une_exploitation_puis_son_responsable(): void
    {
        $this->actingAs($this->admin, 'sanctum');

        $farmId = $this->postJson('/api/admin/farms', [
            'name' => 'Ferme Fitiavana', 'location' => 'Betafo', 'type' => 'finish', 'capacity' => 150,
        ])->assertCreated()->assertJsonPath('data.status.value', 'active')->json('data.id');

        $managerId = $this->postJson('/api/admin/users', [
            'name' => 'Noro Ravelo', 'email' => 'noro@fitiavana.mg', 'password' => 'Fitiavana2026',
            'phone' => '+261 34 55 666 77', 'role' => 'manager', 'farm_id' => $farmId,
        ])->assertCreated()->assertJsonPath('data.role.value', 'manager')->json('data.id');

        $this->patchJson("/api/admin/farms/{$farmId}", ['manager_id' => $managerId])
            ->assertOk()
            ->assertJsonPath('data.manager.name', 'Noro Ravelo');
    }

    public function test_un_administrateur_na_pas_dexploitation_un_responsable_en_a_une(): void
    {
        $this->actingAs($this->admin, 'sanctum');

        $this->postJson('/api/admin/users', [
            'name' => 'X', 'email' => 'x@kisoa.mg', 'password' => 'Secret2026', 'role' => 'manager',
        ])->assertUnprocessable()->assertJsonValidationErrors('farm_id');

        $this->postJson('/api/admin/users', [
            'name' => 'Admin 2', 'email' => 'admin2@kisoa.mg', 'password' => 'Secret2026', 'role' => 'admin',
            'farm_id' => Farm::factory()->create()->id,
        ])->assertCreated()->assertJsonPath('data.farm', null);
    }

    public function test_le_role_change_mais_pas_lexploitation_ni_le_passage_admin(): void
    {
        $technician = User::factory()->technician()->create();

        $this->actingAs($this->admin, 'sanctum');

        $this->patchJson("/api/admin/users/{$technician->id}", ['role' => 'manager'])
            ->assertOk()->assertJsonPath('data.role.value', 'manager');
        $this->patchJson("/api/admin/users/{$technician->id}", ['role' => 'admin'])
            ->assertUnprocessable()->assertJsonValidationErrors('role');
        $this->patchJson("/api/admin/users/{$technician->id}", ['farm_id' => Farm::factory()->create()->id])
            ->assertUnprocessable()->assertJsonValidationErrors('farm_id');
    }

    public function test_la_desactivation_revoque_les_jetons(): void
    {
        $manager = User::factory()->manager()->create();
        $manager->createToken('angular');

        $this->actingAs($this->admin, 'sanctum')
            ->patchJson("/api/admin/users/{$manager->id}", ['is_active' => false])
            ->assertOk()
            ->assertJsonPath('data.is_active', false);

        $this->assertSame(0, PersonalAccessToken::where('tokenable_id', $manager->id)->count());
    }

    public function test_ladministrateur_ne_peut_pas_se_desactiver_lui_meme(): void
    {
        $this->actingAs($this->admin, 'sanctum')
            ->patchJson("/api/admin/users/{$this->admin->id}", ['is_active' => false])
            ->assertUnprocessable();
    }

    public function test_ladministration_est_interdite_au_personnel_des_exploitations(): void
    {
        $manager = User::factory()->manager()->create();

        $this->actingAs($manager, 'sanctum');

        $this->getJson('/api/admin/users')->assertForbidden();
        $this->postJson('/api/admin/farms', ['name' => 'X'])->assertForbidden();
    }

    public function test_la_vue_densemble_ne_contient_aucune_donnee_delevage(): void
    {
        User::factory()->manager()->create();
        User::factory()->technician()->inactive()->create();

        $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/admin/overview')
            ->assertOk()
            ->assertJsonPath('data.farms.active', 2)
            ->assertJsonPath('data.active_users.manager', 1)
            ->assertJsonPath('data.inactive_users', 1);
    }

    public function test_le_responsable_regle_la_couverture_cible_et_voit_son_equipe(): void
    {
        $manager = User::factory()->manager()->create(['name' => 'Haingo']);
        User::factory()->technician()->for($manager->farm)->create(['name' => 'Tojo']);
        User::factory()->technician()->create(['name' => 'Autre ferme']);

        $this->actingAs($manager, 'sanctum');

        $this->patchJson('/api/farm', ['target_coverage_days' => 21])
            ->assertOk()->assertJsonPath('data.target_coverage_days', 21);
        $this->getJson('/api/staff')->assertOk()->assertJsonCount(2, 'data');
    }
}
