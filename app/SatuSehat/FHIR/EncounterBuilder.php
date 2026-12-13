<?php

namespace App\SatuSehat\FHIR;

class EncounterBuilder extends BaseFhirResource
{
    private string $regId = '';

    private string $status = 'arrived';

    private array $class = ['system' => 'http://terminology.hl7.org/CodeSystem/v3-ActCode', 'code' => 'AMB', 'display' => 'ambulatory'];

    private ?array $subject = null;

    private array $participants = [];

    private array $period = [];

    private array $locations = [];

    private array $statusHistory = [];

    private array $diagnosis = [];

    private ?string $hospitalizationDischargeCode = null;

    private ?string $hospitalizationDischargeDisplay = null;

    public function setRegistrationId(string $regId): self
    {
        $this->regId = $regId;

        return $this;
    }

    public function setStatus(string $status): self
    {
        $this->status = $status;

        return $this;
    }

    public function setConsultationMethod(string $method): self
    {
        $map = [
            'RAJAL' => ['code' => 'AMB', 'display' => 'ambulatory'],
            'IGD' => ['code' => 'EMER', 'display' => 'emergency'],
            'RANAP' => ['code' => 'IMP', 'display' => 'inpatient encounter'],
            'HOMECARE' => ['code' => 'HH', 'display' => 'home health'],
            'TELEKONSULTASI' => ['code' => 'VR', 'display' => 'virtual'],
        ];

        $chosen = $map[strtoupper($method)] ?? $map['RAJAL'];
        $this->class = [
            'system' => 'http://terminology.hl7.org/CodeSystem/v3-ActCode',
            'code' => $chosen['code'],
            'display' => $chosen['display'],
        ];

        return $this;
    }

    public function setSubject(string $patientId, string $name = ''): self
    {
        $this->subject = array_filter([
            'reference' => "Patient/{$patientId}",
            'display' => $name ?: null,
        ]);

        return $this;
    }

    public function setParticipant(string $practitionerId, string $doctorName = ''): self
    {
        $this->participants = [
            [
                'type' => [
                    [
                        'coding' => [
                            [
                                'system' => 'http://terminology.hl7.org/CodeSystem/v3-ParticipationType',
                                'code' => 'ATND',
                                'display' => 'attender',
                            ],
                        ],
                    ],
                ],
                'individual' => array_filter([
                    'reference' => "Practitioner/{$practitionerId}",
                    'display' => $doctorName ?: null,
                ]),
            ],
        ];

        return $this;
    }

    public function setPeriod(string $start, ?string $end = null): self
    {
        $this->period = ['start' => $start];
        if ($end !== null && $end !== '') {
            $this->period['end'] = $end;
        }

        return $this;
    }

    public function addLocation(string $locationId, string $name = '', ?string $serviceClassCode = null, ?string $serviceClassDisplay = null): self
    {
        $loc = [
            'location' => array_filter([
                'reference' => "Location/{$locationId}",
                'display' => $name ?: null,
            ]),
        ];

        if ($serviceClassCode) {
            $loc['extension'] = [
                [
                    'url' => 'https://fhir.kemkes.go.id/r4/StructureDefinition/ServiceClass',
                    'extension' => [
                        [
                            'url' => 'value',
                            'valueCodeableConcept' => [
                                'coding' => [
                                    [
                                        'system' => 'http://terminology.kemkes.go.id/CodeSystem/locationServiceClass-Outpatient',
                                        'code' => $serviceClassCode,
                                        'display' => $serviceClassDisplay ?? $serviceClassCode,
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ];
        }

        $this->locations[] = $loc;

        return $this;
    }

    public function addStatusHistory(string $status, string $start, ?string $end = null): self
    {
        $period = ['start' => $start];
        if ($end !== null && $end !== '') {
            $period['end'] = $end;
        }

        $this->statusHistory[] = [
            'status' => $status,
            'period' => $period,
        ];

        return $this;
    }

    public function addDiagnosis(string $conditionId, string $display, int $rank = 1, string $roleCode = 'DD', string $roleDisplay = 'Discharge diagnosis'): self
    {
        $this->diagnosis[] = [
            'condition' => [
                'reference' => "Condition/{$conditionId}",
                'display' => $display,
            ],
            'use' => [
                'coding' => [
                    [
                        'system' => 'http://terminology.hl7.org/CodeSystem/diagnosis-role',
                        'code' => $roleCode,
                        'display' => $roleDisplay,
                    ],
                ],
            ],
            'rank' => $rank,
        ];

        return $this;
    }

    public function setHospitalizationDischarge(string $code, string $display): self
    {
        $this->hospitalizationDischargeCode = $code;
        $this->hospitalizationDischargeDisplay = $display;

        return $this;
    }

    public function toArray(): array
    {
        $data = [
            'resourceType' => 'Encounter',
            'identifier' => [
                [
                    'system' => "http://sys-ids.kemkes.go.id/encounter/{$this->orgId}",
                    'value' => $this->regId,
                ],
            ],
            'status' => $this->status,
            'class' => $this->class,
            'subject' => $this->subject,
            'participant' => $this->participants,
            'period' => $this->period,
            'location' => $this->locations,
            'serviceProvider' => [
                'reference' => "Organization/{$this->orgId}",
            ],
        ];

        if ($this->statusHistory !== []) {
            $data['statusHistory'] = $this->statusHistory;
        }

        if ($this->diagnosis !== []) {
            $data['diagnosis'] = $this->diagnosis;
        }

        if ($this->hospitalizationDischargeCode !== null) {
            $data['hospitalization'] = [
                'dischargeDisposition' => [
                    'coding' => [
                        [
                            'system' => 'http://terminology.hl7.org/CodeSystem/discharge-disposition',
                            'code' => $this->hospitalizationDischargeCode,
                            'display' => $this->hospitalizationDischargeDisplay ?? $this->hospitalizationDischargeCode,
                        ],
                    ],
                ],
            ];
        }

        return array_filter($data, fn ($v) => $v !== null);
    }
}
