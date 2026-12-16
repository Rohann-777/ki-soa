<?php

namespace App\Http\Requests\Admin;

use App\Enums\FarmStatus;
use App\Enums\FarmType;
use App\Enums\UserRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Création et modification d'une exploitation par l'administrateur.
 * L'autorisation (rôle admin) est assurée par le middleware du groupe de routes.
 */
class FarmRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->isAdmin();
    }

    public function rules(): array
    {
        $required = $this->isMethod('post') ? 'required' : 'sometimes';
        $farm = $this->route('farm');

        return [
            'name' => [$required, 'string', 'max:120'],
            'location' => [$required, 'string', 'max:160'],
            'type' => [$required, Rule::enum(FarmType::class)],
            'capacity' => [$required, 'integer', 'min:1', 'max:1000000'],
            'status' => ['sometimes', Rule::enum(FarmStatus::class)],
            'target_coverage_days' => ['sometimes', 'integer', 'min:1', 'max:180'],
            // Le responsable doit être un responsable actif de CETTE exploitation.
            'manager_id' => $farm
                ? ['nullable', 'integer', Rule::exists('users', 'id')
                    ->where('farm_id', $farm->id)
                    ->where('role', UserRole::Manager->value)
                    ->where('is_active', true)]
                : ['prohibited'],
        ];
    }

    public function messages(): array
    {
        return [
            'manager_id.exists' => 'Le responsable doit être un responsable actif de cette exploitation.',
            'manager_id.prohibited' => 'Créez d\'abord l\'exploitation, puis son compte responsable, avant de le désigner.',
        ];
    }
}
