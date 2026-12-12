<?php

namespace App\Http\Requests\Outreach;

use Illuminate\Foundation\Http\FormRequest;

class DiscoverSellersRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->hasRole('super_admin');
    }

    public function rules(): array
    {
        return [
            'state' => ['nullable', 'string', 'max:100'],
            'city' => ['nullable', 'string', 'max:100'],
            'seller_category' => ['required', 'string', 'max:140'],
            'business_type' => ['nullable', 'string', 'max:80'],
            'keywords' => ['nullable', 'string', 'max:200'],
            'max_results' => ['nullable', 'integer', 'min:1', 'max:30'],
            'language_mode' => ['nullable', 'in:en,hi,both'],
            'auto_generate_emails' => ['nullable', 'boolean'],
            'auto_send_invitations' => ['nullable', 'boolean'],
        ];
    }
}
