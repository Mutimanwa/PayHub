<?php

/**
 * Requête de validation pour la création d'une permission
 */

namespace App\Application\Http\Requests\RolePermission;

use Illuminate\Foundation\Http\FormRequest;

class CreatePermissionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100', 'unique:permissions'],
            'description' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Le nom de la permission est requis.',
            'name.unique' => 'Ce nom de permission est déjà utilisé.',
            'name.max' => 'Le nom ne doit pas dépasser 100 caractères.',
            'description.max' => 'La description ne doit pas dépasser 500 caractères.',
        ];
    }
}
