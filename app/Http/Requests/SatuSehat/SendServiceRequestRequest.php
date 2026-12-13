<?php

namespace App\Http\Requests\SatuSehat;

use Illuminate\Foundation\Http\FormRequest;

class SendServiceRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'patient_satu_sehat' => ['required', 'string'],
            'patient_name' => ['required', 'string'],
            'encounter_id' => ['required', 'string'],
            'snomed_code' => ['required_without:loinc_code', 'nullable', 'string'],
            'snomed_display' => ['required_with:snomed_code', 'nullable', 'string'],
            'loinc_code' => ['required_without:snomed_code', 'nullable', 'string'],
            'loinc_display' => ['required_with:loinc_code', 'nullable', 'string'],
            'category_code' => ['nullable', 'string'],
            'category_display' => ['nullable', 'string'],
            'practitioner_id' => ['required', 'string'],
            'practitioner_name' => ['required', 'string'],
            'priority' => ['nullable', 'string', 'in:routine,urgent,asap,stat'],
            'occurrence_datetime' => ['nullable', 'date'],
            'condition_id' => ['nullable', 'string'],
        ];
    }
}
