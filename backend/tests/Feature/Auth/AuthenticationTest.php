<?php

namespace Tests\Feature\Auth;

use App\Models\Farm;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_un_utilisateur_obtient_un_jeton_avec_des_identifiants_valides(): void
    {
        $user = User::factory()->manager()->create(['email' => 'hery@kisoa.mg']);

        $response = $this->postJson('/api/auth/login', [
            'email' => 'hery@kisoa.mg',
            'password' => 'password',
        ]);

        $response->assertOk()
            ->assertJsonStructure(['token', 'token_type', 'expires_at', 'user' => ['id', 'email', 'role', 'farm']])
            ->assertJsonPath('user.id', $user->id)
            ->assertJsonPath('user.role.value', 'manager');

        $this->assertSame(1, $user->tokens()->count());
    }

    public function test_un_mauvais_mot_de_passe_est_refuse_sans_preciser_la_cause(): void
    {
        User::factory()->create(['email' => 'hery@kisoa.mg']);

        $this->postJson('/api/auth/login', ['email' => 'hery@kisoa.mg', 'password' => 'faux'])
            ->assertStatus(422)
            ->assertJsonPath('errors.email.0', 'Identifiants invalides.');

        // Même réponse pour un compte inexistant.
        $this->postJson('/api/auth/login', ['email' => 'inconnu@kisoa.mg', 'password' => 'faux'])
            ->assertStatus(422)
            ->assertJsonPath('errors.email.0', 'Identifiants invalides.');
    }

    public function test_un_compte_desactive_ne_peut_pas_se_connecter(): void
    {
        User::factory()->inactive()->create(['email' => 'hery@kisoa.mg']);

        $this->postJson('/api/auth/login', ['email' => 'hery@kisoa.mg', 'password' => 'password'])
            ->assertForbidden();
    }

    public function test_un_compte_dune_exploitation_suspendue_ne_peut_pas_se_connecter(): void
    {
        $farm = Farm::factory()->suspended()->create();
        User::factory()->for($farm)->create(['email' => 'hery@kisoa.mg']);

        $this->postJson('/api/auth/login', ['email' => 'hery@kisoa.mg', 'password' => 'password'])
            ->assertForbidden();
    }

    public function test_les_tentatives_de_connexion_sont_limitees(): void
    {
        User::factory()->create(['email' => 'hery@kisoa.mg']);

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/auth/login', ['email' => 'hery@kisoa.mg', 'password' => 'faux'])
                ->assertStatus(422);
        }

        $this->postJson('/api/auth/login', ['email' => 'hery@kisoa.mg', 'password' => 'password'])
            ->assertStatus(429);
    }

    public function test_le_profil_exige_un_jeton(): void
    {
        $this->getJson('/api/auth/me')->assertUnauthorized();
    }

    public function test_le_profil_renvoie_lutilisateur_connecte_avec_son_telephone_dechiffre(): void
    {
        $user = User::factory()->create(['phone' => '+261 34 11 222 33']);
        $token = $user->createToken('test')->plainTextToken;

        $this->withToken($token)->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonPath('data.id', $user->id)
            ->assertJsonPath('data.phone', '+261 34 11 222 33')
            ->assertJsonMissingPath('data.password');
    }

    public function test_un_jeton_existant_est_refuse_apres_desactivation_du_compte(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('test')->plainTextToken;

        $user->forceFill(['is_active' => false])->save();

        $this->withToken($token)->getJson('/api/auth/me')->assertForbidden();
    }

    public function test_la_deconnexion_revoque_le_jeton(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('test')->plainTextToken;

        $this->withToken($token)->postJson('/api/auth/logout')->assertNoContent();

        $this->assertSame(0, PersonalAccessToken::count());
    }
}
