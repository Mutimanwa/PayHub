<?php

/**
 * Requête de validation pour la création d'une notification
 */

namespace App\Application\Http\Requests\Notification;

use App\Shared\Enums\NotificationChannel;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CreateNotificationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'type' => ['required', 'string'],
            'channel' => ['required', 'string', Rule::in(array_column(NotificationChannel::cases(), 'value'))],
            'recipient' => ['required', 'string', 'max:255'],
            'subject' => ['nullable', 'string', 'max:255'],
            'message' => ['required', 'string'],
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
            'payment_id' => ['nullable', 'integer', 'exists:payments,id'],
        ];
    }

    public function messages(): array
    {
        return [
            'type.required' => 'Le type de notification est requis.',
            'channel.required' => 'Le canal est requis.',
            'channel.in' => 'Le canal n\'est pas valide.',
            'recipient.required' => 'Le destinataire est requis.',
            'message.required' => 'Le message est requis.',
            'user_id.exists' => 'L\'utilisateur spécifié n\'existe pas.',
            'payment_id.exists' => 'Le paiement spécifié n\'existe pas.',
        ];
    }
}
