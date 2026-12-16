<?php

namespace App\Http\Requests\Input;

use App\Enums\InputCategory;
use App\Models\Input;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreInputRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', Input::class);
    }

    public function rules(): array
    {
        $isFeed = $this->input('category') === InputCategory::Feed->value;

        return [
            'name' => ['required', 'string', 'max:120',
                Rule::unique('inputs', 'name')->where('farm_id', $this->user()->farm_id)],
            'category' => ['required', Rule::enum(InputCategory::class)],
            // Les rations et distributions sont exprimées en kg.
            'unit' => array_filter(['required', 'string', 'max:20', $isFeed ? Rule::in(['kg']) : null]),
            'alert_threshold' => ['nullable', 'numeric', 'decimal:0,3', 'min:0', 'max:9999999'],
            'unit_price' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:999999999'],
            'package_size' => ['nullable', 'numeric', 'decimal:0,3', 'gt:0', 'max:100000'],
            'lead_time_days' => ['nullable', 'integer', 'min:0', 'max:180'],
            'is_active' => ['sometimes', 'boolean'],
            // Stock présent le jour de la création : enregistré comme mouvement "initial".
            'initial_quantity' => ['nullable', 'numeric', 'decimal:0,3', 'min:0', 'max:9999999'],
        ];
    }

    public function messages(): array
    {
        return [
            'unit.in' => 'Un aliment se gère en kilogrammes : utilisez l\'unité « kg ».',
            'name.unique' => 'Un intrant porte déjà ce nom dans votre exploitation.',
        ];
    }
}
