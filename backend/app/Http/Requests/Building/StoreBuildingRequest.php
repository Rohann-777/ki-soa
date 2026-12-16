<?php

namespace App\Http\Requests\Building;

use App\Enums\BuildingState;
use App\Enums\BuildingType;
use App\Models\Building;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreBuildingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', Building::class);
    }

    public function rules(): array
    {
        return [
            'code' => [
                'required', 'string', 'max:20', 'regex:/^[A-Z0-9-]+$/',
                // Unique uniquement dans l'exploitation de l'utilisateur.
                Rule::unique('buildings', 'code')->where('farm_id', $this->user()->farm_id),
            ],
            'name' => ['required', 'string', 'max:120'],
            'type' => ['required', Rule::enum(BuildingType::class)],
            'capacity' => ['required', 'integer', 'min:1', 'max:100000'],
            'location' => ['nullable', 'string', 'max:160'],
            'state' => ['sometimes', Rule::enum(BuildingState::class)],
            'commissioned_on' => ['nullable', 'date', 'before_or_equal:today'],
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
