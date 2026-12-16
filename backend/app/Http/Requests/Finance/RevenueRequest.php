<?php

namespace App\Http\Requests\Finance;

use App\Enums\RevenueCategory;
use App\Models\Revenue;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Recette saisie manuellement (vente de fumier, prestation…).
 * Les ventes d'animaux passent par les sorties de lot.
 */
class RevenueRequest extends FormRequest
{
    public function authorize(): Response
    {
        return $this->isMethod('post')
            ? Gate::inspect('create', Revenue::class)
            : Gate::inspect('update', $this->route('revenue'));
    }

    public function rules(): array
    {
        $required = $this->isMethod('post') ? 'required' : 'sometimes';

        return [
            'category' => [$required, Rule::enum(RevenueCategory::class)],
            'label' => [$required, 'string', 'max:160'],
            'amount' => [$required, 'numeric', 'decimal:0,2', 'gt:0', 'max:9999999999'],
            'received_on' => [$required, 'date', 'before_or_equal:today'],
            'batch_id' => ['nullable', 'integer', Rule::exists('batches', 'id')->where('farm_id', $this->user()->farm_id)],
        ];
    }
}
