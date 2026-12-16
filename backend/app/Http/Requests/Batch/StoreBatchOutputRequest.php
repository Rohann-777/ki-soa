<?php

namespace App\Http\Requests\Batch;

use App\Enums\BatchOutputType;
use App\Enums\RevenueCategory;
use App\Models\BatchOutput;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreBatchOutputRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', [BatchOutput::class, $this->input('type')]);
    }

    public function rules(): array
    {
        return [
            'type' => ['required', Rule::enum(BatchOutputType::class)],
            'head_count' => ['required', 'integer', 'min:1', 'max:10000'],
            'total_weight_kg' => ['nullable', 'required_if:type,sale', 'numeric', 'decimal:0,3', 'gt:0', 'max:1000000'],
            'occurred_on' => ['required', 'date', 'before_or_equal:today'],
            // Pour une mortalité, la cause ou les symptômes observés sont exigés.
            'notes' => ['nullable', 'required_if:type,mortality', 'string', 'max:1000'],
            'sale_amount' => ['nullable', 'required_if:type,sale', 'prohibited_unless:type,sale', 'numeric', 'decimal:0,2', 'gt:0'],
            'revenue_category' => ['nullable', 'prohibited_unless:type,sale', Rule::enum(RevenueCategory::class)],
        ];
    }

    public function messages(): array
    {
        return [
            'notes.required_if' => 'Indiquez la cause ou les symptômes observés.',
            'sale_amount.required_if' => 'Indiquez le montant de la vente.',
            'total_weight_kg.required_if' => 'Indiquez le poids total vendu.',
        ];
    }
}
