<?php

namespace App\Http\Requests\Activity;

use App\Enums\ActivityType;
use App\Models\Activity;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * POST /api/activities et PUT|PATCH /api/activities/{activity}.
 */
class ActivityRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->isMethod('post')
            ? $this->user()->can('create', Activity::class)
            : $this->user()->can('update', $this->route('activity'));
    }

    public function rules(): array
    {
        $farmId = $this->user()->farm_id;
        $creating = $this->isMethod('post');
        $required = $creating ? 'required' : 'sometimes';

        return [
            // Une activité ne change pas de lot après coup.
            'batch_id' => $creating
                ? ['required', 'integer', Rule::exists('batches', 'id')->where('farm_id', $farmId)]
                : ['prohibited'],
            // Personne qui a réalisé l'activité (par défaut : l'utilisateur connecté).
            'user_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('farm_id', $farmId)->where('is_active', true)],
            'type' => [$required, Rule::enum(ActivityType::class)],
            'performed_at' => [$required, 'date', 'before_or_equal:now'],
            'description' => ['nullable', 'string', 'max:2000'],
            'cost' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:999999999'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                $userId = $this->input('user_id');

                // Un technicien ne saisit qu'en son propre nom.
                if ($userId && $this->user()->isTechnician() && (int) $userId !== (int) $this->user()->id) {
                    $validator->errors()->add('user_id', 'Vous ne pouvez enregistrer une activité qu\'en votre nom.');
                }
            },
        ];
    }

    public function messages(): array
    {
        return [
            'batch_id.exists' => 'Ce lot est introuvable dans votre exploitation.',
            'batch_id.prohibited' => 'Une activité ne peut pas être déplacée vers un autre lot.',
            'user_id.exists' => 'Cet utilisateur n\'est pas un membre actif de votre exploitation.',
        ];
    }
}
