<?php

namespace App\Models;

use App\Enums\FarmStatus;
use App\Enums\UserRole;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

/*
 * farm_id, role et is_active ne sont volontairement pas "fillable" :
 * sinon un utilisateur pourrait s'attribuer le rôle admin ou changer
 * d'exploitation en ajoutant ces champs à une requête (mass assignment).
 * Seul l'administrateur les modifie, par affectation explicite.
 */
#[Fillable(['name', 'email', 'password', 'phone'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => UserRole::class,
            'is_active' => 'boolean',
            // Chiffré en AES-256-CBC (clé APP_KEY) à l'écriture,
            // déchiffré automatiquement à la lecture.
            'phone' => 'encrypted',
        ];
    }

    public function farm(): BelongsTo
    {
        return $this->belongsTo(Farm::class);
    }

    public function activities(): HasMany
    {
        return $this->hasMany(Activity::class);
    }

    public function feedDistributions(): HasMany
    {
        return $this->hasMany(FeedDistribution::class);
    }

    public function isAdmin(): bool
    {
        return $this->role === UserRole::Admin;
    }

    public function isManager(): bool
    {
        return $this->role === UserRole::Manager;
    }

    public function isTechnician(): bool
    {
        return $this->role === UserRole::Technician;
    }

    /**
     * L'utilisateur appartient-il à la même exploitation que cette donnée ?
     * Utilisé par les Policies (contrôle objet par objet).
     */
    public function sharesFarmWith(Model $model): bool
    {
        return $this->farm_id !== null && (int) $this->farm_id === (int) $model->farm_id;
    }

    /** Responsable ou technicien : personnel d'une exploitation. */
    public function isFarmStaff(): bool
    {
        return $this->isManager() || $this->isTechnician();
    }

    /**
     * Un compte peut utiliser la plateforme s'il est actif et, sauf pour
     * l'administrateur, si son exploitation est elle-même active.
     */
    public function canAccessPlatform(): bool
    {
        if (! $this->is_active) {
            return false;
        }

        return $this->isAdmin() || $this->farm?->status === FarmStatus::Active;
    }
}
