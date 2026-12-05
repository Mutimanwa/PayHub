<?php

/**
 * Requête de validation pour l'annulation d'un remboursement
 */

namespace App\Application\Http\Requests\Refund;

use Illuminate\Foundation\Http\FormRequest;

class CancelRefundRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'reason' => ['nullable', 'string', 'max:500'],
        ];
    }
}
