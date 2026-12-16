<?php

namespace App\Http\Requests\Finance;

use App\Enums\ExpenseCategory;
use App\Models\Expense;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Dépense saisie manuellement (main-d'œuvre, énergie, transport…).
 */
class ExpenseRequest extends FormRequest
{
    /**
     * Gate::inspect() renvoie la réponse complète de la Policy : le message
     * de refus ("modifiez l'opération d'origine") parvient au client.
     */
    public function authorize(): Response
    {
        return $this->isMethod('post')
            ? Gate::inspect('create', Expense::class)
            : Gate::inspect('update', $this->route('expense'));
    }

    public function rules(): array
    {
        $required = $this->isMethod('post') ? 'required' : 'sometimes';

        return [
            'category' => [$required, Rule::enum(ExpenseCategory::class)],
            'label' => [$required, 'string', 'max:160'],
            'amount' => [$required, 'numeric', 'decimal:0,2', 'gt:0', 'max:9999999999'],
            'spent_on' => [$required, 'date', 'before_or_equal:today'],
            'batch_id' => ['nullable', 'integer', Rule::exists('batches', 'id')->where('farm_id', $this->user()->farm_id)],
        ];
    }
}
