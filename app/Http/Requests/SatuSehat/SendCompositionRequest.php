<?php

namespace App\Http\Requests\SatuSehat;

use Illuminate\Foundation\Http\FormRequest;

class SendCompositionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'patient_satu_sehat' => ['required', 'string'],
            'patient_name' => ['nullable', 'string'],
            'encounter_id' => ['required', 'string'],
            'practitioner_id' => ['required', 'string'],
            'practitioner_name' => ['nullable', 'string'],
            'title' => ['nullable', 'string', 'max:150'],
            'status' => ['nullable', 'in:preliminary,final,amended,entered-in-error'],
            'date' => ['nullable', 'date'],
            'summary_text' => ['nullable', 'string'],
            'sections' => ['nullable', 'array'],
            'sections.*.loinc_code' => ['nullable', 'string'],
            'sections.*.loinc_display' => ['nullable', 'string'],
            'sections.*.title' => ['nullable', 'string'],
            'sections.*.narrative' => ['nullable', 'string'],
        ];
    }
}
