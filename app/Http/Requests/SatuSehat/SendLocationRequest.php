<?php

namespace App\Http\Requests\SatuSehat;

use Illuminate\Foundation\Http\FormRequest;

class SendLocationRequest extends FormRequest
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
            'description' => ['nullable', 'string', 'max:255'],
            'physical_type_code' => ['nullable', 'string', 'max:20'],
            'physical_type_display' => ['nullable', 'string', 'max:80'],
            'managing_org_id' => ['nullable', 'string', 'max:80'],
        ];
    }
}
