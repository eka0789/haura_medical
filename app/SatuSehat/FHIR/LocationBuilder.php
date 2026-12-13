<?php

namespace App\SatuSehat\FHIR;

class LocationBuilder extends BaseFhirResource
{
    private string $identifierValue = '';

    private string $name = '';

    private ?string $description = null;

    private string $physicalTypeCode = 'ro';

    private string $physicalTypeDisplay = 'Room';

    private ?string $managingOrganizationId = null;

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

    public function setDescription(?string $description): self
    {
        $this->description = $description;

        return $this;
    }

    public function setPhysicalType(string $code, string $display): self
    {
        $this->physicalTypeCode = $code;
        $this->physicalTypeDisplay = $display;

        return $this;
    }

    public function setManagingOrganization(?string $orgId): self
    {
        $this->managingOrganizationId = $orgId;

        return $this;
    }

    public function toArray(): array
    {
        return array_filter([
            'resourceType' => 'Location',
            'status' => 'active',
            'identifier' => [
                [
                    'system' => "http://sys-ids.kemkes.go.id/location/{$this->orgId}",
                    'value' => $this->identifierValue,
                ],
            ],
            'name' => $this->name,
            'description' => $this->description,
            'mode' => 'instance',
            'physicalType' => [
                'coding' => [
                    [
                        'system' => 'http://terminology.hl7.org/CodeSystem/location-physical-type',
                        'code' => $this->physicalTypeCode,
                        'display' => $this->physicalTypeDisplay,
                    ],
                ],
            ],
            'managingOrganization' => [
                'reference' => 'Organization/'.($this->managingOrganizationId ?: $this->orgId),
            ],
        ], fn ($v) => $v !== null);
    }
}
