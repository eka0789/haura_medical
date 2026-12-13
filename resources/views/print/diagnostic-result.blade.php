@extends('print.layout')

@section('title', 'Hasil Penunjang — ' . $order->order_no)

@section('content')
    <div class="header">
        <div>
            <h1>{{ $hospitalName }}</h1>
            <div class="sub">Instalasi {{ $order->order_type === 'RADIOLOGY' ? 'Radiologi Digital (RIS)' : 'Laboratorium Klinik (LIS)' }} &bull; Standar Mutu ISO 15189</div>
        </div>
        <div class="doc-badge">Hasil Pemeriksaan {{ $order->order_type }}</div>
    </div>

    @if($order->is_critical)
        <div class="alert-critical">
            HASIL NILAI KRITIS (CRITICAL VALUE) &mdash;
            @if($order->critical_acknowledged_at)
                Ditindaklanjuti oleh {{ $order->criticalAcknowledgedBy?->name }} ({{ $order->critical_sla_minutes }} menit)
            @else
                MENUNGGU KONFIRMASI SEGERA (&le; 30 MENIT)
            @endif
        </div>
    @endif

    <div class="grid-2 box">
        <div>
            <div class="label">Pasien / No. RM</div>
            <div class="val">{{ $order->patient?->name }} (<span class="mono">{{ $order->patient?->medical_record_no }}</span>)</div>
            <div class="label" style="margin-top:8px;">No. Order &amp; Pemeriksaan</div>
            <div class="val mono">{{ $order->order_no }} &mdash; {{ $order->test_name }}</div>
        </div>
        <div>
            <div class="label">Dokter Pengirim &amp; Unit</div>
            <div class="val">{{ $order->orderedBy?->name ?? '-' }} ({{ $order->visit?->poliklinik?->name ?? '-' }})</div>
            <div class="label" style="margin-top:8px;">Status Verifikasi</div>
            <div class="val">{{ $order->status }} @if($order->verified_at) ({{ $order->verified_at->format('d M Y H:i') }}) @endif</div>
        </div>
    </div>

    <div class="box">
        <div class="label">Ringkasan Hasil / Interpretasi</div>
        <div class="val" style="white-space:pre-line; font-weight:500;">{{ $order->result_summary ?? 'Hasil belum diinput.' }}</div>

        @if(!empty($order->result_items))
            <table>
                <thead>
                    <tr><th>Parameter</th><th>Nilai</th><th>Satuan</th><th>Nilai Rujukan</th><th>Flag</th></tr>
                </thead>
                <tbody>
                    @foreach($order->result_items as $item)
                        <tr>
                            <td>{{ $item['parameter'] ?? '-' }}</td>
                            <td class="mono"><strong>{{ $item['value'] ?? '-' }}</strong></td>
                            <td>{{ $item['unit'] ?? '-' }}</td>
                            <td>{{ $item['reference_range'] ?? '-' }}</td>
                            <td>{{ $item['flag'] ?? 'NORMAL' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>

    <div class="sign-footer">
        <div style="display:flex; align-items:center; gap:12px;">
            <div>{!! $barcodeSvg !!}</div>
            <div>{!! $qrSvg !!}</div>
        </div>
        <div style="text-align:right;">
            <div class="label">Diverifikasi Oleh &bull; {{ $printedAt }}</div>
            <div class="val" style="margin-top:24px;">{{ $order->verifiedBy?->name ?? 'Penanggung Jawab Lab/Rad' }}</div>
        </div>
    </div>
@endsection
