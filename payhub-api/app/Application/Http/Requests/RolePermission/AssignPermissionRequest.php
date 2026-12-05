<?php

/**
 * Requête de validation pour l'assignation d'une permission
 */

namespace App\Application\Http\Requests\RolePermission;

use Illuminate\Foundation\Http\FormRequest;

class AssignPermissionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'role_id' => ['required', 'integer', 'exists:roles,id'],
            'permission_id' => ['required', 'integer', 'exists:permissions,id'],
        ];
    }

    public function messages(): array
    {
        return [
            'role_id.required' => 'L\'ID du rôle est requis.',
            'role_id.exists' => 'Le rôle spécifié n\'existe pas.',
            'permission_id.required' => 'L\'ID de la permission est requis.',
            'permission_id.exists' => 'La permission spécifiée n\'existe pas.',
        ];
    }
}
