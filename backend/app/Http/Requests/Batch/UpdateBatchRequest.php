<?php

namespace App\Http\Requests\Batch;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Seules les informations descriptives se modifient ici. Le statut change par
 * les actions dédiées (start, complete, cancel) ; l'effectif change par les
 * sorties d'animaux ; le bâtiment ne change pas (capacité).
 */
class UpdateBatchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('batch'));
    }

    public function rules(): array
    {
        return [
            'code' => ['sometimes', 'required', 'string', 'max:30', 'regex:/^[A-Z0-9-]+$/',
                Rule::unique('batches', 'code')->where('farm_id', $this->user()->farm_id)->ignore($this->route('batch'))],
            'expected_end_on' => ['sometimes', 'required', 'date', 'after:'.$this->route('batch')->started_on->toDateString()],
            'initial_avg_weight_kg' => ['sometimes', 'nullable', 'numeric', 'decimal:0,2', 'gt:0', 'max:400'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('code')) {
            $this->merge(['code' => strtoupper(trim((string) $this->input('code')))]);
        }
    }
}
