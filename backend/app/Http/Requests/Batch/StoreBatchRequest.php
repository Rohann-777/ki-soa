<?php

namespace App\Http\Requests\Batch;

use App\Models\Batch;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreBatchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', Batch::class);
    }

    public function rules(): array
    {
        $farmId = $this->user()->farm_id;

        return [
            'code' => ['required', 'string', 'max:30', 'regex:/^[A-Z0-9-]+$/',
                Rule::unique('batches', 'code')->where('farm_id', $farmId)],
            'building_id' => ['required', 'integer', Rule::exists('buildings', 'id')->where('farm_id', $farmId)],
            'production_id' => ['required', 'integer', Rule::exists('productions', 'id')->where('farm_id', $farmId)],
            'started_on' => ['required', 'date'],
            'expected_end_on' => ['required', 'date', 'after:started_on'],
            // Un lot naît planifié ou directement en cours (bande déjà présente).
            'status' => ['sometimes', Rule::in(['planned', 'active'])],
            'initial_headcount' => ['required', 'integer', 'min:1', 'max:10000'],
            'initial_avg_weight_kg' => ['nullable', 'numeric', 'decimal:0,2', 'gt:0', 'max:400'],
            'notes' => ['nullable', 'string', 'max:2000'],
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
            'code.unique' => 'Ce code de lot est déjà utilisé dans votre exploitation.',
            'expected_end_on.after' => 'La fin prévue doit être postérieure au début du lot.',
        ];
    }
}
