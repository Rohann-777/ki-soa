<?php

namespace App\Models;

use App\Enums\FarmStatus;
use App\Enums\FarmType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Exploitation porcine : le "locataire" (tenant) de la plateforme SaaS.
 */
#[Fillable(['name', 'location', 'type', 'capacity', 'manager_id', 'status', 'target_coverage_days'])]
class Farm extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'type' => FarmType::class,
            'status' => FarmStatus::class,
            'capacity' => 'integer',
            'target_coverage_days' => 'integer',
        ];
    }

    public function manager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'manager_id');
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function buildings(): HasMany
    {
        return $this->hasMany(Building::class);
    }

    public function productions(): HasMany
    {
        return $this->hasMany(Production::class);
    }

    public function batches(): HasMany
    {
        return $this->hasMany(Batch::class);
    }

    public function inputs(): HasMany
    {
        return $this->hasMany(Input::class);
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class);
    }

    public function revenues(): HasMany
    {
        return $this->hasMany(Revenue::class);
    }
}
