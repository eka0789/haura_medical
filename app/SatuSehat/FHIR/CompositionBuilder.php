<?php

namespace App\SatuSehat\FHIR;

class CompositionBuilder extends BaseFhirResource
{
    private string $status = 'final';

    private string $title = 'Resume Medis';

    private string $date = '';

    private string $patientId = '';

    private string $patientName = '';

    private string $encounterId = '';

    private string $practitionerId = '';

    private string $practitionerName = '';

    private array $sections = [];

    public function setStatus(string $status): self
    {
        $this->status = $status;

        return $this;
    }

    public function setTitle(string $title): self
    {
        $this->title = $title;

        return $this;
    }

    public function setDate(string $isoDate): self
    {
        $this->date = $isoDate;

        return $this;
    }

    public function setSubject(string $patientId, string $name = ''): self
    {
        $this->patientId = $patientId;
        $this->patientName = $name;

        return $this;
    }

    public function setEncounter(string $encounterId): self
    {
        $this->encounterId = $encounterId;

        return $this;
    }

    public function setAuthor(string $practitionerId, string $name = ''): self
    {
        $this->practitionerId = $practitionerId;
        $this->practitionerName = $name;

        return $this;
    }

    public function addSection(string $loincCode, string $display, string $title, string $narrative): self
    {
        $this->sections[] = [
            'title' => $title,
            'code' => [
                'coding' => [
                    [
                        'system' => 'http://loinc.org',
                        'code' => $loincCode,
                        'display' => $display,
                    ],
                ],
            ],
            'text' => [
                'status' => 'additional',
                'div' => '<div xmlns="http://www.w3.org/1999/xhtml">'.htmlspecialchars($narrative, ENT_XML1 | ENT_QUOTES, 'UTF-8').'</div>',
            ],
        ];

        return $this;
    }

    public function toArray(): array
    {
        return [
            'resourceType' => 'Composition',
            'identifier' => [
                'system' => "http://sys-ids.kemkes.go.id/composition/{$this->orgId}",
                'value' => 'CMP-'.$this->encounterId,
            ],
            'status' => $this->status,
            'type' => [
                'coding' => [
                    [
                        'system' => 'http://loinc.org',
                        'code' => '18842-5',
                        'display' => 'Discharge summary',
                    ],
                ],
            ],
            'category' => [
                [
                    'coding' => [
                        [
                            'system' => 'http://loinc.org',
                            'code' => 'LP173421-1',
                            'display' => 'Report',
                        ],
                    ],
                ],
            ],
            'subject' => array_filter([
                'reference' => "Patient/{$this->patientId}",
                'display' => $this->patientName ?: null,
            ]),
            'encounter' => [
                'reference' => "Encounter/{$this->encounterId}",
            ],
            'date' => $this->date ?: now()->toIso8601String(),
            'author' => [
                array_filter([
                    'reference' => "Practitioner/{$this->practitionerId}",
                    'display' => $this->practitionerName ?: null,
                ]),
            ],
            'title' => $this->title,
            'custodian' => [
                'reference' => "Organization/{$this->orgId}",
            ],
            'section' => $this->sections,
        ];
    }
}
