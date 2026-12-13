<?php

namespace App\Http\Requests\SatuSehat;

use Illuminate\Foundation\Http\FormRequest;

class SendProcedureRequest extends FormRequest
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
            'snomed_code' => ['required_without:icd9cm_code', 'nullable', 'string'],
            'snomed_display' => ['required_with:snomed_code', 'nullable', 'string'],
            'icd9cm_code' => ['required_without:snomed_code', 'nullable', 'string'],
            'icd9cm_display' => ['required_with:icd9cm_code', 'nullable', 'string'],
            'performed_start' => ['required', 'date'],
            'performed_end' => ['nullable', 'date'],
            'practitioner_id' => ['required', 'string'],
            'practitioner_name' => ['required', 'string'],
        ];
    }
}
