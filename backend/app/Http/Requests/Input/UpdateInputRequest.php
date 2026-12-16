<?php

namespace App\Http\Requests\Input;

use App\Enums\InputCategory;
use App\Models\Input;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * La quantité disponible n'est pas modifiable ici : le stock ne change que
 * par un mouvement (réception, sortie, ajustement, distribution).
 */
class UpdateInputRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('input'));
    }

    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:120',
                Rule::unique('inputs', 'name')->where('farm_id', $this->user()->farm_id)->ignore($this->route('input'))],
            'category' => ['sometimes', 'required', Rule::enum(InputCategory::class)],
            'unit' => ['sometimes', 'required', 'string', 'max:20'],
            'alert_threshold' => ['sometimes', 'numeric', 'decimal:0,3', 'min:0', 'max:9999999'],
            'unit_price' => ['sometimes', 'numeric', 'decimal:0,2', 'min:0', 'max:999999999'],
            'package_size' => ['sometimes', 'nullable', 'numeric', 'decimal:0,3', 'gt:0', 'max:100000'],
            'lead_time_days' => ['sometimes', 'integer', 'min:0', 'max:180'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * Règles qui dépendent de l'état de l'intrant en base.
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                /** @var Input $input */
                $input = $this->route('input');

                $changesNature = ($this->has('unit') && $this->input('unit') !== $input->unit)
                    || ($this->has('category') && $this->input('category') !== $input->category->value);

                if ($changesNature && $input->stockMovements()->exists()) {
                    $validator->errors()->add('unit', "L'unité et la catégorie ne peuvent plus changer : des mouvements de stock existent déjà.");
                }

                $category = $this->input('category', $input->category->value);
                $unit = $this->input('unit', $input->unit);

                if ($category === InputCategory::Feed->value && $unit !== 'kg') {
                    $validator->errors()->add('unit', 'Un aliment se gère en kilogrammes : utilisez l\'unité « kg ».');
                }
            },
        ];
    }
}
