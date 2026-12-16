<?php

namespace App\Http\Resources;

use App\Models\Building;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Building
 */
class BuildingResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'type' => ['value' => $this->type->value, 'label' => $this->type->label()],
            'capacity' => $this->capacity,
            'location' => $this->location,
            'state' => ['value' => $this->state->value, 'label' => $this->state->label()],
            'commissioned_on' => $this->commissioned_on?->toDateString(),
            'active_batches_count' => $this->whenCounted('active_batches'),
            // Permet à Angular d'afficher ou non les boutons. Ce n'est qu'un
            // confort d'interface : le serveur revérifie à chaque requête.
            'can' => [
                'update' => $request->user()?->can('update', $this->resource) ?? false,
                'delete' => $request->user()?->can('delete', $this->resource) ?? false,
            ],
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
