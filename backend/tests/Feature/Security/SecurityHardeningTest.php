<?php

namespace Tests\Feature\Security;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

/**
 * Corrections issues de la relecture de sécurité : chaque test reproduit
 * le défaut constaté sur l'API avant correction.
 */
class SecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_un_invite_recoit_401_meme_sans_entete_json(): void
    {
        // Avant : redirection vers une route "login" inexistante → 500 + pile d'appels.
        $this->get('/api/dashboard')
            ->assertUnauthorized()
            ->assertJsonPath('message', 'Unauthenticated.')
            ->assertJsonMissingPath('trace');
    }

    public function test_une_date_illisible_dans_un_filtre_renvoie_422(): void
    {
        $this->actingAs(User::factory()->manager()->create(), 'sanctum');

        // Avant : erreur d'analyse de date → 500.
        foreach (['activities', 'feed-distributions', 'expenses', 'revenues'] as $list) {
            $this->getJson("/api/{$list}?from=abc")
                ->assertUnprocessable()
                ->assertJsonValidationErrors('from');
        }

        $this->getJson('/api/activities?from=2026-12-10&to=2026-12-01')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('to');
    }

    public function test_les_essais_sur_de_nombreux_comptes_depuis_une_ip_sont_limites(): void
    {
        // Avant : 5 essais par compte seulement → essais illimités sur des comptes différents.
        for ($i = 1; $i <= 20; $i++) {
            $this->postJson('/api/auth/login', ['email' => "cible{$i}@audit.test", 'password' => 'Kisoa2026!'])
                ->assertUnprocessable();
        }

        $this->postJson('/api/auth/login', ['email' => 'cible21@audit.test', 'password' => 'Kisoa2026!'])
            ->assertStatus(429);
    }

    public function test_un_nouveau_mot_de_passe_revoque_les_anciens_jetons(): void
    {
        $admin = User::factory()->admin()->create();
        $technician = User::factory()->technician()->create();
        $technician->createToken('telephone');
        $technician->createToken('ordinateur');

        // Avant : les jetons émis avec l'ancien mot de passe restaient valides.
        $this->actingAs($admin, 'sanctum')
            ->patchJson("/api/admin/users/{$technician->id}", ['password' => 'Nouveau2026x'])
            ->assertOk();

        $this->assertSame(0, PersonalAccessToken::where('tokenable_id', $technician->id)->count());
    }

    public function test_seule_linterface_kisoa_est_autorisee_par_cors(): void
    {
        $preflight = fn (string $origin) => $this->withHeaders([
            'Origin' => $origin,
            'Access-Control-Request-Method' => 'GET',
            'Access-Control-Request-Headers' => 'authorization',
        ])->options('/api/dashboard');

        // Avant : Access-Control-Allow-Origin: * pour n'importe quel site.
        // Maintenant l'en-tête ne nomme que l'interface Ki'soa : un site tiers
        // ne reçoit jamais sa propre origine, donc le navigateur le bloque.
        $foreign = $preflight('https://site-malveillant.example')->headers->get('Access-Control-Allow-Origin');
        $this->assertNotContains($foreign, ['*', 'https://site-malveillant.example']);
        $this->assertSame('http://localhost:4200', $preflight('http://localhost:4200')->headers->get('Access-Control-Allow-Origin'));
    }

    public function test_le_jeu_de_demonstration_est_refuse_en_production(): void
    {
        $this->app['env'] = 'production';

        $this->artisan('db:seed', ['--force' => true])
            ->expectsOutputToContain('refusé en production');

        $this->assertSame(0, User::count());
    }
}
