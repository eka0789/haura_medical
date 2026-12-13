<?php

namespace App\SatuSehat\FHIR;

class OrganizationBuilder extends BaseFhirResource
{
    private string $identifierValue = '';

    private string $name = '';

    private string $typeCode = 'dept';

    private string $typeDisplay = 'Hospital Department';

    private ?string $partOfOrgId = null;

    private ?string $phone = null;

    private ?string $email = null;

    public function setIdentifier(string $value): self
    {
        $this->identifierValue = $value;

        return $this;
    }

    public function setName(string $name): self
    {
        $this->name = $name;

        return $this;
    }

    public function setType(string $code, string $display): self
    {
        $this->typeCode = $code;
        $this->typeDisplay = $display;

        return $this;
    }

    public function setPartOf(?string $orgId): self
    {
        $this->partOfOrgId = $orgId;

        return $this;
    }

    public function setContact(?string $phone, ?string $email = null): self
    {
        $this->phone = $phone;
        $this->email = $email;

        return $this;
    }

    public function toArray(): array
    {
        $data = [
            'resourceType' => 'Organization',
            'active' => true,
            'identifier' => [
                [
                    'use' => 'official',
                    'system' => "http://sys-ids.kemkes.go.id/organization/{$this->orgId}",
                    'value' => $this->identifierValue,
                ],
            ],
            'type' => [
                [
                    'coding' => [
                        [
                            'system' => 'http://terminology.hl7.org/CodeSystem/organization-type',
                            'code' => $this->typeCode,
                            'display' => $this->typeDisplay,
                        ],
                    ],
                ],
            ],
            'name' => $this->name,
            'partOf' => [
                'reference' => 'Organization/'.($this->partOfOrgId ?: $this->orgId),
            ],
        ];

        $telecom = [];
        if ($this->phone) {
            $telecom[] = ['system' => 'phone', 'value' => $this->phone, 'use' => 'work'];
        }
        if ($this->email) {
            $telecom[] = ['system' => 'email', 'value' => $this->email, 'use' => 'work'];
        }
        if ($telecom !== []) {
            $data['telecom'] = $telecom;
        }

        return $data;
    }
}
