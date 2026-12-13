<?php

namespace App\SatuSehat;

use App\SatuSehat\Auth\OAuth2Client;
use App\SatuSehat\FHIR\AccountBuilder;
use App\SatuSehat\FHIR\AllergyIntoleranceBuilder;
use App\SatuSehat\FHIR\ChargeItemBuilder;
use App\SatuSehat\FHIR\ClaimBuilder;
use App\SatuSehat\FHIR\CompositionBuilder;
use App\SatuSehat\FHIR\ConditionBuilder;
use App\SatuSehat\FHIR\CoverageBuilder;
use App\SatuSehat\FHIR\DiagnosticReportBuilder;
use App\SatuSehat\FHIR\EncounterBuilder;
use App\SatuSehat\FHIR\ImmunizationBuilder;
use App\SatuSehat\FHIR\InvoiceBuilder;
use App\SatuSehat\FHIR\LocationBuilder;
use App\SatuSehat\FHIR\MedicationDispenseBuilder;
use App\SatuSehat\FHIR\MedicationRequestBuilder;
use App\SatuSehat\FHIR\ObservationBuilder;
use App\SatuSehat\FHIR\OrganizationBuilder;
use App\SatuSehat\FHIR\PatientBuilder;
use App\SatuSehat\FHIR\PractitionerBuilder;
use App\SatuSehat\FHIR\ProcedureBuilder;
use App\SatuSehat\FHIR\ServiceRequestBuilder;
use App\SatuSehat\Http\FhirClient;
use App\SatuSehat\Support\Config;

class SatuSehatManager
{
    public function __construct(
        private readonly Config $config,
        private readonly OAuth2Client $oauth,
        private readonly FhirClient $fhir,
    ) {}

    public function auth(): OAuth2Client
    {
        return $this->oauth;
    }

    public function fhir(): FhirClient
    {
        return $this->fhir;
    }

    public function token(): string
    {
        return $this->oauth->token();
    }

    public function orgId(): string
    {
        return $this->config->orgId();
    }

    public function bpjsOrgId(): string
    {
        return $this->config->bpjsOrgId();
    }

    public function patient(): PatientBuilder
    {
        return new PatientBuilder($this->orgId());
    }

    public function practitioner(): PractitionerBuilder
    {
        return new PractitionerBuilder($this->orgId());
    }

    public function organization(): OrganizationBuilder
    {
        return new OrganizationBuilder($this->orgId());
    }

    public function location(): LocationBuilder
    {
        return new LocationBuilder($this->orgId());
    }

    public function composition(): CompositionBuilder
    {
        return new CompositionBuilder($this->orgId());
    }

    public function encounter(): EncounterBuilder
    {
        return new EncounterBuilder($this->orgId());
    }

    public function condition(): ConditionBuilder
    {
        return new ConditionBuilder($this->orgId());
    }

    public function observation(): ObservationBuilder
    {
        return new ObservationBuilder($this->orgId());
    }

    public function procedure(): ProcedureBuilder
    {
        return new ProcedureBuilder($this->orgId());
    }

    public function serviceRequest(): ServiceRequestBuilder
    {
        return new ServiceRequestBuilder($this->orgId());
    }

    public function diagnosticReport(): DiagnosticReportBuilder
    {
        return new DiagnosticReportBuilder($this->orgId());
    }

    public function allergyIntolerance(): AllergyIntoleranceBuilder
    {
        return new AllergyIntoleranceBuilder($this->orgId());
    }

    public function medicationRequest(): MedicationRequestBuilder
    {
        return new MedicationRequestBuilder($this->orgId());
    }

    public function medicationDispense(): MedicationDispenseBuilder
    {
        return new MedicationDispenseBuilder($this->orgId());
    }

    public function immunization(): ImmunizationBuilder
    {
        return new ImmunizationBuilder($this->orgId());
    }

    public function coverage(): CoverageBuilder
    {
        return new CoverageBuilder($this->orgId());
    }

    public function account(): AccountBuilder
    {
        return new AccountBuilder($this->orgId());
    }

    public function chargeItem(): ChargeItemBuilder
    {
        return new ChargeItemBuilder($this->orgId());
    }

    public function invoice(): InvoiceBuilder
    {
        return new InvoiceBuilder($this->orgId());
    }

    public function claim(): ClaimBuilder
    {
        return new ClaimBuilder($this->bpjsOrgId());
    }
}
