@extends('print.layout')

@section('title', 'Resume Medis Elektronik — ' . $visit->visit_no)

@section('content')
    <div class="header">
        <div>
            <h1>{{ $hospitalName }}</h1>
            <div class="sub">Kode Faskes: {{ $hospitalCode }} &bull; Standar Rekam Medis Elektronik PMK 24/2022</div>
        </div>
        <div class="doc-badge">Resume Medis Pasien</div>
    </div>

    <div class="grid-2 box">
        <div>
            <div class="label">Nama Pasien</div>
            <div class="val">{{ $visit->patient?->name }}</div>
            <div class="label" style="margin-top:8px;">No. Rekam Medis</div>
            <div class="val mono">{{ $visit->patient?->medical_record_no }}</div>
            <div class="label" style="margin-top:8px;">Tanggal Lahir / Gender</div>
            <div class="val">{{ $visit->patient?->birth_date?->format('d M Y') }} ({{ $visit->patient?->gender }})</div>
        </div>
        <div>
            <div class="label">No. Kunjungan &amp; Unit</div>
            <div class="val mono">{{ $visit->visit_no }} &mdash; {{ $visit->poliklinik?->name ?? $visit->visit_type }}</div>
            <div class="label" style="margin-top:8px;">DPJP / Dokter Pemeriksa</div>
            <div class="val">{{ $visit->doctor?->name ?? '-' }}</div>
            <div class="label" style="margin-top:8px;">Penjamin / No. SEP</div>
            <div class="val">{{ $visit->insurer?->name ?? 'Umum' }} {{ $visit->no_sep ? '('.$visit->no_sep.')' : '' }}</div>
        </div>
    </div>

    @if($record?->allergy_notes)
        <div class="alert-critical">
            Peringatan Alergi Tercatat: {{ $record->allergy_notes }}
        </div>
    @endif

    <div class="box">
        <div class="label">Ringkasan Klinis (SOAP)</div>
        <table>
            <tbody>
                <tr><th style="width:160px;">Subjective (Keluhan)</th><td>{{ $record?->subjective ?? $visit->chief_complaint ?? '-' }}</td></tr>
                <tr><th>Objective (Pemeriksaan)</th><td>{{ $record?->objective ?? '-' }}</td></tr>
                <tr><th>Assessment (Diagnosa)</th><td>{{ $record?->assessment ?? '-' }} @if($record?->primary_icd10) <br><span class="mono">ICD-10 Utama: {{ $record->primary_icd10 }} — {{ $record->primary_icd10_display }}</span> @endif</td></tr>
                <tr><th>Plan (Tatalaksana)</th><td>{{ $record?->plan ?? '-' }}</td></tr>
            </tbody>
        </table>
    </div>

    @if($visit->diagnosticOrders->isNotEmpty())
        <div class="box">
            <div class="label">Ringkasan Hasil Penunjang (Lab &amp; Radiologi)</div>
            <table>
                <thead>
                    <tr><th>No. Order</th><th>Pemeriksaan</th><th>Hasil</th><th>Kritis</th></tr>
                </thead>
                <tbody>
                    @foreach($visit->diagnosticOrders as $order)
                        <tr>
                            <td class="mono">{{ $order->order_no }}</td>
                            <td>{{ $order->test_name }} ({{ $order->order_type }})</td>
                            <td>{{ $order->result_summary ?? '-' }}</td>
                            <td>{{ $order->is_critical ? 'KRITIS' : 'Normal' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    @if($visit->prescriptions->isNotEmpty())
        <div class="box">
            <div class="label">Terapi &amp; Resep Obat Pulang</div>
            <table>
                <thead>
                    <tr><th>No. Resep</th><th>Obat</th><th>Dosis / Aturan Pakai</th><th>Jumlah</th></tr>
                </thead>
                <tbody>
                    @foreach($visit->prescriptions as $rx)
                        @foreach($rx->items as $item)
                            <tr>
                                <td class="mono">{{ $rx->prescription_no }}</td>
                                <td>{{ $item->medicine?->name ?? '-' }}</td>
                                <td>{{ $item->dosage }}</td>
                                <td>{{ $item->qty }}</td>
                            </tr>
                        @endforeach
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    <div class="sign-footer">
        <div style="display:flex; align-items:center; gap:14px;">
            <div style="border:1px solid #cbd5e1; padding:4px; border-radius:6px; background:#fff;">
                {!! $qrSvg !!}
            </div>
            <div>
                <div class="label">Verifikasi Tanda Tangan Elektronik (TTE)</div>
                <div class="val" style="font-size:12px;">
                    {{ $isSigned ? 'TERVERIFIKASI (' . strtoupper($record?->tte_provider ?? 'LOCAL_PKI') . ')' : 'DRAFT BELUM DIKUNCI' }}
                </div>
                <div class="mono" style="color:#475569; margin-top:3px;">Hash: {{ substr($signatureHash, 0, 24) }}...</div>
                <div style="font-size:10px; color:#64748b; margin-top:2px;">Pindai QR atau buka {{ $verifyUrl }}</div>
            </div>
        </div>
        <div style="text-align:right;">
            <div class="label">Dicetak: {{ $printedAt }}</div>
            <div class="val" style="margin-top:28px;">{{ $record?->signer?->name ?? $visit->doctor?->name ?? 'DPJP' }}</div>
            <div style="font-size:11px; color:#64748b;">Dokter Penanggung Jawab Pelayanan</div>
        </div>
    </div>
@endsection
