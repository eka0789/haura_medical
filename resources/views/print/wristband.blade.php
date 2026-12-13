@extends('print.layout')

@section('title', 'Gelang Identitas Pasien — ' . $patient->medical_record_no)
@section('toolbar_class', 'toolbar-narrow')
@section('sheet_class', 'sheet-narrow')

@section('content')
    <div style="border:2px solid #0f766e; border-radius:10px; padding:16px;">
        <div style="display:flex; justify-content:space-between; align-items:center; border-bottom:1px solid #cbd5e1; padding-bottom:8px; margin-bottom:10px;">
            <strong style="font-size:12px; color:#0f766e; text-transform:uppercase;">{{ $hospitalName }} &bull; SKP 1</strong>
            <span class="mono" style="font-size:11px;">{{ $patient->gender === 'P' ? 'PEREMPUAN' : 'LAKI-LAKI' }}</span>
        </div>

        <div class="label">Nama Lengkap Pasien</div>
        <div style="font-size:17px; font-weight:800; color:#0f172a; margin-bottom:8px;">{{ $patient->name }}</div>

        <div class="grid-2" style="margin-bottom:10px;">
            <div>
                <div class="label">No. Rekam Medis</div>
                <div class="val mono" style="font-size:15px;">{{ $patient->medical_record_no }}</div>
            </div>
            <div>
                <div class="label">Tanggal Lahir</div>
                <div class="val">{{ $patient->birth_date?->format('d M Y') ?? '-' }}</div>
            </div>
        </div>

        @if(!empty($patient->allergies))
            <div class="alert-critical" style="margin-bottom:10px; padding:6px 10px; font-size:11px;">
                ALERGI: {{ is_array($patient->allergies) ? implode(', ', $patient->allergies) : $patient->allergies }}
            </div>
        @endif

        <div style="text-align:center; padding-top:6px; border-top:1px dashed #cbd5e1;">
            {!! $barcodeSvg !!}
            <div class="mono" style="margin-top:4px; color:#475569;">{{ $patient->medical_record_no }} &bull; Dicetak {{ $printedAt }}</div>
        </div>
    </div>
@endsection
