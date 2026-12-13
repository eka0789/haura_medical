@extends('print.layout')

@section('title', 'E-Etiket Obat — ' . $prescription->prescription_no)
@section('toolbar_class', 'toolbar-narrow')
@section('sheet_class', 'sheet-narrow')

@section('content')
    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:12px;">
        <div>
            <strong style="font-size:14px; color:#0f766e;">{{ $hospitalName }} — Farmasi</strong>
            <div class="mono" style="color:#475569;">Resep: {{ $prescription->prescription_no }}</div>
        </div>
        <div>{!! $barcodeSvg !!}</div>
    </div>

    @foreach($prescription->items as $item)
        <div style="border:1.5px solid #0f172a; border-radius:8px; padding:12px 14px; margin-bottom:12px; page-break-inside:avoid;">
            <div style="display:flex; justify-content:space-between; align-items:center; border-bottom:1px solid #cbd5e1; padding-bottom:6px; margin-bottom:8px;">
                <span style="font-weight:800; font-size:12px;">{{ $prescription->patient?->name }}</span>
                <span class="mono" style="font-size:11px;">RM: {{ $prescription->patient?->medical_record_no }}</span>
            </div>

            <div style="font-size:15px; font-weight:800; color:#0f172a;">{{ $item->medicine?->name ?? '-' }}</div>
            <div style="font-size:13px; font-weight:700; color:#0f766e; margin-top:4px;">
                {{ $item->dosage }} &bull; Qty: {{ $item->qty }} {{ $item->medicine?->unit ?? '' }}
            </div>

            @if($item->medicine?->is_high_alert || $item->medicine?->is_lasa)
                <div class="alert-critical" style="margin-top:8px; margin-bottom:0; padding:5px 8px; font-size:11px;">
                    @if($item->medicine?->is_high_alert) HIGH-ALERT MEDICATION @endif
                    @if($item->medicine?->is_lasa) LASA (Look-Alike Sound-Alike) @endif
                </div>
            @endif

            <div style="display:flex; justify-content:space-between; font-size:10px; color:#64748b; margin-top:8px; border-top:1px dashed #cbd5e1; padding-top:4px;">
                <span>Dokter: {{ $prescription->doctor?->name ?? '-' }}</span>
                <span>{{ $printedAt }}</span>
            </div>
        </div>
    @endforeach
@endsection
