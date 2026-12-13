<?php

namespace App\Http\Requests\SatuSehat;

use Illuminate\Foundation\Http\FormRequest;

class SendPractitionerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'nik' => ['required', 'string', 'min:8', 'max:20'],
            'name' => ['required', 'string', 'max:150'],
            'gender' => ['nullable', 'in:male,female,other,unknown'],
            'birth_date' => ['nullable', 'date'],
            'str_number' => ['nullable', 'string', 'max:60'],
        ];
    }
}
