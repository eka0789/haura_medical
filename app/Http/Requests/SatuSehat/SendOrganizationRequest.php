<?php

namespace App\Http\Requests\SatuSehat;

use Illuminate\Foundation\Http\FormRequest;

class SendOrganizationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'identifier' => ['required', 'string', 'max:80'],
            'name' => ['required', 'string', 'max:150'],
            'type_code' => ['nullable', 'string', 'max:30'],
            'type_display' => ['nullable', 'string', 'max:100'],
            'part_of_org_id' => ['nullable', 'string', 'max:80'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:100'],
        ];
    }
}
