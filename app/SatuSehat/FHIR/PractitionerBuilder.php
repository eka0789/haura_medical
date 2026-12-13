<?php

namespace App\SatuSehat\FHIR;

class PractitionerBuilder extends BaseFhirResource
{
    private string $nik = '';

    private string $name = '';

    private ?string $gender = null;

    private ?string $birthDate = null;

    private ?string $strNumber = null;

    public function setNik(string $nik): self
    {
        $this->nik = $nik;

        return $this;
    }

    public function setName(string $name): self
    {
        $this->name = $name;

        return $this;
    }

    public function setGender(?string $gender): self
    {
        $this->gender = $gender;

        return $this;
    }

    public function setBirthDate(?string $birthDate): self
    {
        $this->birthDate = $birthDate;

        return $this;
    }

    public function setStrNumber(?string $strNumber): self
    {
        $this->strNumber = $strNumber;

        return $this;
    }

    public function toArray(): array
    {
        $identifiers = [
            [
                'use' => 'official',
                'system' => 'https://fhir.kemkes.go.id/id/nik',
                'value' => $this->nik,
            ],
        ];

        if ($this->strNumber) {
            $identifiers[] = [
                'use' => 'official',
                'system' => 'https://fhir.kemkes.go.id/id/str',
                'value' => $this->strNumber,
            ];
        }

        $data = [
            'resourceType' => 'Practitioner',
            'meta' => [
                'profile' => ['https://fhir.kemkes.go.id/r4/StructureDefinition/Practitioner'],
            ],
            'identifier' => $identifiers,
            'active' => true,
            'name' => [
                [
                    'use' => 'official',
                    'text' => $this->name,
                ],
            ],
        ];

        if ($this->gender) {
            $data['gender'] = $this->gender;
        }
        if ($this->birthDate) {
            $data['birthDate'] = $this->birthDate;
        }

        return $data;
    }
}
