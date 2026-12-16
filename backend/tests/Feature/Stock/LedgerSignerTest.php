<?php

namespace Tests\Feature\Stock;

use App\Enums\StockMovementType;
use App\Models\StockMovement;
use App\Services\Stock\LedgerSigner;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class LedgerSignerTest extends TestCase
{
    private function movement(array $overrides = []): StockMovement
    {
        return (new StockMovement)->forceFill(array_merge([
            'farm_id' => 1,
            'input_id' => 7,
            'batch_id' => 3,
            'user_id' => 2,
            'type' => StockMovementType::Consumption,
            'quantity' => '-25.000',
            'stock_before' => '480.000',
            'stock_after' => '455.000',
            'unit_price' => null,
            'reason' => 'Distribution au lot LOT-2026-04',
            'moved_at' => Carbon::parse('2026-12-10 07:30:00'),
            'previous_hash' => StockMovement::GENESIS_HASH,
        ], $overrides));
    }

    public function test_le_sceau_est_un_hmac_sha256_deterministe(): void
    {
        $signer = app(LedgerSigner::class);

        $seal = $signer->seal($this->movement());

        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $seal);
        $this->assertSame($seal, $signer->seal($this->movement()));
        // Même valeur écrite autrement : même sceau grâce à la normalisation.
        $this->assertSame($seal, $signer->seal($this->movement(['quantity' => -25, 'stock_before' => '480'])));
    }

    public static function alterations(): array
    {
        return [
            'quantité' => ['quantity', '-2.000'],
            'stock après' => ['stock_after', '478.000'],
            'lot' => ['batch_id', 4],
            'utilisateur' => ['user_id', 9],
            'exploitation' => ['farm_id', 2],
            'type' => ['type', StockMovementType::Exit],
            'motif' => ['reason', 'Autre motif'],
            'date' => ['moved_at', Carbon::parse('2026-12-10 07:30:01')],
            'chaînage' => ['previous_hash', str_repeat('f', 64)],
        ];
    }

    #[DataProvider('alterations')]
    public function test_toute_modification_dun_champ_invalide_le_sceau(string $champ, mixed $valeur): void
    {
        $signer = app(LedgerSigner::class);
        $movement = $this->movement();
        $movement->hash = $signer->seal($movement);

        $this->assertTrue($signer->isAuthentic($movement));

        $movement->{$champ} = $valeur;

        $this->assertFalse($signer->isAuthentic($movement));
    }

    public function test_sans_la_cle_on_ne_peut_pas_reproduire_le_sceau(): void
    {
        $autreCle = LedgerSigner::fromKey('base64:'.base64_encode(random_bytes(32)));

        $this->assertNotSame(
            app(LedgerSigner::class)->seal($this->movement()),
            $autreCle->seal($this->movement()),
        );
    }

    public function test_une_cle_absente_ou_trop_courte_est_refusee(): void
    {
        $this->expectException(RuntimeException::class);
        LedgerSigner::fromKey('base64:'.base64_encode('trop-courte'));
    }
}
