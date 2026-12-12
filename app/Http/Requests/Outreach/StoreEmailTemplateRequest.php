<?php

namespace App\Http\Requests\Outreach;

use Illuminate\Foundation\Http\FormRequest;

class StoreEmailTemplateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->hasRole('super_admin');
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:160'],
            'category_scope' => ['nullable', 'string', 'max:140'],
            'language' => ['required', 'in:en,hi,bilingual'],
            'subject_en' => ['required', 'string', 'max:200'],
            'subject_hi' => ['nullable', 'string', 'max:200'],
            'html_body_en' => ['required', 'string'],
            'text_body_en' => ['required', 'string'],
            'html_body_hi' => ['nullable', 'string'],
            'text_body_hi' => ['nullable', 'string'],
            'is_default' => ['boolean'],
            'is_active' => ['boolean'],
        ];
    }
}
