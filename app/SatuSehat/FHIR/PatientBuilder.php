<?php

namespace App\SatuSehat\FHIR;

class PatientBuilder extends BaseFhirResource
{
    private string $nik = '';

    private string $name = '';

    private string $gender = 'male';

    private string $birthDate = '1990-01-01';

    private bool $multipleBirth = false;

    private ?string $phone = null;

    private ?string $addressLine = null;

    private ?string $city = null;

    private ?string $postalCode = null;

    private string $maritalStatus = 'S';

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

    public function setGender(string $gender): self
    {
        $this->gender = in_array(strtolower($gender), ['male', 'female', 'other', 'unknown'], true)
            ? strtolower($gender)
            : 'unknown';

        return $this;
    }

    public function setBirthDate(string $date): self
    {
        $this->birthDate = $date;

        return $this;
    }

    public function setPhone(?string $phone): self
    {
        $this->phone = $phone;

        return $this;
    }

    public function setAddress(?string $line, ?string $city = null, ?string $postalCode = null): self
    {
        $this->addressLine = $line;
        $this->city = $city;
        $this->postalCode = $postalCode;

        return $this;
    }

    public function setMaritalStatus(string $code): self
    {
        $this->maritalStatus = $code;

        return $this;
    }

    public function toArray(): array
    {
        $data = [
            'resourceType' => 'Patient',
            'meta' => [
                'profile' => ['https://fhir.kemkes.go.id/r4/StructureDefinition/Patient'],
            ],
            'identifier' => [
                [
                    'use' => 'official',
                    'system' => 'https://fhir.kemkes.go.id/id/nik',
                    'value' => $this->nik,
                ],
            ],
            'active' => true,
            'name' => [
                [
                    'use' => 'official',
                    'text' => $this->name,
                ],
            ],
            'gender' => $this->gender,
            'birthDate' => $this->birthDate,
            'multipleBirthInteger' => $this->multipleBirth ? 1 : 0,
            'maritalStatus' => [
                'coding' => [
                    [
                        'system' => 'http://terminology.hl7.org/CodeSystem/v3-MaritalStatus',
                        'code' => $this->maritalStatus,
                    ],
                ],
            ],
        ];

        if ($this->phone) {
            $data['telecom'] = [
                [
                    'system' => 'phone',
                    'value' => $this->phone,
                    'use' => 'mobile',
                ],
            ];
        }

        if ($this->addressLine) {
            $data['address'] = [
                array_filter([
                    'use' => 'home',
                    'line' => [$this->addressLine],
                    'city' => $this->city,
                    'postalCode' => $this->postalCode,
                    'country' => 'ID',
                ]),
            ];
        }

        return $data;
    }
}
