<?php

namespace App\Http\Requests\Outreach;

use Illuminate\Foundation\Http\FormRequest;

class StoreSellerLeadRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->hasRole('super_admin');
    }

    public function rules(): array
    {
        $isUpdate = in_array($this->method(), ['PUT', 'PATCH'], true);

        return [
            'business_name' => [$isUpdate ? 'sometimes' : 'required', 'string', 'max:200'],
            'owner_name' => ['nullable', 'string', 'max:150'],
            'business_email' => ['nullable', 'email', 'max:160'],
            'public_phone' => ['nullable', 'string', 'max:30'],
            'website_url' => ['nullable', 'string', 'max:500'],
            'business_address' => ['nullable', 'string', 'max:300'],
            'city' => ['nullable', 'string', 'max:100'],
            'state' => ['nullable', 'string', 'max:100'],
            'pincode' => ['nullable', 'string', 'max:15'],
            'product_category' => ['nullable', 'string', 'max:140'],
            'business_type' => ['nullable', 'string', 'max:80'],
            'business_description' => ['nullable', 'string', 'max:3000'],
            'discovery_source_url' => ['nullable', 'string', 'max:600'],
            'source_channel' => ['nullable', 'string', 'max:60'],
            'contact_permission_status' => ['nullable', 'in:pending_review,eligible_b2b,explicit_consent,restricted,unsubscribed'],
            'legal_basis' => ['nullable', 'in:explicit_consent,business_inquiry,public_b2b_trade_listing,contract_negotiation,opted_out'],
            'admin_notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
