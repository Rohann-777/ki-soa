<?php

namespace App\Http\Requests\Production;

use App\Models\Production;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Création (POST) et modification (PUT/PATCH) d'une production.
 */
class ProductionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->isMethod('post')
            ? $this->user()->can('create', Production::class)
            : $this->user()->can('update', $this->route('production'));
    }

    public function rules(): array
    {
        $required = $this->isMethod('post') ? 'required' : 'sometimes';

        return [
            'name' => [$required, 'string', 'max:120',
                Rule::unique('productions', 'name')->where('farm_id', $this->user()->farm_id)->ignore($this->route('production'))],
            'unit' => [$required, 'string', 'max:20'],
            'description' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
