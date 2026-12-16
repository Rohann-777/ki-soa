<?php

namespace App\Http\Controllers\Api;

use App\Enums\ActivityType;
use App\Enums\BatchOutputType;
use App\Enums\BatchStatus;
use App\Enums\BuildingState;
use App\Enums\BuildingType;
use App\Enums\ExpenseCategory;
use App\Enums\FarmStatus;
use App\Enums\FarmType;
use App\Enums\ForecastMethod;
use App\Enums\InputCategory;
use App\Enums\RevenueCategory;
use App\Enums\StockMovementType;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/options : listes de valeurs (value + libellé français) issues des
 * enums PHP. L'interface ne duplique pas ces listes : les enums restent la
 * seule source de vérité.
 */
class OptionsController extends Controller
{
    private const ENUMS = [
        'farm_types' => FarmType::class,
        'farm_statuses' => FarmStatus::class,
        'user_roles' => UserRole::class,
        'building_types' => BuildingType::class,
        'building_states' => BuildingState::class,
        'batch_statuses' => BatchStatus::class,
        'batch_output_types' => BatchOutputType::class,
        'activity_types' => ActivityType::class,
        'input_categories' => InputCategory::class,
        'stock_movement_types' => StockMovementType::class,
        'expense_categories' => ExpenseCategory::class,
        'revenue_categories' => RevenueCategory::class,
        'forecast_methods' => ForecastMethod::class,
    ];

    public function __invoke(): JsonResponse
    {
        $options = array_map(
            fn (string $enum) => array_map(fn ($case) => ['value' => $case->value, 'label' => $case->label()], $enum::cases()),
            self::ENUMS,
        );

        return response()->json(['data' => $options]);
    }
}
