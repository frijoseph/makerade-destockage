<?php

namespace App\Http\Requests;

use App\Models\Campaign;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CampaignRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'subject' => ['required', 'string', 'max:150'],
            'body' => ['required', 'string', 'max:5000'],
            'button_label' => ['nullable', 'string', 'max:40'],
            'url' => ['nullable', 'string', 'max:255', 'regex:/^(\/|https?:\/\/)/'],
            'audience' => ['required', Rule::in(array_keys(Campaign::AUDIENCES))],
            'audience_days' => ['nullable', 'required_if:audience,inactive', 'integer', 'min:1', 'max:3650'],
            'customer_ids' => ['nullable', 'array', 'required_if:audience,selected'],
            'customer_ids.*' => ['integer', 'exists:customers,id'],
            'channels' => ['required', 'array', 'min:1'],
            'channels.*' => [Rule::in(array_keys(Campaign::CHANNELS))],
            'scheduled_at' => ['nullable', 'date', 'after:now'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['subject' => 'objet', 'body' => 'message', 'url' => 'lien', 'audience_days' => 'nombre de jours', 'customer_ids' => 'clients', 'channels' => 'canaux', 'scheduled_at' => 'date d’envoi'];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['url.regex' => 'Le lien doit commencer par / (page du site) ou https://.', 'channels.required' => 'Choisissez au moins un canal d’envoi.', 'scheduled_at.after' => 'La date d’envoi doit être dans le futur.'];
    }
}
