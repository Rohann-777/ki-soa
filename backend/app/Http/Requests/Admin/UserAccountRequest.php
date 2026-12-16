<?php

namespace App\Http\Requests\Admin;

use App\Enums\UserRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * Création (POST) et modification (PATCH) d'un compte par l'administrateur.
 *
 * Règles de cohérence :
 *  - un administrateur n'appartient à aucune exploitation ;
 *  - un responsable ou un technicien appartient à une exploitation ;
 *  - l'exploitation d'un compte ne change pas après sa création (son
 *    historique y est rattaché) ; on ne passe pas d'un rôle d'exploitation
 *    au rôle administrateur.
 */
class UserAccountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->isAdmin();
    }

    public function rules(): array
    {
        $user = $this->route('user');

        if ($user === null) {
            return [
                'name' => ['required', 'string', 'max:120'],
                'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
                'password' => ['required', 'string', Password::min(8)->letters()->numbers()],
                'phone' => ['nullable', 'string', 'regex:/^\+?[0-9 ]{8,20}$/'],
                'role' => ['required', Rule::enum(UserRole::class)],
                'farm_id' => ['exclude_if:role,admin', 'required', 'integer', 'exists:farms,id'],
                'is_active' => ['sometimes', 'boolean'],
            ];
        }

        $allowedRoles = $user->isAdmin()
            ? [UserRole::Admin->value]
            : [UserRole::Manager->value, UserRole::Technician->value];

        return [
            'name' => ['sometimes', 'required', 'string', 'max:120'],
            'email' => ['sometimes', 'required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user)],
            'password' => ['sometimes', 'required', 'string', Password::min(8)->letters()->numbers()],
            'phone' => ['sometimes', 'nullable', 'string', 'regex:/^\+?[0-9 ]{8,20}$/'],
            'role' => ['sometimes', 'required', Rule::in($allowedRoles)],
            'farm_id' => ['prohibited'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'farm_id.prohibited' => 'L\'exploitation d\'un compte ne peut pas être changée : créez un nouveau compte.',
            'role.in' => 'Ce changement de rôle n\'est pas autorisé pour ce compte.',
            'phone.regex' => 'Le téléphone ne doit contenir que des chiffres, des espaces et un « + » initial.',
        ];
    }
}
