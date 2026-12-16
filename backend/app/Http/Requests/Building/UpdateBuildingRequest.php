<?php

namespace App\Http\Requests\Building;

use App\Enums\BuildingState;
use App\Enums\BuildingType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Mise à jour partielle : seuls les champs envoyés sont validés ("sometimes").
 */
class UpdateBuildingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('building'));
    }

    public function rules(): array
    {
        return [
            'code' => [
                'sometimes', 'required', 'string', 'max:20', 'regex:/^[A-Z0-9-]+$/',
                Rule::unique('buildings', 'code')
                    ->where('farm_id', $this->user()->farm_id)
                    ->ignore($this->route('building')),
            ],
            'name' => ['sometimes', 'required', 'string', 'max:120'],
            'type' => ['sometimes', 'required', Rule::enum(BuildingType::class)],
            'capacity' => ['sometimes', 'required', 'integer', 'min:1', 'max:100000'],
            'location' => ['sometimes', 'nullable', 'string', 'max:160'],
            'state' => ['sometimes', 'required', Rule::enum(BuildingState::class)],
            'commissioned_on' => ['sometimes', 'nullable', 'date', 'before_or_equal:today'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('code')) {
            $this->merge(['code' => strtoupper(trim((string) $this->input('code')))]);
        }
    }

    public function messages(): array
    {
        return [
            'code.regex' => 'Le code ne peut contenir que des lettres majuscules, des chiffres et des tirets.',
            'code.unique' => 'Ce code est déjà utilisé par un autre bâtiment de votre exploitation.',
        ];
    }
}
