@extends('print.layout')

@section('title', 'Surat Eligibilitas & Kunjungan — ' . ($visit->no_sep ?: $visit->visit_no))

@section('content')
    <div class="header">
        <div>
            <h1>{{ $hospitalName }}</h1>
            <div class="sub">Kode Faskes: {{ $hospitalCode }} &bull; Surat Eligibilitas Peserta (SEP) &amp; Slip Kunjungan</div>
        </div>
        <div class="doc-badge">{{ $visit->insurer?->name ?? 'Umum' }}</div>
    </div>

    <div class="grid-2 box">
        <div>
            <div class="label">No. SEP / Referensi Kunjungan</div>
            <div class="val mono">{{ $visit->no_sep ?: $visit->visit_no }}</div>
            <div class="label" style="margin-top:8px;">Nama Pasien</div>
            <div class="val">{{ $visit->patient?->name }}</div>
            <div class="label" style="margin-top:8px;">No. Rekam Medis</div>
            <div class="val mono">{{ $visit->patient?->medical_record_no }}</div>
        </div>
        <div>
            <div class="label">Poliklinik Tujuan</div>
            <div class="val">{{ $visit->poliklinik?->name ?? $visit->visit_type }}</div>
            <div class="label" style="margin-top:8px;">Dokter DPJP</div>
            <div class="val">{{ $visit->doctor?->name ?? '-' }}</div>
            <div class="label" style="margin-top:8px;">Tanggal Registrasi</div>
            <div class="val">{{ $visit->registered_at?->format('d M Y H:i') ?? '-' }} WIB</div>
        </div>
    </div>

    <div class="sign-footer">
        <div>{!! $barcodeSvg !!}</div>
        <div style="text-align:right;">
            <div class="label">Dicetak: {{ $printedAt }}</div>
            <div style="font-size:11px; color:#64748b; margin-top:20px;">Petugas Admisi / Verifikator BPJS</div>
        </div>
    </div>
@endsection
