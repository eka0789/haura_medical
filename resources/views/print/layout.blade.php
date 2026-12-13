<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Dokumen Klinis') — {{ $hospitalName ?? config('app.name', 'HAURA MEDICAL') }}</title>
    <style>
        * { box-sizing: border-box; }
        body {
            font-family: 'Segoe UI', system-ui, -apple-system, sans-serif;
            color: #0f172a;
            background: #f1f5f9;
            margin: 0;
            padding: 24px 16px;
            font-size: 13px;
            line-height: 1.5;
        }
        .sheet {
            max-width: 820px;
            margin: 0 auto;
            background: #ffffff;
            border: 1px solid #cbd5e1;
            border-radius: 10px;
            padding: 28px 32px;
        }
        .sheet-narrow {
            max-width: 440px;
        }
        .toolbar {
            max-width: 820px;
            margin: 0 auto 14px auto;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
        }
        .toolbar-narrow { max-width: 440px; }
        .btn {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            border: 1px solid #0f766e;
            background: #0f766e;
            color: #ffffff;
            padding: 8px 16px;
            border-radius: 8px;
            font-weight: 700;
            font-size: 12px;
            text-decoration: none;
            cursor: pointer;
        }
        .btn-secondary {
            background: #ffffff;
            color: #334155;
            border-color: #cbd5e1;
        }
        .header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            border-bottom: 2px solid #0f766e;
            padding-bottom: 14px;
            margin-bottom: 18px;
            gap: 16px;
        }
        .header h1 { margin: 0; font-size: 18px; color: #0f172a; }
        .header .sub { font-size: 11px; color: #475569; margin-top: 2px; }
        .doc-badge {
            background: #f0fdfa;
            border: 1px solid #99f6e4;
            color: #115e59;
            padding: 6px 12px;
            border-radius: 6px;
            font-weight: 700;
            font-size: 11px;
            text-transform: uppercase;
            white-space: nowrap;
        }
        .grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 12px 20px; margin-bottom: 16px; }
        .box {
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            padding: 12px 14px;
            margin-bottom: 14px;
            background: #f8fafc;
        }
        .label { font-size: 10px; font-weight: 700; text-transform: uppercase; color: #64748b; letter-spacing: 0.04em; }
        .val { font-size: 13px; font-weight: 600; color: #0f172a; margin-top: 2px; }
        table { width: 100%; border-collapse: collapse; margin-top: 8px; font-size: 12px; }
        th, td { border: 1px solid #cbd5e1; padding: 7px 10px; text-align: left; vertical-align: top; }
        th { background: #f1f5f9; font-size: 11px; font-weight: 700; color: #334155; }
        .alert-critical {
            border: 1.5px solid #be123c;
            background: #fff1f2;
            color: #881337;
            padding: 10px 14px;
            border-radius: 8px;
            margin-bottom: 14px;
            font-weight: 700;
        }
        .sign-footer {
            display: flex;
            justify-content: space-between;
            align-items: flex-end;
            margin-top: 24px;
            padding-top: 16px;
            border-top: 1px dashed #cbd5e1;
            gap: 16px;
        }
        .mono { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 11px; }
        @media print {
            body { background: #ffffff; padding: 0; }
            .toolbar { display: none !important; }
            .sheet { border: none; border-radius: 0; padding: 8px 12px; max-width: 100%; }
        }
    </style>
</head>
<body>
    <div class="toolbar @yield('toolbar_class')">
        <a href="{{ url()->previous() }}" class="btn btn-secondary">Kembali</a>
        <button type="button" class="btn" id="print-trigger">Cetak / Simpan PDF</button>
    </div>

    <main class="sheet @yield('sheet_class')">
        @yield('content')
    </main>

    <script>
        document.getElementById('print-trigger')?.addEventListener('click', function () {
            window.print();
        });
    </script>
</body>
</html>
