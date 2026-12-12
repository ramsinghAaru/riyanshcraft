<?php

namespace App\Http\Requests\Outreach;

use Illuminate\Foundation\Http\FormRequest;

class StoreEmailCampaignRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->hasRole('super_admin');
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:180'],
            'email_template_id' => ['nullable', 'integer', 'exists:email_templates,id'],
            'language_mode' => ['required', 'in:en,hi,both'],
            'scheduled_at' => ['nullable', 'date'],
            'lead_ids' => ['nullable', 'array', 'max:500'],
            'lead_ids.*' => ['integer', 'exists:seller_leads,id'],
            'filters' => ['nullable', 'array'],
            'filters.state' => ['nullable', 'string', 'max:100'],
            'filters.city' => ['nullable', 'string', 'max:100'],
            'filters.product_category' => ['nullable', 'string', 'max:140'],
        ];
    }
}
