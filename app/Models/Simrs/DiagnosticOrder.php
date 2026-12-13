<?php

namespace App\Models\Simrs;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DiagnosticOrder extends Model
{
    protected $fillable = [
        'order_no',
        'visit_id',
        'patient_id',
        'ordered_by',
        'order_type',
        'priority',
        'status',
        'tariff_id',
        'test_name',
        'clinical_notes',
        'result_summary',
        'result_items',
        'is_critical',
        'critical_reported_at',
        'critical_notified_to',
        'critical_acknowledged_by',
        'critical_acknowledged_at',
        'critical_sla_minutes',
        'lis_external_id',
        'dicom_study_uid',
        'pacs_viewer_url',
        'verified_by',
        'verified_at',
        'satusehat_service_request_id',
        'satusehat_diagnostic_report_id',
    ];

    protected function casts(): array
    {
        return [
            'result_summary' => 'encrypted',
            'result_items' => 'array',
            'is_critical' => 'boolean',
            'critical_reported_at' => 'datetime',
            'critical_acknowledged_at' => 'datetime',
            'critical_sla_minutes' => 'integer',
            'verified_at' => 'datetime',
        ];
    }

    public function visit(): BelongsTo
    {
        return $this->belongsTo(Visit::class);
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function orderedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ordered_by');
    }

    public function verifiedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function criticalAcknowledgedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'critical_acknowledged_by');
    }

    public function tariff(): BelongsTo
    {
        return $this->belongsTo(Tariff::class);
    }
}
