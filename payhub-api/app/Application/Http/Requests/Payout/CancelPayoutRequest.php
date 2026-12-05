<?php

/**
 * Requête de validation pour l'annulation d'un retrait
 */

namespace App\Application\Http\Requests\Payout;

use Illuminate\Foundation\Http\FormRequest;

class CancelPayoutRequest extends FormRequest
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
