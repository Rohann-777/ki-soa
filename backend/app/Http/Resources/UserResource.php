<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Représentation JSON d'un utilisateur. Le mot de passe et le remember_token
 * n'apparaissent jamais ; le téléphone est renvoyé déchiffré.
 *
 * @mixin User
 */
class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'phone' => $this->phone,
            'role' => [
                'value' => $this->role->value,
                'label' => $this->role->label(),
            ],
            'is_active' => $this->is_active,
            'farm' => $this->whenLoaded('farm', fn () => $this->farm ? [
                'id' => $this->farm->id,
                'name' => $this->farm->name,
            ] : null),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
