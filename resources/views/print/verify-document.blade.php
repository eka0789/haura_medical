<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Verifikasi TTE Dokumen — {{ $hospital_name }}</title>
    <style>
        body { font-family: system-ui, -apple-system, sans-serif; background: #f8fafc; color: #0f172a; margin: 0; padding: 32px 16px; }
        .card { max-width: 520px; margin: 0 auto; background: #fff; border: 1px solid #cbd5e1; border-radius: 16px; padding: 28px; box-shadow: 0 10px 25px -10px rgba(15,23,42,.1); }
        .badge { display: inline-block; padding: 6px 12px; border-radius: 8px; font-size: 12px; font-weight: 700; }
        .ok { background: #ecfdf5; color: #065f46; border: 1px solid #a7f3d0; }
        .fail { background: #fff1f2; color: #9f1239; border: 1px solid #fecdd3; }
        dl { margin: 18px 0 0; border-top: 1px solid #e2e8f0; }
        .row { display: flex; justify-content: space-between; padding: 10px 0; border-bottom: 1px solid #f1f5f9; font-size: 13px; gap: 12px; }
        dt { color: #64748b; }
        dd { margin: 0; font-weight: 600; text-align: right; }
    </style>
</head>
<body>
    <div class="card">
        <div style="font-size:12px; font-weight:700; color:#0f766e; text-transform:uppercase;">{{ $hospital_name }}</div>
        <h1 style="margin:6px 0 12px; font-size:20px;">Verifikasi Tanda Tangan Elektronik</h1>

        @if($valid)
            <span class="badge ok">DOKUMEN SAH &amp; TERVERIFIKASI</span>
            <dl>
                <div class="row"><dt>Jenis Dokumen</dt><dd>{{ $document_type }}</dd></div>
                <div class="row"><dt>Nomor Referensi</dt><dd>{{ $document_no }}</dd></div>
                <div class="row"><dt>Penandatangan</dt><dd>{{ $signer_name }}</dd></div>
                <div class="row"><dt>Waktu TTE</dt><dd>{{ $signed_at }}</dd></div>
                <div class="row"><dt>Penyedia TTE</dt><dd>{{ $provider }}</dd></div>
            </dl>
            <p style="font-size:11px; color:#64748b; margin-top:14px;">Demi kepatuhan UU PDP, data identitas pasien tidak ditampilkan pada portal verifikasi publik.</p>
        @else
            <span class="badge fail">HASH DOKUMEN TIDAK DITEMUKAN</span>
            <p style="font-size:13px; color:#475569; margin-top:12px;">Kode verifikasi tidak cocok dengan dokumen klinis yang ditandatangani pada sistem rumah sakit ini.</p>
        @endif
    </div>
</body>
</html>
