<?php

namespace App\Http\Requests\Feeding;

use App\Models\FeedDistribution;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreFeedDistributionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', FeedDistribution::class);
    }

    public function rules(): array
    {
        $farmId = $this->user()->farm_id;

        return [
            // exists limité à l'exploitation : un identifiant d'une autre
            // exploitation est traité comme inexistant.
            'batch_id' => ['required', 'integer', Rule::exists('batches', 'id')->where('farm_id', $farmId)],
            'input_id' => ['required', 'integer', Rule::exists('inputs', 'id')->where('farm_id', $farmId)],
            'quantity_kg' => ['required', 'numeric', 'decimal:0,3', 'gt:0', 'max:100000'],
            'distributed_at' => ['nullable', 'date', 'before_or_equal:now'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'batch_id.exists' => 'Ce lot est introuvable dans votre exploitation.',
            'input_id.exists' => 'Cet aliment est introuvable dans votre exploitation.',
        ];
    }
}
