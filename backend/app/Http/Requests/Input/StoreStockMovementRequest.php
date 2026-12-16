<?php

namespace App\Http\Requests\Input;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Mouvement manuel sur un intrant :
 *  - entry      : réception de "quantity" (achat), au prix "unit_price" ;
 *  - exit       : sortie de "quantity" (perte, casse…), motif obligatoire ;
 *  - adjustment : inventaire, "quantity" = quantité comptée, motif obligatoire.
 *
 * La date n'est pas fournie par le client : le mouvement est daté par le
 * serveur, pour qu'on ne puisse pas antidater une écriture du journal.
 */
class StoreStockMovementRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('recordMovement', $this->route('input'));
    }

    public function rules(): array
    {
        $minimum = $this->input('type') === 'adjustment' ? 'min:0' : 'gt:0';

        return [
            'type' => ['required', 'in:entry,exit,adjustment'],
            'quantity' => ['required', 'numeric', 'decimal:0,3', $minimum, 'max:9999999'],
            'unit_price' => ['nullable', 'prohibited_unless:type,entry', 'numeric', 'decimal:0,2', 'min:0', 'max:999999999'],
            'reason' => ['nullable', 'required_if:type,exit,adjustment', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'reason.required_if' => 'Indiquez le motif de la sortie ou de l\'ajustement.',
            'unit_price.prohibited_unless' => 'Le prix unitaire ne concerne que les réceptions.',
        ];
    }
}
