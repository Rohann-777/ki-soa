<?php

namespace App\Http\Requests\Ration;

use App\Enums\BatchStatus;
use App\Enums\InputCategory;
use App\Models\Batch;
use App\Models\Ration;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * POST /api/batches/{batch}/rations et PUT|PATCH /api/rations/{ration}.
 */
class RationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->isMethod('post')
            ? $this->user()->can('create', Ration::class)
            : $this->user()->can('update', $this->route('ration'));
    }

    /** Le lot concerné : celui de l'URL (création) ou celui de la ration (modification). */
    private function batch(): Batch
    {
        return $this->route('batch') ?? $this->route('ration')->batch;
    }

    public function rules(): array
    {
        $required = $this->isMethod('post') ? 'required' : 'sometimes';

        return [
            // Seul un aliment de l'exploitation peut figurer dans une ration.
            'input_id' => [$required, 'integer', Rule::exists('inputs', 'id')
                ->where('farm_id', $this->user()->farm_id)
                ->where('category', InputCategory::Feed->value)],
            'kg_per_head_per_day' => [$required, 'numeric', 'decimal:0,3', 'gt:0', 'max:10'],
            'starts_on' => [$required, 'date', 'after_or_equal:'.$this->batch()->started_on->toDateString()],
            'ends_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $batch = $this->batch();
                /** @var Ration|null $current */
                $current = $this->route('ration');

                if (in_array($batch->status, [BatchStatus::Completed, BatchStatus::Cancelled], true)) {
                    $validator->errors()->add('batch', "Le lot {$batch->code} est {$batch->status->label()} : son plan d'alimentation est figé.");

                    return;
                }

                $inputId = $this->input('input_id', $current?->input_id);
                $start = $this->input('starts_on', $current?->starts_on?->toDateString());
                $end = $this->has('ends_on') ? $this->input('ends_on') : $current?->ends_on?->toDateString();

                // Deux périodes [a1, b1] et [a2, b2] se chevauchent si a1 <= b2 et a2 <= b1
                // (une fin nulle signifie "sans fin").
                $overlaps = $batch->rations()
                    ->where('input_id', $inputId)
                    ->when($current, fn ($q) => $q->whereKeyNot($current->id))
                    ->when($end, fn ($q) => $q->whereDate('starts_on', '<=', $end))
                    ->where(fn ($q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', $start))
                    ->exists();

                if ($overlaps) {
                    $validator->errors()->add('starts_on', 'Une ration de cet aliment existe déjà sur cette période pour ce lot.');
                }
            },
        ];
    }
}
