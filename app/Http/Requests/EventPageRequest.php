<?php

namespace App\Http\Requests;

use App\Models\EventPage;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class EventPageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'is_active' => $this->boolean('is_active'),
            'show_in_menu' => $this->boolean('show_in_menu'),
            'slug' => Str::slug((string) ($this->input('slug') ?: $this->input('name'))),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $color = ['required', 'regex:/^#[0-9a-fA-F]{6}$/'];

        return [
            'name' => ['required', 'string', 'max:40'],
            'slug' => ['required', 'string', 'max:80', Rule::unique(EventPage::class, 'slug')->ignore($this->route('event'))],
            'title' => ['required', 'string', 'max:120'],
            'subtitle' => ['nullable', 'string', 'max:200'],
            'intro' => ['nullable', 'string', 'max:2000'],
            'badge' => ['nullable', 'string', 'max:40'],
            'countdown_label' => ['nullable', 'string', 'max:60'],
            'bg_color' => $color,
            'text_color' => $color,
            'accent_color' => $color,
            'ribbon_color' => $color,
            'pattern' => ['required', Rule::in(array_keys(EventPage::PATTERNS))],
            'effect' => ['required', Rule::in(array_keys(EventPage::EFFECTS))],
            'is_active' => ['boolean'],
            'show_in_menu' => ['boolean'],
            'position' => ['nullable', 'integer', 'min:0', 'max:999'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after:starts_at'],
            'offers' => ['nullable', 'array', 'max:40'],
            'offers.*.id' => ['nullable', 'string', 'max:20'],
            'offers.*.title' => ['nullable', 'string', 'max:120'],
            'offers.*.text' => ['nullable', 'string', 'max:300'],
            'offers.*.items' => ['nullable', 'string', 'max:1000'],
            'offers.*.offer_price' => ['nullable', 'numeric', 'min:0'],
            'offers.*.old_price' => ['nullable', 'numeric', 'min:0'],
            'offers.*.badge' => ['nullable', 'string', 'max:40'],
            'offers.*.image' => ['nullable', 'string', 'max:255'],
            'files.offers.*.image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            'offers.*.is_active' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => 'nom du menu',
            'slug' => 'adresse',
            'title' => 'titre',
            'ends_at' => 'date de fin',
            'bg_color' => 'couleur de fond',
            'text_color' => 'couleur du texte',
            'accent_color' => 'couleur d’accent',
        ];
    }
}
