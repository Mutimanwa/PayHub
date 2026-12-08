<?php

/**
 * Requête de validation pour la création d'un template
 */

namespace App\Application\Http\Requests\Notification;

use App\Shared\Enums\NotificationChannel;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CreateTemplateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'type' => ['required', 'string'],
            'channel' => ['required', 'string', Rule::in(array_column(NotificationChannel::cases(), 'value'))],
            'subject' => ['nullable', 'string', 'max:255'],
            'body' => ['required', 'string'],
            'is_default' => ['nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Le nom du template est requis.',
            'type.required' => 'Le type est requis.',
            'channel.required' => 'Le canal est requis.',
            'channel.in' => 'Le canal n\'est pas valide.',
            'body.required' => 'Le corps du message est requis.',
        ];
    }
}
